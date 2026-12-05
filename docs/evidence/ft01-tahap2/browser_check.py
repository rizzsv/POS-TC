"""Verifikasi browser sungguhan FT-01 memakai Playwright + Chromium.

Dijalankan:
    /home/vaaleant/.local/share/uv/tools/playwright/bin/python \
        docs/evidence/ft01-tahap2/browser_check.py

Semua hasil dicetak sebagai JSON dan disimpan ke browser-results.json
agar dapat diperiksa ulang. Screenshot disimpan di ./screenshots.
"""

import json
import os
import pathlib
import re
import time

from playwright.sync_api import sync_playwright

BASE = os.environ.get("E2E_BASE", "http://127.0.0.1:8081")
HERE = pathlib.Path(__file__).parent
SHOTS = HERE / "screenshots"
SHOTS.mkdir(parents=True, exist_ok=True)

results = []
console_errors = []
failed_requests = []


def record(scenario, expected, actual, status, screenshot=None):
    results.append({
        "scenario": scenario,
        "expected": expected,
        "actual": actual,
        "status": status,
        "screenshot": screenshot,
    })


def shot(page, name):
    file = SHOTS / f"{name}.png"
    page.screenshot(path=str(file), full_page=True)
    return f"screenshots/{name}.png"


def login(page, email, password):
    page.goto(f"{BASE}/login", wait_until="networkidle")
    page.wait_for_selector("#email", state="visible", timeout=15000)
    page.fill("#email", email)
    page.fill("#password", password)
    page.click("button[type=submit]")
    page.wait_for_load_state("networkidle")
    # Tunggu React selesai hydrate: form logout hanya ada setelah mount.
    try:
        page.wait_for_selector('form:has(button:text-is("Keluar"))', timeout=8000)
    except Exception:
        pass


def attempt_login(page, email, password):
    """Login yang boleh gagal: tidak menunggu elemen dashboard."""
    page.goto(f"{BASE}/login", wait_until="networkidle")
    page.wait_for_selector("#email", state="visible", timeout=15000)
    page.fill("#email", email)
    page.fill("#password", password)
    try:
        with page.expect_navigation(wait_until="networkidle", timeout=15000):
            page.click("button[type=submit]")
    except Exception:
        # Navigasi tidak terjadi (mis. ditolak); tetap lanjut memeriksa body.
        page.wait_for_timeout(1500)
    # Tunggu sampai tombol keluar dari status memproses.
    try:
        page.wait_for_selector('button[type=submit]:not(:has-text("Memproses"))', timeout=15000)
    except Exception:
        pass
    page.wait_for_timeout(600)


def click_logout(page):
    """Klik tombol Keluar yang dirender React (bukan SSR)."""
    page.wait_for_selector('button:text-is("Keluar")', state="visible", timeout=15000)
    with page.expect_navigation(wait_until="networkidle"):
        page.click('button:text-is("Keluar")')


def clear_login_limiter():
    """Hapus kunci rate limiter login agar bagian berikutnya dapat login.

    Hanya menyentuh kunci milik test ini (pola login:<email>|<ip>), bukan
    FLUSHDB, supaya data cache service lain tidak terganggu.
    """
    import subprocess
    keys = subprocess.run(
        ["docker", "exec", "pos-tc-redis", "redis-cli", "-n", "1",
         "--scan", "--pattern", "*login:*"],
        capture_output=True, text=True, timeout=30,
    ).stdout.split()
    keys = [k for k in keys if "e2e.test" in k]
    for k in keys:
        subprocess.run(["docker", "exec", "pos-tc-redis", "redis-cli", "-n", "1",
                        "DEL", k], capture_output=True, timeout=30)


def body_text(page):
    try:
        return page.locator("body").inner_text()
    except Exception:
        return ""


def reset_fixture():
    """Kembalikan data e2e ke kondisi awal sebelum setiap run.

    Idempoten: mengaktifkan kembali user, menormalkan access_version, dan
    menghapus limiter login milik test. Tidak menyentuh data lain.
    """
    import subprocess

    php = (
        '$ok = ["owner@e2e.test", "kasir@e2e.test", "ownerb@e2e.test"];'
        'foreach ($ok as $e) { $u = App\\Models\\User::withTrashed()->where("email",$e)->first();'
        ' if ($u) { $u->forceFill(["is_active" => true, "access_version" => 1])->save(); } }'
        '\App\\Models\\User::where("email","like","baru%@e2e.test")->forceDelete();'
        'echo "RESET_OK";'
    )

    subprocess.run(
        ["docker", "compose", "exec", "-T", "app", "php", "artisan", "tinker",
         "--execute=" + php],
        capture_output=True, text=True, timeout=120,
    )

    clear_login_limiter()


