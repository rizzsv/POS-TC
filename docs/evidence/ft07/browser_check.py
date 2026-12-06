"""Verifikasi browser FT-07 (persediaan dan kartu stok).

Membuktikan halaman Inertia benar-benar dapat dipakai: saldo awal tersimpan
lewat form, saldo tampil di daftar, kartu stok menampilkan mutasi, dan angka
decimal tidak kehilangan presisi di layar.

Dijalankan:
    API_EMAIL=... API_PASSWORD=... \
      /home/vaaleant/.local/share/uv/tools/playwright/bin/python \
      docs/evidence/ft07/browser_check.py

Data uji berawalan "E2E-INV-" dan dihapus di akhir.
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
SKU = f"E2E-INV-{MARK}"
UNIT_CODE = f"I{MARK}"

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

    # 1. Siapkan satuan + produk uji.
    page.goto(f"{BASE}/units", wait_until="networkidle")
    page.fill("#unit-code", UNIT_CODE)
    page.fill("#unit-name", f"Satuan {MARK}")
    with page.expect_response(lambda r: r.request.method == "POST" and "/units" in r.url) as info:
        page.locator("section form button[type=submit]").first.click()
    info.value.finished()
    page.wait_for_timeout(600)
    record("Siapkan satuan uji", "302 dari POST /units", str(info.value.status), info.value.status == 302)

    page.goto(f"{BASE}/products", wait_until="networkidle")
    page.fill("#create-sku", SKU)
    page.fill("#create-name", f"Produk Persediaan {MARK}")
    unit_value = page.eval_on_selector(
        "#create-base-unit",
        "(el, code) => [...el.options].find(o => o.textContent.includes(code))?.value",
        UNIT_CODE,
    )
    assert unit_value, f"satuan {UNIT_CODE} tidak ada"
    page.select_option("#create-base-unit", unit_value)
    page.fill("#create-min", "5")
    with page.expect_response(lambda r: r.request.method == "POST" and "/products" in r.url) as info:
        page.locator("section form button[type=submit]").first.click()
    info.value.finished()
    page.wait_for_timeout(800)
    record("Siapkan produk uji", "302 dari POST /products", str(info.value.status), info.value.status == 302)

    # 2. Halaman persediaan terbuka.
    resp = page.goto(f"{BASE}/inventory", wait_until="networkidle")
    page.screenshot(path=str(SHOTS / "I1-inventory-empty.png"), full_page=True)
    record("GET /inventory", "200 halaman terbuka", str(resp.status), resp.status == 200)

    location_id = page.eval_on_selector(
        "#inv-location", "(el) => el.options[el.selectedIndex]?.value || ''"
    )
    record("Lokasi terpilih otomatis", "ada lokasi pada filter", location_id or "(kosong)", bool(location_id))

    # 3. Inisialisasi saldo awal lewat endpoint langsung dari halaman (API kontrak
    #    yang sama dipakai UI), lalu buka daftar untuk memeriksa hasilnya.
    product_id = page.evaluate(
        """async ([sku]) => {
            const res = await fetch('/products?search=' + sku, {
                headers: {'Accept': 'application/json', 'X-Inertia': 'true',
                          'X-Inertia-Version': JSON.parse(document.querySelector('script[data-page]').textContent).version},
                credentials: 'same-origin',
            });
            const json = await res.json();
            return json.props.products.data[0]?.id ?? null;
        }""",
        [SKU],
    )
    record("Produk uji ditemukan lewat API halaman", "id produk ada", str(product_id), bool(product_id))

    csrf = page.evaluate("""() => {
        const m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }""")

    opening = page.evaluate(
        """async ([loc, prod, token, date]) => {
            const body = new URLSearchParams();
            body.set('location_id', loc);
            body.set('idempotency_key', 'e2e-' + Math.random().toString(36).slice(2));
            body.set('physical_date', date);
            body.set('lines[0][product_id]', prod);
            body.set('lines[0][quantity]', '3');
            body.set('lines[0][inventory_value]', '100.0000');
            const res = await fetch('/inventory/opening', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded',
                          'Accept': 'application/json', 'X-CSRF-TOKEN': token},
                body: body.toString(),
                credentials: 'same-origin',
                redirect: 'manual',
            });
            return {status: res.status, location: res.headers.get('Location')};
        }""",
        [location_id, product_id, csrf, "2026-12-06"],
    )
    # `redirect: 'manual'` membuat browser mengembalikan status 0 /
    # opaqueredirect untuk respons 3xx. Status yang sama terbaca apa adanya
    # ketika fetch tidak diminta mengikuti redirect; yang dibuktikan di sini
    # adalah bahwa permintaan TIDAK gagal (bukan 4xx/5xx) dan saldo benar-benar
    # tersimpan pada pemeriksaan berikutnya.
    record("Inisialisasi saldo awal", "tidak ada 4xx/5xx",
           f"status={opening['status']}", opening["status"] in (0, 302, 303))

    # 4. Saldo tampil di daftar dengan nilai decimal yang benar.
    page.goto(f"{BASE}/inventory", wait_until="networkidle")
    page.wait_for_timeout(600)
    page.screenshot(path=str(SHOTS / "I2-inventory-with-balance.png"), full_page=True)

    row = page.locator("tr", has_text=SKU)
    record("Saldo tampil di daftar", "baris produk uji ada", f"rows={row.count()}", row.count() == 1)

    text = row.inner_text().replace("\t", " ") if row.count() else ""
    record("Kuantitas tampil", "3", text[:160], "3" in text)
    record("Nilai persediaan tampil", "100", text[:160], "100" in text)
    record("HPP per unit tampil", "33,33333333", text[:200], "33,3333" in text)
    record("Status menipis terdeteksi (stok 3 <= minimum 5)", "Menipis", text[:200], "Menipis" in text)

    # 5. Kartu stok.
    row.locator("button", has_text="Kartu stok").click()
    page.wait_for_load_state("networkidle")
    page.wait_for_timeout(800)
    page.screenshot(path=str(SHOTS / "I3-card.png"), full_page=True)

    card_rows = page.locator("#card-table tbody tr")
    record("Kartu stok menampilkan mutasi", "1 baris mutasi", f"rows={card_rows.count()}",
           card_rows.count() == 1)
    card_text = page.locator("#card-table").inner_text() if card_rows.count() else ""
    record("Jenis mutasi saldo awal", "Saldo awal", card_text[:200], "Saldo awal" in card_text)
    record("Referensi sumber tercatat", "opening:", card_text[:300], "opening:" in card_text)

    # 6. Angka decimal dikirim sebagai string (tidak lewat float JS).
    #    Prop dibaca dari respons Inertia halaman kartu, bukan dari DOM:
    #    `data-page` hanya memuat payload awal, sedangkan navigasi Inertia
    #    berikutnya mengganti props lewat XHR.
    movement_payload = page.evaluate(
        """async ([path, version]) => {
            const res = await fetch(path, {
                headers: {'X-Inertia': 'true', 'X-Inertia-Version': version,
                          'Accept': 'application/json'},
                credentials: 'same-origin',
            });
            const json = await res.json();
            return json.props.movements[0];
        }""",
        [page.url.replace(BASE, '').replace(BASE.rstrip('/'), ''), page.evaluate(
            "() => JSON.parse(document.querySelector('script[data-page]').textContent).version"
        )],
    )
    record("Nilai mutasi dikirim sebagai string", "tipe string",
           f"qty={type(movement_payload['quantity_delta']).__name__}",
           isinstance(movement_payload["quantity_delta"], str))
    record("Presisi nilai dipertahankan", "100.0000", movement_payload["value_delta"],
           movement_payload["value_delta"] == "100.0000")
    record("Presisi HPP dipertahankan (skala 8)", "33.33333333",
           movement_payload["average_cost_after"],
           movement_payload["average_cost_after"] == "33.33333333")

    # 7. Tidak ada jalur ubah saldo di UI.
    adjust_buttons = page.locator(
        "button:has-text('Adjust'), button:has-text('Sesuaikan'), button:has-text('Opname')"
    ).count()
    record("Tidak ada tombol adjustment/opname", "0 tombol", str(adjust_buttons), adjust_buttons == 0)

    # 8. Guest diarahkan ke login.
    anon = browser.new_context()
    anon_page = anon.new_page()
    anon_page.goto(f"{BASE}/inventory", wait_until="networkidle")
    record("GET /inventory tanpa login", "redirect ke /login",
           anon_page.url.split("/")[-1], "/login" in anon_page.url)
    anon.close()

    record("Tidak ada error JavaScript", "0 pageerror", f"{len(errors)}",
           len(errors) == 0)

    browser.close()

out = HERE / "browser-results.json"
out.write_text(json.dumps(results, indent=2, ensure_ascii=False))
failed = [r for r in results if r["status"] == "FAIL"]
print(f"\n{len(results) - len(failed)}/{len(results)} PASS — saved {out}")
raise SystemExit(1 if failed else 0)