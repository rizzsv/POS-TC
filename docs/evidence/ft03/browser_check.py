"""Verifikasi browser FT-03 (pemasok, kas/bank, kategori biaya, metode bayar).

Memakai Playwright + Chromium sungguhan: halaman Inertia harus bisa dibuka,
form harus menulis data, dan error validasi harus tampil pada field yang benar.

Dijalankan:
    API_EMAIL=... API_PASSWORD=... \
      /home/vaaleant/.local/share/uv/tools/playwright/bin/python \
      docs/evidence/ft03/browser_check.py

Data uji berawalan "E2E-" dan dihapus di akhir.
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


def submit_form(page):
    """Klik Simpan pada form tambah, lalu tunggu Inertia selesai navigasi.

    `networkidle` saja tidak cukup: Inertia menyelesaikan POST lalu menukar
    halaman tanpa reload penuh, sehingga tabel baru terisi setelah efek
    React selesai. Menunggu respons POST + jeda pendek membuat pembacaan
    tabel deterministik.
    """
    with page.expect_response(lambda r: r.request.method == "POST") as info:
        page.locator("section form button[type=submit]").first.click()
    info.value.finished()
    page.wait_for_timeout(600)



def record(scenario, expected, actual, ok):
    results.append({"scenario": scenario, "expected": expected, "actual": actual,
                    "status": "PASS" if ok else "FAIL"})
    print(f"[{'PASS' if ok else 'FAIL'}] {scenario} — {actual}")


with sync_playwright() as p:
    browser = p.chromium.launch()
    ctx = browser.new_context(viewport={"width": 1440, "height": 1000})
    page = ctx.new_page()

    # Login lewat form sungguhan.
    page.goto(f"{BASE}/login", wait_until="networkidle")
    page.fill("#email", EMAIL)
    page.fill("#password", PASSWORD)
    page.click("button[type=submit]")
    page.wait_for_url(re.compile(r"/users"), timeout=15000)
    record("Login Owner", "redirect ke /users", page.url.split("/")[-1], "/users" in page.url)

    def visits(path, shot):
        r = page.goto(f"{BASE}{path}", wait_until="networkidle")
        page.screenshot(path=str(SHOTS / shot), full_page=True)
        return r

    # 1. Keempat halaman terbuka.
    pages = {
        "/suppliers": "T1-suppliers.png",
        "/accounts": "T2-accounts.png",
        "/expense-categories": "T3-expense-categories.png",
        "/payment-methods": "T4-payment-methods.png",
    }
    for path, shot in pages.items():
        r = visits(path, shot)
        has_form = page.locator("h2", has_text=re.compile("Tambah", re.I)).count() > 0
        record(f"GET {path}", "200 + form tambah terlihat", f"{r.status} form={has_form}",
               r.status == 200 and has_form)

    # 2. Tambah pemasok lewat form.
    visits("/suppliers", "T5-suppliers-before.png")
    page.fill("#sup-code", f"E2E-{MARK}")
    page.fill("#sup-name", f"Pemasok E2E {MARK}")
    page.fill("#sup-phone", "0812000999")
    submit_form(page)
    page.wait_for_timeout(500)
    row = page.locator("tr", has_text=f"Pemasok E2E {MARK}")
    record("Tambah pemasok lewat form", "baris muncul di tabel", f"rows={row.count()}", row.count() == 1)
    page.screenshot(path=str(SHOTS / "T6-suppliers-created.png"), full_page=True)

    # 3. Kode duplikat → error pada field kode.
    page.fill("#sup-code", f"E2E-{MARK}")
    page.fill("#sup-name", "Duplikat")
    submit_form(page)
    page.wait_for_timeout(500)
    err = page.locator("text=sudah dipakai").count()
    record("Kode pemasok duplikat", "pesan error 'sudah dipakai' tampil", f"messages={err}", err >= 1)
    page.screenshot(path=str(SHOTS / "T7-suppliers-duplicate.png"), full_page=True)

    # 4. Tambah akun kas.
    visits("/accounts", "T8-accounts-before.png")
    page.fill("#acc-code", f"E2E-KAS-{MARK}")
    page.fill("#acc-name", f"Kas E2E {MARK}")
    page.select_option("#acc-type", "cash")
    submit_form(page)
    page.wait_for_timeout(500)
    row = page.locator("tr", has_text=f"Kas E2E {MARK}")
    record("Tambah akun kas lewat form", "baris muncul", f"rows={row.count()}", row.count() == 1)
    page.screenshot(path=str(SHOTS / "T9-accounts-created.png"), full_page=True)

    # 5. Tambah kategori biaya nonoperasional.
    visits("/expense-categories", "T10-expense-before.png")
    page.fill("#exp-code", f"E2E-BIAYA-{MARK}")
    page.fill("#exp-name", f"Biaya E2E {MARK}")
    page.uncheck("#exp-operating")
    submit_form(page)
    page.wait_for_timeout(500)
    row = page.locator("tr", has_text=f"Biaya E2E {MARK}")
    jenis = page.locator("tr", has_text=f"Biaya E2E {MARK}").inner_text() if row.count() else ""
    record("Tambah kategori biaya nonoperasional", "baris muncul + label Nonoperasional",
           f"rows={row.count()} nonop={'Nonoperasional' in jenis}",
           row.count() == 1 and "Nonoperasional" in jenis)
    page.screenshot(path=str(SHOTS / "T11-expense-created.png"), full_page=True)

    # 6. Tambah metode pembayaran.
    visits("/payment-methods", "T12-payment-before.png")
    page.fill("#pm-code", f"E2E-PM-{MARK}")
    page.fill("#pm-name", f"Metode E2E {MARK}")
    page.select_option("#pm-type", "qris_manual")
    submit_form(page)
    page.wait_for_timeout(500)
    row = page.locator("tr", has_text=f"Metode E2E {MARK}")
    isi = row.inner_text() if row.count() else ""
    record("Tambah metode pembayaran", "baris muncul + tipe QRIS manual",
           f"rows={row.count()} qris={'QRIS manual' in isi}",
           row.count() == 1 and "QRIS manual" in isi)
    page.screenshot(path=str(SHOTS / "T13-payment-created.png"), full_page=True)

    # 7. Hapus keempat data uji lewat tombol Hapus.
    cleanup = [
        ("/suppliers", f"Pemasok E2E {MARK}", "T14-suppliers-deleted.png"),
        ("/accounts", f"Kas E2E {MARK}", "T15-accounts-deleted.png"),
        ("/expense-categories", f"Biaya E2E {MARK}", "T16-expense-deleted.png"),
        ("/payment-methods", f"Metode E2E {MARK}", "T17-payment-deleted.png"),
    ]
    for path, label, shot in cleanup:
        visits(path, shot)
        page.once("dialog", lambda d: d.accept())
        with page.expect_response(lambda r: r.request.method == "DELETE") as info:
            page.locator("tr", has_text=label).locator("button", has_text="Hapus").click()
        info.value.finished()
        page.wait_for_timeout(700)
        gone = page.locator("tr", has_text=label).count()
        record(f"Hapus {label}", "baris hilang dari daftar", f"rows={gone}", gone == 0)
        page.screenshot(path=str(SHOTS / shot), full_page=True)

    # 8. Akses tanpa login → redirect login.
    anon = browser.new_context()
    anon_page = anon.new_page()
    r = anon_page.goto(f"{BASE}/suppliers", wait_until="networkidle")
    record("GET /suppliers tanpa login", "redirect ke /login",
           anon_page.url.split("/")[-1], "/login" in anon_page.url)
    anon.close()

    browser.close()

out = HERE / "browser-results.json"
out.write_text(json.dumps(results, indent=2, ensure_ascii=False))
failed = [r for r in results if r["status"] == "FAIL"]
print(f"\n{len(results) - len(failed)}/{len(results)} PASS — saved {out}")
raise SystemExit(1 if failed else 0)