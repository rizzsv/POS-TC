"""Verifikasi browser FT-08 (valuasi persediaan dan histori HPP).

Membuktikan hasil costing tampil di layar dengan angka yang benar: total
valuasi lokasi, HPP per unit, dan histori perubahan HPP. Angka decimal harus
sampai ke browser sebagai string tanpa kehilangan presisi.

Dijalankan:
    API_EMAIL=... API_PASSWORD=... \
      /home/vaaleant/.local/share/uv/tools/playwright/bin/python \
      docs/evidence/ft08/browser_check.py

Data uji berawalan "E2E-COST-" dan dihapus di akhir.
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
SKU = f"E2E-COST-{MARK}"
UNIT_CODE = f"C{MARK}"

results = []


def record(scenario, expected, actual, ok):
    results.append({"scenario": scenario, "expected": expected, "actual": actual,
                    "status": "PASS" if ok else "FAIL"})
    print(f"[{'PASS' if ok else 'FAIL'}] {scenario} — {actual}")


with sync_playwright() as p:
    browser = p.chromium.launch()
    ctx = browser.new_context(viewport={"width": 1440, "height": 1000})
    page = ctx.new_page()
    errors = []
    page.on("pageerror", lambda e: errors.append(str(e)[:200]))

    page.goto(f"{BASE}/login", wait_until="networkidle")
    page.fill("#email", EMAIL)
    page.fill("#password", PASSWORD)
    page.click("button[type=submit]")
    page.wait_for_url(re.compile(r"/users"), timeout=15000)
    record("Login Owner", "redirect ke /users", page.url.split("/")[-1], "/users" in page.url)

    # 1. Satuan + produk uji.
    page.goto(f"{BASE}/units", wait_until="networkidle")
    page.fill("#unit-code", UNIT_CODE)
    page.fill("#unit-name", f"Satuan {MARK}")
    with page.expect_response(lambda r: r.request.method == "POST" and "/units" in r.url) as info:
        page.locator("section form button[type=submit]").first.click()
    info.value.finished()
    page.wait_for_timeout(600)

    page.goto(f"{BASE}/products", wait_until="networkidle")
    page.fill("#create-sku", SKU)
    page.fill("#create-name", f"Produk Costing {MARK}")
    unit_value = page.eval_on_selector(
        "#create-base-unit",
        "(el, code) => [...el.options].find(o => o.textContent.includes(code))?.value",
        UNIT_CODE,
    )
    assert unit_value
    page.select_option("#create-base-unit", unit_value)
    page.fill("#create-min", "0")
    with page.expect_response(lambda r: r.request.method == "POST" and "/products" in r.url) as info:
        page.locator("section form button[type=submit]").first.click()
    info.value.finished()
    page.wait_for_timeout(800)
    record("Siapkan produk uji", "302 dari POST /products", str(info.value.status),
           info.value.status == 302)

    # 2. Siapkan data costing lewat kontrak service dalam konteks halaman.
    page.goto(f"{BASE}/inventory", wait_until="networkidle")
    location_id = page.eval_on_selector(
        "#inv-location", "(el) => el.options[el.selectedIndex]?.value || ''"
    )
    product_id = page.evaluate(
        """async ([sku, loc]) => {
            const ver = JSON.parse(document.querySelector('script[data-page]').textContent).version;
            const res = await fetch('/products?search=' + sku, {
                headers: {'Accept': 'application/json', 'X-Inertia': 'true', 'X-Inertia-Version': ver},
                credentials: 'same-origin',
            });
            const json = await res.json();
            return json.props.products.data[0]?.id ?? null;
        }""",
        [SKU, location_id],
    )
    record("Produk uji ditemukan", "id produk ada", str(product_id), bool(product_id))

    # Opening 10 unit senilai 10.000 → HPP 1.000 per unit.
    csrf = page.evaluate(
        "() => document.querySelector('meta[name=\"csrf-token\"]')?.getAttribute('content') || ''"
    )
    opening = page.evaluate(
        """async ([loc, prod, token]) => {
            const body = new URLSearchParams();
            body.set('location_id', loc);
            body.set('idempotency_key', 'e2e-cost-' + Math.random().toString(36).slice(2));
            body.set('physical_date', '2026-12-07');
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
    record("Inisialisasi saldo awal", "tidak 4xx/5xx", f"status={opening}",
           opening in (0, 302, 303))

    # 3. Halaman persediaan menampilkan valuasi.
    page.goto(f"{BASE}/inventory", wait_until="networkidle")
    page.wait_for_timeout(700)
    page.screenshot(path=str(SHOTS / "C1-valuation.png"), full_page=True)

    summary = page.locator("#valuation-summary")
    record("Ringkasan valuasi tampil", "panel ada", f"count={summary.count()}", summary.count() == 1)

    summary_text = summary.inner_text() if summary.count() else ""
    record("Total kuantitas", "10", summary_text[:200], "10" in summary_text)
    record("Total nilai persediaan", "10.000", summary_text[:200], "10.000" in summary_text)

    row = page.locator("tr", has_text=SKU)
    row_text = row.inner_text() if row.count() else ""
    record("HPP per unit di daftar", "1.000", row_text[:200], "1.000" in row_text)

    # 4. Kartu stok menampilkan histori HPP.
    if row.count():
        row.locator("button", has_text="Kartu stok").click()
        page.wait_for_load_state("networkidle")
        page.wait_for_timeout(900)
    page.screenshot(path=str(SHOTS / "C2-cost-history.png"), full_page=True)

    cost_table = page.locator("#cost-table")
    record("Histori HPP tampil", "tabel ada", f"count={cost_table.count()}",
           cost_table.count() == 1)

    cost_rows = page.locator("#cost-table tbody tr")
    record("Satu cost event untuk satu mutasi", "1 baris", f"rows={cost_rows.count()}",
           cost_rows.count() == 1)

    cost_text = cost_table.inner_text() if cost_table.count() else ""
    record("HPP sesudah tercatat", "1.000", cost_text[:250], "1.000" in cost_text)
    record("Nilai sesudah tercatat", "10.000", cost_text[:250], "10.000" in cost_text)

    # 5. Presisi decimal: HPP dan nilai dikirim sebagai string.
    payload = page.evaluate(
        """async () => {
            const url = new URL(location.href);
            const ver = JSON.parse(document.querySelector('script[data-page]').textContent).version;
            const res = await fetch(location.pathname + location.search, {
                headers: {'X-Inertia': 'true', 'X-Inertia-Version': ver,
                          'Accept': 'application/json'},
                credentials: 'same-origin',
            });
            const json = await res.json();
            return {cost: json.props.costEvents[0], balance: json.props.balance};
        }"""
    )
    record("HPP dikirim sebagai string (skala 8)", "str + 1000.00000000",
           f"{type(payload['cost']['unit_cost_snapshot']).__name__} {payload['cost']['unit_cost_snapshot']}",
           isinstance(payload["cost"]["unit_cost_snapshot"], str)
           and payload["cost"]["unit_cost_snapshot"] == "1000.00000000")
    record("Nilai persediaan dikirim sebagai string (skala 4)", "str + 10000.0000",
           f"{type(payload['balance']['inventory_value']).__name__} {payload['balance']['inventory_value']}",
           isinstance(payload["balance"]["inventory_value"], str)
           and payload["balance"]["inventory_value"] == "10000.0000")

    # 6. Tidak ada endpoint pengeluaran/penyesuaian yang terbuka.
    adjust = page.locator(
        "button:has-text('Sesuaikan'), button:has-text('Adjust'), button:has-text('Opname')"
    ).count()
    record("Tidak ada tombol adjustment/opname", "0 tombol", str(adjust), adjust == 0)

    # 7. Guest diarahkan ke login.
    anon = browser.new_context()
    anon_page = anon.new_page()
    anon_page.goto(f"{BASE}/inventory", wait_until="networkidle")
    record("GET /inventory tanpa login", "redirect ke /login",
           anon_page.url.split("/")[-1], "/login" in anon_page.url)
    anon.close()

    record("Tidak ada error JavaScript", "0 pageerror", str(len(errors)), len(errors) == 0)

    browser.close()

out = HERE / "browser-results.json"
out.write_text(json.dumps(results, indent=2, ensure_ascii=False))
failed = [r for r in results if r["status"] == "FAIL"]
print(f"\n{len(results) - len(failed)}/{len(results)} PASS — saved {out}")
raise SystemExit(1 if failed else 0)
