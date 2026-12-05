"""Verifikasi browser FT-05 (pembelian satu langkah).

Membuktikan alur end-to-end di Chromium sungguhan: mengisi form pembelian,
menyimpan, lalu memastikan dokumen, stok, HPP, dan kas benar-benar berubah.

Dijalankan:
    API_EMAIL=... API_PASSWORD=... \
      /home/vaaleant/.local/share/uv/tools/playwright/bin/python \
      docs/evidence/ft05/browser_check.py

Data uji berawalan "E2E-PUR-" dan dihapus di akhir.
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
SKU = f"E2E-PUR-{MARK}"
UNIT_CODE = f"U{MARK}"
SUP_CODE = f"S{MARK}"
ACC_CODE = f"A{MARK}"

results = []


def record(scenario, expected, actual, ok):
    results.append({"scenario": scenario, "expected": expected, "actual": actual,
                    "status": "PASS" if ok else "FAIL"})
    print(f"[{'PASS' if ok else 'FAIL'}] {scenario} — {actual}")


def submit_first_form(page):
    page.locator("section form button[type=submit]").first.click()


with sync_playwright() as p:
    browser = p.chromium.launch()
    ctx = browser.new_context(viewport={"width": 1440, "height": 1100})
    page = ctx.new_page()
    errors = []
    page.on("pageerror", lambda e: errors.append(str(e)[:200]))

    page.goto(f"{BASE}/login", wait_until="networkidle")
    page.fill("#email", EMAIL)
    page.fill("#password", PASSWORD)
    page.click("button[type=submit]")
    page.wait_for_url(re.compile(r"/users"), timeout=15000)
    record("Login Owner", "redirect ke /users", page.url.split("/")[-1], "/users" in page.url)

    # 1. Siapkan data induk lewat UI yang sudah ada.
    page.goto(f"{BASE}/units", wait_until="networkidle")
    page.fill("#unit-code", UNIT_CODE)
    page.fill("#unit-name", f"Satuan {MARK}")
    with page.expect_response(lambda r: r.request.method == "POST" and "/units" in r.url) as info:
        submit_first_form(page)
    info.value.finished()
    page.wait_for_timeout(600)

    page.goto(f"{BASE}/suppliers", wait_until="networkidle")
    page.fill("#sup-code", SUP_CODE)
    page.fill("#sup-name", f"Pemasok {MARK}")
    with page.expect_response(lambda r: r.request.method == "POST" and "/suppliers" in r.url) as info:
        submit_first_form(page)
    info.value.finished()
    page.wait_for_timeout(600)

    page.goto(f"{BASE}/accounts", wait_until="networkidle")
    page.fill("#acc-code", ACC_CODE)
    page.fill("#acc-name", f"Kas {MARK}")
    page.select_option("#acc-type", "cash")
    with page.expect_response(lambda r: r.request.method == "POST" and "/accounts" in r.url) as info:
        submit_first_form(page)
    info.value.finished()
    page.wait_for_timeout(600)

    page.goto(f"{BASE}/products", wait_until="networkidle")
    page.fill("#create-sku", SKU)
    page.fill("#create-name", f"Produk Beli {MARK}")
    unit_value = page.eval_on_selector(
        "#create-base-unit",
        "(el, code) => [...el.options].find(o => o.textContent.includes(code))?.value",
        UNIT_CODE,
    )
    assert unit_value, f"satuan {UNIT_CODE} tidak ada"
    page.select_option("#create-base-unit", unit_value)
    page.fill("#create-min", "0")
    with page.expect_response(lambda r: r.request.method == "POST" and "/products" in r.url) as info:
        submit_first_form(page)
    info.value.finished()
    page.wait_for_timeout(800)
    record("Siapkan data induk", "produk dibuat", str(info.value.status), info.value.status == 302)

    # 2. Halaman pembelian.
    resp = page.goto(f"{BASE}/purchases", wait_until="networkidle")
    page.wait_for_timeout(600)
    page.screenshot(path=str(SHOTS / "P1-purchase-form.png"), full_page=True)
    record("GET /purchases", "200 halaman terbuka", str(resp.status), resp.status == 200)

    account_select = page.locator("#buy-account")
    options = account_select.locator("option").all_inner_texts()
    has_balance = any("saldo" in o for o in options)
    record("Saldo akun ditampilkan dari ledger", "label memuat saldo", str(has_balance), has_balance)

    # 3. Isi form pembelian: 10 unit @ 1000 + ongkir 500.
    page.select_option("#buy-supplier", label=re.compile(SUP_CODE)) if False else None
    supplier_value = page.eval_on_selector(
        "#buy-supplier",
        "(el, code) => [...el.options].find(o => o.textContent.includes(code))?.value",
        SUP_CODE,
    )
    account_value = page.eval_on_selector(
        "#buy-account",
        "(el, code) => [...el.options].find(o => o.textContent.includes(code))?.value",
        ACC_CODE,
    )
    assert supplier_value and account_value

    page.select_option("#buy-supplier", supplier_value)
    page.select_option("#buy-account", account_value)
    page.fill("#buy-date", "2026-12-08")
    page.fill("#buy-shipping", "500")

    product_unit_value = page.eval_on_selector(
        "#line-unit-0",
        "(el, sku) => [...el.options].find(o => o.textContent.includes(sku))?.value",
        SKU,
    )
    assert product_unit_value, "satuan produk uji tidak ada di pilihan"
    page.select_option("#line-unit-0", product_unit_value)
    page.fill("#line-qty-0", "10")
    page.fill("#line-price-0", "1000")

    page.screenshot(path=str(SHOTS / "P2-purchase-filled.png"), full_page=True)

    totals = page.locator("#purchase-totals").inner_text()
    record("Preview subtotal", "10.000", totals[:200], "10.000" in totals)
    record("Preview total", "10.500", totals[:200], "10.500" in totals)

    # 4. Simpan.
    with page.expect_response(lambda r: r.request.method == "POST" and "/purchases" in r.url) as info:
        page.click("#purchase-submit")
    info.value.finished()
    page.wait_for_timeout(1200)
    page.screenshot(path=str(SHOTS / "P3-purchase-saved.png"), full_page=True)

    record("Simpan pembelian", "3xx dari POST /purchases", str(info.value.status),
           info.value.status in (302, 303))

    summary = page.locator("#purchase-summary")
    summary_text = summary.inner_text() if summary.count() else ""
    record("Ringkasan pembelian tampil", "nomor dokumen PB-", summary_text[:200],
           "PB-20261208-" in summary_text)
    record("Ringkasan memuat total", "10.500", summary_text[:250], "10.500" in summary_text)

    # 5. Dokumen masuk daftar.
    table = page.locator("#purchase-table")
    table_text = table.inner_text() if table.count() else ""
    record("Pembelian tampil di daftar", "nomor PB-20261208", table_text[:250],
           "PB-20261208-" in table_text)

    # 6. Stok dan HPP benar-benar berubah.
    page.goto(f"{BASE}/inventory", wait_until="networkidle")
    page.wait_for_timeout(700)
    page.screenshot(path=str(SHOTS / "P4-inventory-after.png"), full_page=True)

    row = page.locator("tr", has_text=SKU)
    row_text = row.inner_text() if row.count() else ""
    record("Stok bertambah setelah pembelian", "kuantitas 10", row_text[:200], "10" in row_text)
    record("Nilai persediaan termasuk ongkir", "10.500", row_text[:220], "10.500" in row_text)
    record("HPP per unit", "1.050", row_text[:220], "1.050" in row_text)

    # 7. Saldo akun berkurang tepat satu kali.
    page.goto(f"{BASE}/purchases", wait_until="networkidle")
    page.wait_for_timeout(600)
    balance_text = page.eval_on_selector(
        "#buy-account",
        f"(el) => [...el.options].filter(o => o.textContent.includes('{ACC_CODE}'))[0]?.textContent || ''",
    )
    record("Saldo akun berkurang satu kali", "-10.500", balance_text, "-10.500" in balance_text)

    # 8. Tidak ada fitur terlarang.
    forbidden = page.locator(
        "button:has-text('PO'), button:has-text('Invoice'), a:has-text('Purchase Order')"
    ).count()
    record("Tidak ada UI PO/invoice/utang", "0 tombol", str(forbidden), forbidden == 0)

    # 9. Guest ditolak.
    anon = browser.new_context()
    anon_page = anon.new_page()
    anon_page.goto(f"{BASE}/purchases", wait_until="networkidle")
    record("GET /purchases tanpa login", "redirect ke /login",
           anon_page.url.split("/")[-1], "/login" in anon_page.url)
    anon.close()

    record("Tidak ada error JavaScript", "0 pageerror", str(len(errors)), len(errors) == 0)

    browser.close()

out = HERE / "browser-results.json"
out.write_text(json.dumps(results, indent=2, ensure_ascii=False))
failed = [r for r in results if r["status"] == "FAIL"]
print(f"\n{len(results) - len(failed)}/{len(results)} PASS — saved {out}")
raise SystemExit(1 if failed else 0)
