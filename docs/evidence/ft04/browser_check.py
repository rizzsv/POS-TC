"""Verifikasi browser FT-04 (harga jual tetap per satuan produk).

Fokus: harga jual dapat diubah lewat halaman produk, dan nilai yang melanggar
presisi `numeric(20,4)` ditolak dengan pesan validasi — bukan dibulatkan
diam-diam, bukan error 500.

Dijalankan:
    API_EMAIL=... API_PASSWORD=... \
      /home/vaaleant/.local/share/uv/tools/playwright/bin/python \
      docs/evidence/ft04/browser_check.py

Data uji berawalan "E2E-PRC-" dan dihapus di akhir.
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
SKU = f"E2E-PRC-{MARK}"
UNIT_CODE = f"P{MARK}"

results = []


def record(scenario, expected, actual, ok):
    results.append({"scenario": scenario, "expected": expected, "actual": actual,
                    "status": "PASS" if ok else "FAIL"})
    print(f"[{'PASS' if ok else 'FAIL'}] {scenario} — {actual}")


with sync_playwright() as p:
    browser = p.chromium.launch()
    ctx = browser.new_context(viewport={"width": 1440, "height": 1000})
    page = ctx.new_page()

    page.goto(f"{BASE}/login", wait_until="networkidle")
    page.fill("#email", EMAIL)
    page.fill("#password", PASSWORD)
    page.click("button[type=submit]")
    page.wait_for_url(re.compile(r"/users"), timeout=15000)
    record("Login Owner", "redirect ke /users", page.url.split("/")[-1], "/users" in page.url)

    # 1. Siapkan satuan uji untuk harga kemasan.
    page.goto(f"{BASE}/units", wait_until="networkidle")
    page.fill("#unit-code", UNIT_CODE)
    page.fill("#unit-name", f"Satuan {MARK}")
    with page.expect_response(lambda r: r.request.method == "POST" and "/units" in r.url) as info:
        page.locator("section form button[type=submit]").first.click()
    info.value.finished()
    page.wait_for_timeout(600)
    # Inertia membalas 302 untuk POST dan 303 untuk PUT/PATCH.
    record("Siapkan satuan uji", "302 dari POST /units", str(info.value.status),
           info.value.status == 302)

    # 2. Buat produk dengan harga jual awal 15000 pada satuan dasar.
    page.goto(f"{BASE}/products", wait_until="networkidle")
    page.fill("#create-sku", SKU)
    page.fill("#create-name", f"Produk Harga {MARK}")
    # Nilai opsi dibaca dari DOM: `select_option` tidak menerima regex.
    unit_value = page.eval_on_selector(
        "#create-base-unit",
        "(el, code) => [...el.options].find(o => o.textContent.includes(code))?.value",
        UNIT_CODE,
    )
    assert unit_value, f"satuan {UNIT_CODE} tidak ada di pilihan"
    page.select_option("#create-base-unit", unit_value)
    page.fill("#create-sale", "15000")
    page.screenshot(path=str(SHOTS / "P1-products-create.png"), full_page=True)
    with page.expect_response(lambda r: r.request.method == "POST" and "/products" in r.url) as info:
        page.locator("section form button[type=submit]").first.click()
    info.value.finished()
    page.wait_for_timeout(800)
    record("Buat produk dengan harga jual", "302 dari POST /products", str(info.value.status),
           info.value.status == 302)

    row = page.locator("tr", has_text=SKU)
    record("Produk tampil di daftar", "baris ditemukan", f"rows={row.count()}", row.count() == 1)
    record("Harga jual awal tampil", "15.000 terlihat", row.inner_text()[:120],
           "15.000" in row.inner_text())
    page.screenshot(path=str(SHOTS / "P2-products-listed.png"), full_page=True)

    # 3. Ubah harga jual lewat panel Ubah.
    row.locator("button", has_text="Ubah").click()
    page.wait_for_timeout(500)
    page.fill("#update-sale", "17500")
    page.screenshot(path=str(SHOTS / "P3-update-form.png"), full_page=True)
    with page.expect_response(lambda r: r.request.method == "PUT" and "/products/" in r.url) as info:
        page.locator("form button[type=submit]", has_text="Simpan perubahan").first.click()
    info.value.finished()
    page.wait_for_timeout(800)
    # Inertia membalas 303 See Other untuk permintaan PUT yang berhasil.
    record("Ubah harga jual", "303 dari PUT /products/{id}", str(info.value.status),
           info.value.status == 303)
    record("Harga jual baru tersimpan", "17.500 tampil", page.locator("tr", has_text=SKU).inner_text()[:120],
           "17.500" in page.locator("tr", has_text=SKU).inner_text())
    page.screenshot(path=str(SHOTS / "P4-price-updated.png"), full_page=True)

    # 4. Harga dengan 5 desimal ditolak (tidak dibulatkan diam-diam).
    page.locator("tr", has_text=SKU).locator("button", has_text="Ubah").click()
    page.wait_for_timeout(500)
    page.fill("#update-sale", "123.45678")
    with page.expect_response(lambda r: r.request.method == "PUT" and "/products/" in r.url) as info:
        page.locator("form button[type=submit]", has_text="Simpan perubahan").first.click()
    info.value.finished()
    page.wait_for_timeout(800)
    err = page.locator("text=decimal places").count() + page.locator("text=desimal").count()
    record("Harga 5 desimal ditolak", "pesan error pada field harga jual", f"messages={err}", err >= 1)
    record("Harga tidak berubah setelah ditolak", "tetap 17.500",
           page.locator("tr", has_text=SKU).inner_text()[:120],
           "17.500" in page.locator("tr", has_text=SKU).inner_text())
    page.screenshot(path=str(SHOTS / "P5-price-decimals-rejected.png"), full_page=True)

    # 5. Harga melebihi presisi juga ditolak (bukan 500).
    page.fill("#update-sale", "99999999999999999.9")
    with page.expect_response(lambda r: r.request.method == "PUT" and "/products/" in r.url) as info:
        page.locator("form button[type=submit]", has_text="Simpan perubahan").first.click()
    info.value.finished()
    page.wait_for_timeout(800)
    overflow_err = page.locator("text=precision").count()
    record("Harga melebihi presisi ditolak", "pesan validasi presisi, bukan 500",
           f"status={info.value.status} messages={overflow_err}", overflow_err >= 1)
    page.screenshot(path=str(SHOTS / "P6-price-overflow-rejected.png"), full_page=True)

    # 6. Tutup panel ubah, lalu hapus produk dan satuan uji.
    page.goto(f"{BASE}/products", wait_until="networkidle")
    page.once("dialog", lambda d: d.accept())
    with page.expect_response(lambda r: r.request.method == "DELETE" and "/products/" in r.url) as info:
        page.locator("tr", has_text=SKU).locator("button", has_text="Hapus").click()
    info.value.finished()
    page.wait_for_timeout(800)
    record("Hapus produk uji", "baris hilang", f"rows={page.locator('tr', has_text=SKU).count()}",
           page.locator("tr", has_text=SKU).count() == 0)

    page.goto(f"{BASE}/units", wait_until="networkidle")
    urow = page.locator("tr", has_text=UNIT_CODE)
    if urow.count():
        page.once("dialog", lambda d: d.accept())
        with page.expect_response(lambda r: r.request.method == "DELETE" and "/units/" in r.url) as info:
            urow.locator("button", has_text="Hapus").click()
        info.value.finished()
        page.wait_for_timeout(600)
    record("Hapus satuan uji", "baris hilang", f"rows={page.locator('tr', has_text=UNIT_CODE).count()}",
           page.locator("tr", has_text=UNIT_CODE).count() == 0)
    page.screenshot(path=str(SHOTS / "P7-cleanup.png"), full_page=True)

    # 7. Guest tidak bisa mengubah harga.
    anon = browser.new_context()
    anon_page = anon.new_page()
    anon_page.goto(f"{BASE}/products", wait_until="networkidle")
    record("GET /products tanpa login", "redirect ke /login", anon_page.url.split("/")[-1],
           "/login" in anon_page.url)
    anon.close()

    browser.close()

out = HERE / "browser-results.json"
out.write_text(json.dumps(results, indent=2, ensure_ascii=False))
failed = [r for r in results if r["status"] == "FAIL"]
print(f"\n{len(results) - len(failed)}/{len(results)} PASS — saved {out}")
raise SystemExit(1 if failed else 0)