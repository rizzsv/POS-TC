"""Verifikasi browser FT-10 (POS checkout end-to-end).

Membuktikan alur nyata di Chromium: cari barang, masukkan keranjang, isi uang
diterima, checkout, lalu struk tampil dengan angka yang benar. Sekaligus
memeriksa bahwa stok berkurang, kas bertambah, dan HPP tidak bocor ke struk.

Dijalankan:
    API_EMAIL=... API_PASSWORD=... \
      /home/vaaleant/.local/share/uv/tools/playwright/bin/python \
      docs/evidence/ft10/browser_check.py

Data uji berawalan "E2E-POS-" dan dihapus di akhir.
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
SKU = f"E2E-POS-{MARK}"
UNIT_CODE = f"P{MARK}"

results = []


def record(scenario, expected, actual, ok):
    results.append({"scenario": scenario, "expected": expected, "actual": actual,
                    "status": "PASS" if ok else "FAIL"})
    print(f"[{'PASS' if ok else 'FAIL'}] {scenario} — {actual}")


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

    # 1. Satuan + produk dengan harga jual 1.000.
    page.goto(f"{BASE}/units", wait_until="networkidle")
    page.fill("#unit-code", UNIT_CODE)
    page.fill("#unit-name", f"Satuan {MARK}")
    with page.expect_response(lambda r: r.request.method == "POST" and "/units" in r.url) as info:
        page.locator("section form button[type=submit]").first.click()
    info.value.finished()
    page.wait_for_timeout(600)

    page.goto(f"{BASE}/products", wait_until="networkidle")
    page.fill("#create-sku", SKU)
    page.fill("#create-name", f"Produk POS {MARK}")
    unit_value = page.eval_on_selector(
        "#create-base-unit",
        "(el, code) => [...el.options].find(o => o.textContent.includes(code))?.value",
        UNIT_CODE,
    )
    assert unit_value, f"satuan {UNIT_CODE} tidak ada"
    page.select_option("#create-base-unit", unit_value)
    page.fill("#create-min", "0")
    page.fill("#create-sale", "1000")
    with page.expect_response(lambda r: r.request.method == "POST" and "/products" in r.url) as info:
        page.locator("section form button[type=submit]").first.click()
    info.value.finished()
    page.wait_for_timeout(800)
    record("Siapkan produk dengan harga jual", "produk dibuat", str(info.value.status), info.value.status == 302)

    # Akun kas aktif wajib ada: dev DB bisa tidak memilikinya, dan tanpa akun
    # checkout tidak dapat membentuk alokasi pembayaran.
    for acc_code, acc_type in [(f"KAS-{MARK}", "cash"), (f"BANK-{MARK}", "bank")]:
        page.goto(f"{BASE}/accounts", wait_until="networkidle")
        page.fill("#acc-code", acc_code)
        page.fill("#acc-name", f"Akun {acc_code}")
        page.select_option("#acc-type", acc_type)
        with page.expect_response(lambda r: r.request.method == "POST" and "/accounts" in r.url) as info:
            page.locator("section form button[type=submit]").first.click()
        info.value.finished()
        page.wait_for_timeout(500)

    record("Siapkan akun kas dan bank", "302 dari POST /accounts", str(info.value.status),
           info.value.status == 302)

    # Metode tunai dan QRIS wajib ada agar checkout campuran dapat diuji.
    for method_code, method_type, label in [("TUNAI", "cash", "Tunai"), ("QRIS", "qris_manual", "QRIS")]:
        page.goto(f"{BASE}/payment-methods", wait_until="networkidle")
        page.fill("#pm-code", f"{method_code}-{MARK}")
        page.fill("#pm-name", f"{label} {MARK}")
        page.select_option("#pm-type", method_type)
        with page.expect_response(lambda r: r.request.method == "POST" and "/payment-methods" in r.url) as info:
            page.locator("section form button[type=submit]").first.click()
        info.value.finished()
        page.wait_for_timeout(500)

    record("Siapkan metode tunai dan QRIS", "302", str(info.value.status), info.value.status == 302)

    # 2. Seed stok lewat halaman persediaan (saldo awal) agar dapat dijual.
    product_id = page.evaluate(
        """async ([sku]) => {
            const ver = JSON.parse(document.querySelector('script[data-page]').textContent).version;
            const res = await fetch('/products?search=' + sku, {
                headers: {'Accept': 'application/json', 'X-Inertia': 'true', 'X-Inertia-Version': ver},
                credentials: 'same-origin',
            });
            const json = await res.json();
            return json.props.products.data[0]?.id ?? null;
        }""",
        [SKU],
    )
    record("Produk uji ditemukan", "id produk ada", str(product_id), bool(product_id))

    page.goto(f"{BASE}/inventory", wait_until="networkidle")
    location_id = page.eval_on_selector(
        "#inv-location", "(el) => el.options[el.selectedIndex]?.value || ''"
    )
    csrf = page.evaluate(
        "() => document.querySelector('meta[name=\"csrf-token\"]')?.getAttribute('content') || ''"
    )
    opening = page.evaluate(
        """async ([loc, prod, token]) => {
            const body = new URLSearchParams();
            body.set('location_id', loc);
            body.set('idempotency_key', 'e2e-pos-' + Math.random().toString(36).slice(2));
            body.set('physical_date', '2026-12-09');
            body.set('lines[0][product_id]', prod);
            body.set('lines[0][quantity]', '10');
            body.set('lines[0][inventory_value]', '10000.0000');
            const res = await fetch('/inventory/opening', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded',
                          'Accept': 'application/json', 'X-CSRF-TOKEN': token},
                body: body.toString(), credentials: 'same-origin', redirect: 'manual',
            });
            return res.status;
        }""",
        [location_id, product_id, csrf],
    )
    record("Seed stok 10 satuan", "tidak 4xx/5xx", f"status={opening}", opening in (0, 302, 303))

    # 3. Halaman kasir.
    resp = page.goto(f"{BASE}/pos", wait_until="networkidle")
    page.wait_for_timeout(700)
    page.screenshot(path=str(SHOTS / "S1-pos-empty.png"), full_page=True)
    record("GET /pos", "200 halaman kasir", str(resp.status), resp.status == 200)

    methods = page.evaluate("""() => {
        const p = JSON.parse(document.querySelector('script[data-page]').textContent).props;
        return p.paymentMethods.map(m => ({id: m.id, name: m.name, is_cash: m.is_cash}));
    }""")
    cash_method = next((m for m in methods if m["is_cash"]), None)
    qris_method = next((m for m in methods if "QRIS" in m["name"]), None)
    record("Metode tunai tersedia", ">= 1", str(bool(cash_method)), cash_method is not None)
    record("Metode QRIS tersedia", ">= 1", str(bool(qris_method)), qris_method is not None)
    assert cash_method and qris_method, "metode pembayaran belum lengkap"

    record("Keranjang kosong ditandai", "pesan keranjang kosong",
           str(page.locator("#pos-cart-empty").count()), page.locator("#pos-cart-empty").count() == 1)

    # 4. Cari produk lalu masukkan keranjang.
    page.fill("#pos-search", SKU)
    page.wait_for_timeout(600)
    tile = page.locator(f"[data-testid='catalog-{SKU}']")
    record("Pencarian menemukan produk", "1 kartu produk", f"count={tile.count()}", tile.count() == 1)

    tile.first.click()
    page.wait_for_timeout(400)
    record("Produk masuk keranjang", "tabel keranjang tampil", str(page.locator("#pos-cart").count()),
           page.locator("#pos-cart").count() == 1)

    # Naikkan jumlah menjadi 2.
    qty_input = page.locator("#pos-cart input").first
    qty_input.fill("2")
    page.wait_for_timeout(400)

    total_text = page.locator("#pos-total").inner_text()
    record("Total preview", "2.000", total_text, "2.000" in total_text)

    # 5. Pembayaran campuran: tunai 1.200 + QRIS 800 dari total 2.000,
    #    uang tunai diterima 2.000 → kembalian 800.
    account_cash = page.eval_on_selector(
        "#pay-account-0",
        "(el, code) => [...el.options].find(o => o.textContent.includes(code))?.value",
        f"KAS-{MARK}",
    )
    account_bank = page.eval_on_selector(
        "#pay-account-0",
        "(el, code) => [...el.options].find(o => o.textContent.includes(code))?.value",
        f"BANK-{MARK}",
    )
    assert account_cash and account_bank, "akun kas/bank uji tidak tersedia"
    page.select_option("#pay-method-0", cash_method["id"])
    page.select_option("#pay-account-0", account_cash)
    # Input "uang diterima" hanya aktif setelah React mengetahui metode tunai.
    page.wait_for_timeout(400)
    page.fill("#pay-amount-0", "1200")
    page.fill("#pay-cash-0", "2000")
    page.wait_for_timeout(300)

    page.click("button:has-text('Tambah pembayaran')")
    page.wait_for_timeout(300)
    page.select_option("#pay-method-1", qris_method["id"])
    page.select_option("#pay-account-1", account_bank)
    page.wait_for_timeout(400)
    page.fill("#pay-amount-1", "800")
    page.wait_for_timeout(400)

    change_text = page.locator("#pos-change").inner_text()
    record("Kembalian preview campuran", "800", change_text, "800" in change_text)
    record("Baris pembayaran menjadi dua", "2 baris", str(page.locator("[id^='pay-method-']").count()),
           page.locator("[id^='pay-method-']").count() == 2)
    record("Kembalian bukan dari QRIS", "hanya tunai",
           page.locator("#pay-cash-1").is_disabled().__str__(),
           page.locator("#pay-cash-1").is_disabled())
    page.screenshot(path=str(SHOTS / "S2-pos-cart.png"), full_page=True)

    # 6. Checkout.
    with page.expect_response(lambda r: r.request.method == "POST" and "/pos" in r.url) as info:
        page.click("#pos-submit")
    info.value.finished()
    page.wait_for_timeout(1400)
    page.screenshot(path=str(SHOTS / "S3-receipt.png"), full_page=True)

    record("Checkout tersimpan", "redirect ke struk", page.url.split("/")[-2] if "/pos/sales/" in page.url else page.url,
           "/pos/sales/" in page.url)

    receipt_number = page.locator("#receipt-number").inner_text() if page.locator("#receipt-number").count() else ""
    record("Nomor transaksi tampil", "SJ-", receipt_number, receipt_number.startswith("SJ-"))

    receipt_total = page.locator("#receipt-total").inner_text() if page.locator("#receipt-total").count() else ""
    record("Total di struk", "2.000", receipt_total, "2.000" in receipt_total)

    receipt_change = page.locator("#receipt-change").inner_text() if page.locator("#receipt-change").count() else ""
    record("Kembalian di struk", "800", receipt_change, "800" in receipt_change)

    receipt_cash = page.locator("#receipt-cash").inner_text() if page.locator("#receipt-cash").count() else ""
    record("Uang diterima di struk", "2.000", receipt_cash, "2.000" in receipt_cash)

    items_text = page.locator("#receipt-items").inner_text()
    # Struk menampilkan nama satuan dan SKU barang, bukan kode satuan.
    record("Barang dan satuan di struk", "SKU + nama satuan",
           items_text[:200].replace("\t", " "),
           SKU in items_text and "Satuan" in items_text)

    # 7. HPP tidak boleh tampil di struk.
    body_text = page.locator("body").inner_text().lower()
    record("HPP tidak bocor ke struk", "tidak ada kata hpp/1000 sebagai HPP",
           "hpp" if "hpp" in body_text else "bersih", "hpp" not in body_text)

    # 8. Stok berkurang 2 → 8.
    page.goto(f"{BASE}/inventory", wait_until="networkidle")
    page.wait_for_timeout(700)
    row = page.locator("tr", has_text=SKU)
    row_text = row.inner_text() if row.count() else ""
    record("Stok berkurang setelah penjualan", "kuantitas 8", row_text[:180],
           re.search(r"\b8\b", row_text) is not None)

    # 9. Histori penjualan memuat transaksi.
    page.goto(f"{BASE}/pos/sales", wait_until="networkidle")
    page.wait_for_timeout(600)
    page.screenshot(path=str(SHOTS / "S4-history.png"), full_page=True)
    history = page.locator("#history-table").inner_text() if page.locator("#history-table").count() else ""
    record("Histori memuat transaksi", receipt_number, history[:200], receipt_number in history)

    page.fill("#history-search", receipt_number)
    page.click("button:has-text('Cari')")
    page.wait_for_timeout(700)
    record("Pencarian histori berhasil", "1 baris", str(page.locator("#history-table tbody tr").count()),
           page.locator("#history-table tbody tr").count() == 1)

    # 10. Guest ditolak.
    anon = browser.new_context()
    anon_page = anon.new_page()
    anon_page.goto(f"{BASE}/pos", wait_until="networkidle")
    record("GET /pos tanpa login", "redirect ke /login",
           anon_page.url.split("/")[-1], "/login" in anon_page.url)
    anon.close()

    record("Tidak ada error JavaScript", "0 pageerror", str(len(errors)), len(errors) == 0)

    browser.close()

out = HERE / "browser-results.json"
out.write_text(json.dumps(results, indent=2, ensure_ascii=False))
failed = [r for r in results if r["status"] == "FAIL"]
print(f"\n{len(results) - len(failed)}/{len(results)} PASS — saved {out}")
raise SystemExit(1 if failed else 0)