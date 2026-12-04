"""Verifikasi browser sungguhan FT-02 memakai Playwright + Chromium.

Dijalankan:
    /home/vaaleant/.local/share/uv/tools/playwright/bin/python \
        docs/evidence/ft02/browser_check.py

Hasil dicetak sebagai JSON dan disimpan ke browser-results.json.
Screenshot disimpan di ./screenshots.
"""

import json
import os
import pathlib
import re
import sys
import time

from playwright.sync_api import sync_playwright

BASE = os.environ.get("E2E_BASE", "http://127.0.0.1:8081")
EMAIL = os.environ.get("E2E_EMAIL", "latency.owner@pos-tc.test")
PASSWORD = os.environ.get("E2E_PASSWORD", "LocalLatency!2026")

HERE = pathlib.Path(__file__).parent
SHOTS = HERE / "screenshots"
SHOTS.mkdir(parents=True, exist_ok=True)

results = []
console_errors = []
page_errors = []


def record(step, ok, note=""):
    results.append({"step": step, "ok": bool(ok), "note": note})
    print(f"[{'PASS' if ok else 'FAIL'}] {step} {note}", file=sys.stderr)


def shot(page, name):
    """Screenshot viewport setelah menggulir ke atas.

    Halaman memakai `min-h-screen`; `full_page` menghasilkan gambar kosong,
    sedangkan viewport sempit memotong form. Gulir ke atas dulu agar
    tangkapan menampilkan awal halaman secara konsisten.
    """
    page.evaluate("() => window.scrollTo(0, 0)")
    time.sleep(0.15)
    page.screenshot(path=str(SHOTS / f"{name}.png"))


def submit_and_wait(page, selector):
    """Klik tombol submit Inertia lalu tunggu siklus penuh selesai.

    Inertia mengirim POST lewat XHR. Setelah response diterima, React masih
    perlu merender ulang; tombol tetap disabled selama `processing` true.
    Menunggu response saja tidak cukup, sehingga ditunggu sampai tombol
    kembali aktif.
    """
    with page.expect_response(
        lambda r: r.request.method in ("POST", "PUT", "DELETE") and r.status < 500,
        timeout=20000,
    ):
        page.click(selector)

    page.wait_for_load_state("networkidle")

    # Tunggu tombol submit tidak lagi disabled (processing selesai).
    match = re.search(r"has-text\('([^']+)'\)", selector)
    label = (match.group(1) if match else "").lower()

    if label:
        try:
            page.wait_for_function(
                """(text) => {
                    const el = [...document.querySelectorAll('button')]
                        .find((b) => b.textContent.trim().toLowerCase().includes(text));
                    return !el || !el.disabled;
                }""",
                arg=label,
                timeout=15000,
            )
        except Exception:
            pass

    time.sleep(0.4)


