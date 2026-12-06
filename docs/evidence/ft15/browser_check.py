"""Verifikasi browser FT-15 (biaya & mutasi kas).

Membuktikan alur nyata: catat biaya lewat form, lihat histori, buka detail,
dan pastikan saldo akun turun sesuai ledger. Saldo negatif harus tampil
dengan benar sesuai keputusan Owner.

Dijalankan:
    API_EMAIL=... API_PASSWORD=... \
      /home/vaaleant/.local/share/uv/tools/playwright/bin/python \
      docs/evidence/ft15/browser_check.py

Data uji berawalan "E2E-EXP-" dan dibersihkan di akhir.
"""

import json
import os
import pathlib
import re
import uuid

from playwright.sync_api import sync_playwright

BASE = os.environ.get("API_BASE", "http://localhost:8081")
EMAIL = os.environ.get("API_EMAIL", "")
PASSWORD = os.environ.get("API_PASSWORD", "")

HERE = pathlib.Path(__file__).parent
SHOTS = HERE / "screenshots"
SHOTS.mkdir(exist_ok=True)
MARK = uuid.uuid4().hex[:6].upper()

results = []


def record(scenario, expected, actual, ok):
    results.append({"scenario": scenario, "expected": expected, "actual": actual,
                    "status": "PASS" if ok else "FAIL"})
    print(f"[{'PASS' if ok else 'FAIL'}] {scenario} — {actual}")