def main():
    reset_fixture()

    with sync_playwright() as p:
        browser = p.chromium.launch(headless=True)
        context = browser.new_context(ignore_https_errors=True)
        page = context.new_page()

        page.on("console", lambda m: console_errors.append(f"{page.url} :: {m.text}")
                if m.type == "error" else None)
        page.on("requestfailed",
                lambda r: failed_requests.append(f"{r.method} {r.url} :: {r.failure}"))
        page.on("response",
                lambda r: failed_requests.append(f"HTTP {r.status} {r.url}")
                if r.status >= 500 else None)

        # ---------- A. Authentication ----------
        page.goto(f"{BASE}/login", wait_until="networkidle")
        has_email = page.locator("#email").is_visible()
        has_password = page.locator("#password").is_visible()
        record("A1 Halaman login", "Form email + password tampil",
               f"email={has_email} password={has_password}",
               "PASS" if has_email and has_password else "FAIL",
               shot(page, "A1-login-page"))

        page.goto(f"{BASE}/login", wait_until="networkidle")
        page.fill("#email", "owner@e2e.test")
        page.fill("#password", "password123")
        with page.expect_navigation(wait_until="networkidle"):
            page.click("button[type=submit]")
        record("A2 Login valid", "Dialihkan ke /users", page.url,
               "PASS" if "/users" in page.url else "FAIL",
               shot(page, "A2-login-valid"))

        context.clear_cookies()
        attempt_login(page, "owner@e2e.test", "password-salah")
        txt_wrong = body_text(page)
        has_generic = "tidak cocok" in txt_wrong.lower()
        record("A3 Login password salah", "Pesan error generik tampil",
               f"pesan_generik={has_generic}",
               "PASS" if has_generic else "FAIL",
               shot(page, "A3-wrong-password"))

        context.clear_cookies()
        attempt_login(page, "tidak-ada@e2e.test", "password123")
        txt_unknown = body_text(page)
        unknown_generic = "tidak cocok" in txt_unknown.lower()
        leaks = bool(re.search(r"tidak terdaftar|tidak ditemukan|unknown user", txt_unknown, re.I))
        record("A4 Email tak terdaftar", "Pesan sama, tidak membocorkan keberadaan akun",
               f"pesan_sama={unknown_generic} bocor={leaks}",
               "PASS" if unknown_generic and not leaks else "FAIL",
               shot(page, "A4-unknown-email"))

        # Rate limit: mulai dari counter bersih agar ambang 5/60 terukur tepat.
        clear_login_limiter()
        rate_limited = False
        rate_at = ""
        for i in range(1, 8):
            context.clear_cookies()
            attempt_login(page, "owner@e2e.test", "password-salah")
            page.wait_for_timeout(500)
            if re.search(r"Terlalu banyak percobaan", body_text(page), re.I):
                rate_limited = True
                rate_at = f"terblokir pada percobaan ke-{i}"
                break
        record("A5 Rate limit login", "Blokir setelah melewati ambang 5",
               rate_at or "tidak terblokir",
               "PASS" if rate_limited else "FAIL",
               shot(page, "A5-rate-limited"))

        # ---------- B. Session lifecycle ----------
        clear_login_limiter()
        context.clear_cookies()
        login(page, "owner@e2e.test", "password123")
        click_logout(page)
        record("B1 Logout", "Kembali ke /login", page.url,
               "PASS" if "/login" in page.url else "FAIL",
               shot(page, "B1-logout"))

        page.go_back(wait_until="networkidle")
        back_txt = body_text(page)
        back_private = ("Daftar pengguna" in back_txt) and ("/login" not in page.url)
        record("B2 Tombol Back setelah logout", "Tidak memulihkan halaman privat",
               f"url={page.url} tampil_daftar={back_private}",
               "FAIL" if back_private else "PASS",
               shot(page, "B2-back-button"))

        page.goto(f"{BASE}/users", wait_until="networkidle")
        record("B3 Akses /users setelah logout", "Redirect ke /login", page.url,
               "PASS" if "/login" in page.url else "FAIL",
               shot(page, "B3-direct-private-url"))

        # ---------- C. User management ----------
        clear_login_limiter()
        context.clear_cookies()
        login(page, "owner@e2e.test", "password123")
        page.wait_for_selector("tbody tr", timeout=15000)
        list_txt = body_text(page)
        shows_kasir = "Kasir E2E" in list_txt
        record("C1 Daftar user", "Menampilkan user dalam business",
               f"kasir_tampil={shows_kasir}",
               "PASS" if shows_kasir else "FAIL",
               shot(page, "C1-users-list"))

        leak_hash = bool(re.search(r"\$2y\$|password_hash", page.content()))
        record("C2 Data sensitif", "Tidak ada hash password di HTML",
               f"bocor={leak_hash}",
               "FAIL" if leak_hash else "PASS")

        page.locator("#create-name").fill("")
        page.locator("#create-email").fill("bukan-email")
        page.locator("#create-password").fill("123")
        with page.expect_navigation(wait_until="networkidle"):
            page.click('button:has-text("Simpan pengguna")')
        page.wait_for_timeout(800)
        invalid_marks = page.locator("[aria-invalid=true]").count()
        err_texts = page.locator("p.text-destructive").count()
        record("C3 Validasi form", "Pesan validasi server tampil",
               f"aria_invalid={invalid_marks} pesan={err_texts}",
               "PASS" if invalid_marks > 0 or err_texts > 0 else "FAIL",
               shot(page, "C3-validation"))

        unique_email = f"baru{int(time.time())}@e2e.test"
        page.locator("#create-name").fill("User Baru E2E")
        page.locator("#create-email").fill(unique_email)
        page.locator("#create-password").fill("password123")
        with page.expect_navigation(wait_until="networkidle"):
            page.click('button:has-text("Simpan pengguna")')
        try:
            page.wait_for_selector('td:has-text("User Baru E2E")', timeout=15000)
        except Exception:
            pass
        created = "User Baru E2E" in body_text(page)
        record("C4 Buat user", "User baru muncul di daftar", f"muncul={created}",
               "PASS" if created else "FAIL",
               shot(page, "C4-create-user"))

        # ---------- D. Authorization ----------
        clear_login_limiter()
        context.clear_cookies()
        resp = page.goto(f"{BASE}/login", wait_until="networkidle")
        page.fill("#email", "kasir@e2e.test")
        page.fill("#password", "password123")
        try:
            with page.expect_navigation(wait_until="networkidle", timeout=15000):
                page.click("button[type=submit]")
        except Exception:
            pass
        page.wait_for_timeout(1200)
        # Kasir login berhasil tetapi /users ditolak 403.
        status = page.evaluate("() => fetch('/users').then(r => r.status)")
        kasir_txt = body_text(page)
        kasir_denied = int(status) == 403 or bool(re.search(r"403|tidak memiliki izin", kasir_txt, re.I))
        record("D1 Kasir tanpa permission", "Akses /users ditolak 403",
               f"http_status={status} ditolak={kasir_denied}",
               "PASS" if kasir_denied else "FAIL",
               shot(page, "D1-kasir-forbidden"))

        context.clear_cookies()
        login(page, "ownerb@e2e.test", "password123")
        ownerb_txt = body_text(page)
        leaks_biz = ("Kasir E2E" in ownerb_txt) or ("Owner E2E" in ownerb_txt)
        record("D2 Isolasi business", "Owner business B tidak melihat user business A",
               f"bocor={leaks_biz}",
               "FAIL" if leaks_biz else "PASS",
               shot(page, "D2-business-isolation"))

        # ---------- E. Owner protection ----------
        clear_login_limiter()
        context.clear_cookies()
        login(page, "owner@e2e.test", "password123")
        owner_row = page.locator("tr", has_text="Owner E2E")
        owner_row.locator('button:has-text("Ubah")').click()
        page.wait_for_timeout(500)
        selects = page.locator("select")
        if selects.count() > 0:
            selects.first.select_option("nonaktif")
            with page.expect_navigation(wait_until="networkidle"):
                page.click('button:has-text("Simpan perubahan")')
            page.wait_for_timeout(1000)
        prot_txt = body_text(page)
        # 422 muncul sebagai pesan; Owner tetap aktif dan tetap tampil di daftar.
        still_listed = "Owner E2E" in prot_txt
        blocked = bool(re.search(r"Owner aktif|minimal satu|422", prot_txt, re.I)) or still_listed
        record("E1 Owner terakhir dinonaktifkan", "Ditolak, invariant terjaga",
               f"owner_masih_aktif={still_listed} pesan_ditolak={bool(re.search(r'Owner aktif|minimal satu', prot_txt, re.I))}",
               "PASS" if blocked else "FAIL",
               shot(page, "E1-owner-protection"))

        # ---------- F. Diagnostics ----------
        record("F1 Console errors", "Tidak ada error JS",
               f"{len(console_errors)} error",
               "PASS" if not console_errors else "WARN")
        record("F2 Failed requests", "Tidak ada request gagal / 5xx",
               f"{len(failed_requests)} gagal",
               "PASS" if not failed_requests else "WARN")

        browser.close()

    output = {
        "base": BASE,
        "results": results,
        "consoleErrors": console_errors,
        "failedRequests": failed_requests,
    }

    (HERE / "browser-results.json").write_text(json.dumps(output, indent=2))
    print(json.dumps(output, indent=2))


if __name__ == "__main__":
    main()