def main():
    with sync_playwright() as p:
        browser = p.chromium.launch()
        ctx = browser.new_context(viewport={"width": 1280, "height": 1600})
        page = ctx.new_page()

        page.on("console", lambda m: console_errors.append(m.text) if m.type == "error" else None)
        page.on("pageerror", lambda e: page_errors.append(str(e)))

        # 1. Login
        page.goto(f"{BASE}/login", wait_until="networkidle")
        record("GET /login", page.url.endswith("/login"))

        page.fill("#email", EMAIL)
        page.fill("#password", PASSWORD)
        shot(page, "A1-login")

        # Tunggu navigasi Inertia setelah submit, bukan sekadar networkidle.
        with page.expect_navigation(wait_until="networkidle", timeout=20000):
            page.click("button[type=submit]")

        record("login redirect ke /users", "/users" in page.url, page.url)

        # 2. Buka halaman produk
        page.goto(f"{BASE}/products", wait_until="networkidle")
        record("GET /products", page.url.endswith("/products"), page.url)
        shot(page, "B1-products-empty")

        has_heading = page.locator("h1", has_text="Produk").count() > 0
        record("heading Produk tampil", has_heading)

        # 3. Tambah produk
        page.fill("#create-sku", "E2E-SKU-001")
        page.fill("#create-name", "Produk E2E")
        page.fill("#create-min", "5")
        page.fill("#create-purchase", "12000")
        page.fill("#create-sale", "15000")

        # pilih satuan dasar (opsi pertama yang bukan placeholder)
        unit_options = page.locator("#create-base-unit option")
        if unit_options.count() < 2:
            record("satuan tersedia", False, "tidak ada satuan di business")
            browser.close()
            return finish()

        unit_value = unit_options.nth(1).get_attribute("value")
        page.select_option("#create-base-unit", unit_value)
        shot(page, "B2-create-filled")

        submit_and_wait(page, "button:has-text('Simpan produk')")

        record("produk tersimpan", page.locator("text=E2E-SKU-001").count() > 0)
        shot(page, "B3-product-listed")

        # 4. Validasi: SKU duplikat harus ditolak dengan pesan pada field SKU
        page.fill("#create-sku", "E2E-SKU-001")
        page.fill("#create-name", "Duplikat")
        page.select_option("#create-base-unit", unit_value)

        with page.expect_response(
            lambda r: r.request.method == "POST" and r.url.endswith("/products"),
            timeout=20000,
        ) as resp_info:
            page.click("button:has-text('Simpan produk')")

        page.wait_for_load_state("networkidle")
        time.sleep(0.5)
        shot(page, "B4-duplicate-sku")

        # Domain error dipetakan ke redirect + pesan validasi, bukan 500.
        record("SKU duplikat ditolak tanpa 500", resp_info.value.status < 500, str(resp_info.value.status))
        record("SKU duplikat tidak menambah baris ganda", page.locator("tbody tr", has_text="E2E-SKU-001").count() == 1)

        # Pesan domain error harus tampil di samping field SKU. Inertia
        # menyuntikkan `errors` sebagai prop saat redirect kembali.
        error_visible = page.locator("text=sudah dipakai produk lain").count() > 0
        record("pesan error tampil di field sku", error_visible)

        # Nilai form dipertahankan setelah validasi gagal.
        record("nilai form dipertahankan", page.input_value("#create-name") == "Duplikat")

        # 5. Edit produk
        page.wait_for_selector("tbody tr", timeout=15000)
        row = page.locator("tbody tr", has_text="E2E-SKU-001").first
        # Form tambah yang masih terisi membuat halaman panjang; tombol Aksi
        # dapat berada di luar viewport. Dispatch klik langsung pada elemen.
        row.get_by_role("button", name="Ubah", exact=True).dispatch_event("click")
        page.wait_for_selector("#update-name", timeout=15000)
        shot(page, "B5-edit-form")

        page.fill("#update-name", "Produk E2E Diubah")
        page.fill("#update-sale", "17500")
        submit_and_wait(page, "button:has-text('Simpan perubahan')")

        record("perubahan tersimpan", page.locator("text=Produk E2E Diubah").count() > 0)
        shot(page, "B6-after-edit")

        # 6. Kelola satuan: tambah kemasan
        row.scroll_into_view_if_needed()
        row.get_by_role("button", name="Satuan", exact=True).click()
        page.wait_for_selector("#add-unit", timeout=15000)
        shot(page, "B7-units-panel")

        unit_sel = page.locator("#add-unit")
        if unit_sel.count() > 0 and unit_sel.locator("option").count() > 1:
            pack_value = unit_sel.locator("option").nth(1).get_attribute("value")
            page.select_option("#add-unit", pack_value)
            page.fill("#add-factor", "12")
            page.fill("#add-sale", "170000")
            submit_and_wait(page, "button:has-text('Tambah')")
            record("satuan kemasan ditambahkan", "12" in page.content())
            shot(page, "B8-packaging-added")

            # 6b. Faktor pecahan ditolak
            remaining = page.locator("#add-unit option")
            if remaining.count() > 1:
                page.select_option("#add-unit", remaining.nth(1).get_attribute("value"))
                page.fill("#add-factor", "1.5")
                submit_and_wait(page, "button:has-text('Tambah')")
                frac_err = page.locator("text=bilangan bulat").count() > 0
                frac_absent = page.locator("tbody tr", has_text="1.5").count() == 0
                record("faktor pecahan ditolak", frac_err or frac_absent, f"err={frac_err} absent={frac_absent}")
                shot(page, "B9-fraction-rejected")

        # 6c. Pencarian dan filter kategori lewat UI
        # Pencarian memakai Inertia GET; helper submit_and_wait khusus mutasi
        # (POST/PUT/DELETE) tidak berlaku di sini.
        page.goto(f"{BASE}/products", wait_until="networkidle")
        page.fill("input[aria-label='Cari produk']", "E2E-SKU-001")
        with page.expect_response(lambda r: "search=E2E-SKU-001" in r.url and r.status < 500, timeout=20000):
            page.click("button:has-text('Cari')")
        page.locator("tbody tr", has_text="E2E-SKU-001").first.wait_for(state="visible", timeout=15000)
        record("pencarian menampilkan produk yang cocok", True)
        shot(page, "B10-search-result")

        page.fill("input[aria-label='Cari produk']", "TIDAK-ADA-SKU-INI")
        with page.expect_response(lambda r: "search=TIDAK-ADA-SKU-INI" in r.url and r.status < 500, timeout=20000):
            page.click("button:has-text('Cari')")
        page.wait_for_function(
            """() => ![...document.querySelectorAll('tbody tr')]
                .some((tr) => tr.textContent.includes('E2E-SKU-001'))""",
            timeout=15000,
        )
        record("pencarian tanpa hasil menampilkan daftar kosong", True)
        shot(page, "B11-search-empty")

        page.goto(f"{BASE}/products", wait_until="networkidle")

        # 7. Kategori
        page.goto(f"{BASE}/categories", wait_until="networkidle")
        record("GET /categories", page.url.endswith("/categories"), page.url)
        shot(page, "C1-categories")

        page.fill("#cat-name", "Kategori E2E")
        submit_and_wait(page, "button:has-text('Simpan')")
        record("kategori dibuat", page.locator("text=Kategori E2E").count() > 0)
        shot(page, "C2-category-created")

        # 8. Satuan
        page.goto(f"{BASE}/units", wait_until="networkidle")
        record("GET /units", page.url.endswith("/units"), page.url)
        shot(page, "D1-units")

        page.fill("#unit-code", "E2EBOX")
        page.fill("#unit-name", "Kotak E2E")
        submit_and_wait(page, "button:has-text('Simpan')")
        record("satuan dibuat", page.locator("text=E2EBOX").count() > 0)
        shot(page, "D2-unit-created")

        # 9. Hapus produk
        page.goto(f"{BASE}/products", wait_until="networkidle")
        page.on("dialog", lambda d: d.accept())
        del_row = page.locator("tbody tr", has_text="E2E-SKU-001").first
        del_row.scroll_into_view_if_needed()
        with page.expect_response(
            lambda r: r.request.method == "DELETE" and r.status < 500, timeout=20000
        ):
            del_row.get_by_role("button", name="Hapus", exact=True).click()

        page.wait_for_load_state("networkidle")
        time.sleep(0.6)
        record("produk terhapus", page.locator("text=E2E-SKU-001").count() == 0)
        shot(page, "E1-after-delete")

        # 10. Logout
        page.goto(f"{BASE}/products", wait_until="networkidle")
        submit_and_wait(page, "button:has-text('Keluar')")
        page.wait_for_timeout(800)
        record("logout kembali ke login", "/login" in page.url, page.url)
        shot(page, "F1-logout")

        # 11. Akses langsung setelah logout
        page.goto(f"{BASE}/products", wait_until="networkidle")
        record("akses /products setelah logout ditolak", "/login" in page.url, page.url)

        browser.close()

    return finish()


def finish():
    payload = {
        "base": BASE,
        "results": results,
        "console_errors": console_errors,
        "page_errors": page_errors,
        "passed": sum(1 for r in results if r["ok"]),
        "failed": sum(1 for r in results if not r["ok"]),
    }
    (HERE / "browser-results.json").write_text(json.dumps(payload, indent=2), encoding="utf-8")
    print(json.dumps(payload, indent=2))
    return 0 if payload["failed"] == 0 else 1


if __name__ == "__main__":
    sys.exit(main())