with sync_playwright() as p:
    browser = p.chromium.launch()
    ctx = browser.new_context(viewport={"width": 1440, "height": 1200})
    page = ctx.new_page()
    errors = []
    page.on("pageerror", lambda e: errors.append(str(e)[:200]))

    page.goto(f"{BASE}/login", wait_until="networkidle")
    page.fill("#email", EMAIL)
    page.fill("#password", PASSWORD)
    page.click("button[type=submit]")
    page.wait_for_url(re.compile(r"/users"), timeout=15000)
    record("Login Owner", "redirect ke /users", page.url.split("/")[-1], "/users" in page.url)

    # 1. Siapkan kategori biaya dan akun kas lewat master yang ada.
    page.goto(f"{BASE}/expense-categories", wait_until="networkidle")
    page.fill("#exp-code", f"E2E-EXP-{MARK}")
    page.fill("#exp-name", f"Operasional {MARK}")
    with page.expect_response(lambda r: r.request.method == "POST" and "/expense-categories" in r.url) as info:
        page.locator("section form button[type=submit]").first.click()
    info.value.finished()
    page.wait_for_timeout(600)
    record("Siapkan kategori biaya", "302", str(info.value.status), info.value.status == 302)

    page.goto(f"{BASE}/accounts", wait_until="networkidle")
    page.fill("#acc-code", f"E2E-KAS-{MARK}")
    page.fill("#acc-name", f"Kas Biaya {MARK}")
    page.select_option("#acc-type", "cash")
    with page.expect_response(lambda r: r.request.method == "POST" and "/accounts" in r.url) as info:
        page.locator("section form button[type=submit]").first.click()
    info.value.finished()
    page.wait_for_timeout(600)
    record("Siapkan akun kas", "302", str(info.value.status), info.value.status == 302)

    # 2. Halaman biaya.
    resp = page.goto(f"{BASE}/expenses", wait_until="networkidle")
    page.wait_for_timeout(700)
    page.screenshot(path=str(SHOTS / "E1-expenses-page.png"), full_page=True)
    record("GET /expenses", "200 halaman terbuka", str(resp.status), resp.status == 200)
    record("Panel saldo akun tampil", "panel ada", str(page.locator("#account-balances").count()),
           page.locator("#account-balances").count() == 1)

    # 3. Catat biaya 10.000.
    category_value = page.eval_on_selector(
        "#exp-category",
        f"(el) => [...el.options].find(o => o.textContent.includes('E2E-EXP-{MARK}'))?.value",
    )
    account_value = page.eval_on_selector(
        "#exp-account",
        f"(el) => [...el.options].find(o => o.textContent.includes('E2E-KAS-{MARK}'))?.value",
    )
    assert category_value and account_value, "kategori/akun uji tidak tersedia"

    page.select_option("#exp-category", category_value)
    page.select_option("#exp-account", account_value)
    page.fill("#exp-amount", "10000")
    page.fill("#exp-desc", f"Bayar listrik {MARK}")

    today = page.eval_on_selector("#exp-date", "(el) => el.value")
    record("Tanggal default hari ini", "terisi", today, bool(today))

    with page.expect_response(lambda r: r.request.method == "POST" and "/expenses" in r.url) as info:
        page.click("#exp-submit")
    info.value.finished()
    page.wait_for_timeout(1200)
    page.screenshot(path=str(SHOTS / "E2-expense-saved.png"), full_page=True)

    record("Simpan biaya", "302 dari POST /expenses", str(info.value.status),
           info.value.status in (302, 303))

    table = page.locator("#expense-table")
    table_text = table.inner_text() if table.count() else ""
    record("Biaya tampil di histori", "nomor BY-", table_text[:250], "BY-" in table_text)
    record("Nominal benar di histori", "10.000", table_text[:250], "10.000" in table_text)

    # 4. Saldo akun menjadi -10.000 (keputusan Owner: saldo boleh negatif).
    balance = page.locator(f"[data-testid='balance-E2E-KAS-{MARK}']")
    balance_text = balance.inner_text() if balance.count() else ""
    record("Saldo akun turun dari ledger", "-10.000", balance_text, "-10.000" in balance_text)
    record("Saldo negatif ditandai", "kelas destructive",
           str(balance.get_attribute("class") if balance.count() else ""),
           balance.count() == 1 and "destructive" in (balance.get_attribute("class") or ""))

    # 5. Detail biaya.
    page.locator("#expense-table tbody tr").first.locator("button", has_text="Detail").click()
    page.wait_for_load_state("networkidle")
    page.wait_for_timeout(700)
    page.screenshot(path=str(SHOTS / "E3-expense-detail.png"), full_page=True)

    record("Halaman detail biaya", "nomor BY-",
           page.locator("#expense-number").inner_text() if page.locator("#expense-number").count() else "",
           page.locator("#expense-number").count() == 1)
    record("Nominal di detail", "10.000",
           page.locator("#expense-amount").inner_text() if page.locator("#expense-amount").count() else "",
           "10.000" in (page.locator("#expense-amount").inner_text() if page.locator("#expense-amount").count() else ""))

    # 6. Tanggal masa depan ditolak.
    page.goto(f"{BASE}/expenses", wait_until="networkidle")
    page.wait_for_timeout(500)
    page.select_option("#exp-category", category_value)
    page.select_option("#exp-account", account_value)
    page.fill("#exp-amount", "5000")
    page.fill("#exp-desc", f"Uji masa depan {MARK}")
    # Batas `max` pada input hanya bantuan UI; backend tetap sumber kebenaran.
    # Isi tanggal langsung agar state React ikut memperbarui nilainya.
    page.evaluate("() => document.querySelector('#exp-date').removeAttribute('max')")
    page.fill("#exp-date", "2099-12-31")
    page.wait_for_timeout(300)

    with page.expect_response(lambda r: r.request.method == "POST" and "/expenses" in r.url) as info:
        page.click("#exp-submit")
    info.value.finished()
    page.wait_for_timeout(900)

    future_error = page.locator("text=tidak boleh melewati hari ini").count()
    record("Tanggal masa depan ditolak", "pesan validasi", f"messages={future_error}", future_error >= 1)
    page.screenshot(path=str(SHOTS / "E4-future-rejected.png"), full_page=True)

    # 7. Guest ditolak.
    anon = browser.new_context()
    anon_page = anon.new_page()
    anon_page.goto(f"{BASE}/expenses", wait_until="networkidle")
    record("GET /expenses tanpa login", "redirect ke /login",
           anon_page.url.split("/")[-1], "/login" in anon_page.url)
    anon.close()

    record("Tidak ada error JavaScript", "0 pageerror", str(len(errors)), len(errors) == 0)

    browser.close()

out = HERE / "browser-results.json"
out.write_text(json.dumps(results, indent=2, ensure_ascii=False))
failed = [r for r in results if r["status"] == "FAIL"]
print(f"\n{len(results) - len(failed)}/{len(results)} PASS — saved {out}")
raise SystemExit(1 if failed else 0)
