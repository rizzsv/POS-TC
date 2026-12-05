"""Verifikasi nyata TC POS API memakai Playwright + Chromium.

Kenapa Playwright, bukan Newman: aplikasi memakai cookie session + CSRF.
Chromium Playwright punya cookie jar sungguhan.

Mekanisme CSRF Laravel 13 (`Illuminate\Foundation\Http\Middleware\
PreventRequestForgery`) — semuanya diverifikasi langsung terhadap aplikasi:

1. `hasValidOrigin()` meloloskan request bila `Sec-Fetch-Site: same-origin`.
   Chromium memasang header itu pada SEMUA fetch dari halaman yang sama,
   sehingga CSRF tidak pernah diuji dari halaman biasa — hasilnya 422 dari
   validasi login, bukan 419.
2. HTTP client non-browser (termasuk `context.request` / Playwright API
   request) tidak mengirim `Sec-Fetch-Site`, jadi COCOK untuk membuktikan
   token benar-benar dicek: tanpa token → 419, token salah → 419,
   `X-XSRF-TOKEN` yang di-decode dari cookie `XSRF-TOKEN` → lolos CSRF.
3. `redirect: 'manual'` membuat browser mengembalikan `status 0` /
   `type opaqueredirect`, jadi status redirect tidak terbaca dari fetch.
   `context.request` dengan `max_redirects=0` membaca status 302 apa adanya.

Request non-GET tetap dikirim lewat halaman (`page.evaluate` + `fetch`)
karena `context.request` tidak berbagi cookie session dengan halaman
(session dirotasi per konteks). Konsekuensinya: request sukses terbaca
sebagai `opaqueredirect` (302 tersembunyi).

Dijalankan:
    /home/vaaleant/.local/share/uv/tools/playwright/bin/python \
        docs/evidence/api/api_check.py

Kredensial dibaca dari env (tidak di-hardcode):
    API_EMAIL, API_PASSWORD — akun Owner di environment local
    API_WRONG_PASSWORD      — password salah (default: salah-sekali)

Membuat data uji berawalan "DOC-" dan menghapusnya kembali di akhir.
Hasil dicetak sebagai JSON dan disimpan ke api-results.json.
"""

import json
import os
import pathlib
import uuid
from urllib.parse import unquote

from playwright.sync_api import sync_playwright

BASE = os.environ.get("API_BASE", "http://localhost:8081")
EMAIL = os.environ.get("API_EMAIL", "")
PASSWORD = os.environ.get("API_PASSWORD", "")
WRONG = os.environ.get("API_WRONG_PASSWORD", "salah-sekali")

HERE = pathlib.Path(__file__).parent
results = []
MARK = uuid.uuid4().hex[:8]


def record(scenario, expected, actual, ok):
    results.append({"scenario": scenario, "expected": expected, "actual": actual, "status": "PASS" if ok else "FAIL"})
    print(f"[{'PASS' if ok else 'FAIL'}] {scenario} — {actual}")


PAGE_FETCH = """
async ({method, path, body, accept}) => {
    const m = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    const headers = {'Accept': accept || 'application/json'};
    if (m) headers['X-XSRF-TOKEN'] = decodeURIComponent(m[1]);
    if (body !== null) headers['Content-Type'] = 'application/x-www-form-urlencoded';
    const res = await fetch(path, {method, headers, body, redirect: 'manual', credentials: 'same-origin'});
    let text = '';
    try { text = await res.text(); } catch (e) { text = ''; }
    const ver = res.headers.get('X-Inertia-Version');
    const loc = res.headers.get('Location');
    if (res.ok && accept && accept.includes('json') && ver) {
        // Simpan versi Inertia agar GET berikutnya bisa memakai header yang sah.
        sessionStorage.setItem('inertia_version', ver);
    }
    return {status: res.status, type: res.type, text: text.slice(0, 4000), version: ver, location: loc};
}
"""


def fetch(page, method, path, body=None, accept="application/json"):
    return page.evaluate(PAGE_FETCH, {
        "method": method,
        "path": path,
        "body": body,
        "accept": accept,
    })


with sync_playwright() as p:
    browser = p.chromium.launch()
    ctx = browser.new_context()
    page = ctx.new_page()
    page.goto(f"{BASE}/login", wait_until="networkidle")

    # 1. Cookie jar dari GET /login.
    cookies = {c["name"]: c for c in ctx.cookies()}
    record("GET /login", "200 + cookie XSRF-TOKEN & tc-pos-session",
           f"cookies={sorted(cookies)}", {"XSRF-TOKEN", "tc-pos-session"} <= set(cookies))
    record("Cookie session HttpOnly", "True", str(cookies.get("tc-pos-session", {}).get("httpOnly")),
           cookies.get("tc-pos-session", {}).get("httpOnly") is True)

    # 2. Endpoint terlindungi tanpa login (session cookie belum ada).
    r = fetch(page, "GET", "/products")
    record("GET /products tanpa login", "401 Unauthenticated.",
           f"{r['status']} {r['text'][:60]}", r["status"] == 401 and "Unauthenticated." in r["text"])

    # 3. Login kredensial salah → 422 dengan pesan generik.
    r = fetch(page, "POST", "/login", "email=doc%40nobody.test&password=" + WRONG)
    record("POST /login password salah", "422 Kredensial yang diberikan tidak cocok.",
           f"{r['status']} {r['text'][:90]}",
           r["status"] == 422 and "Kredensial yang diberikan tidak cocok." in r["text"])

    # 4. CSRF. Header `Sec-Fetch-Site: same-origin` dari Chromium membuat
    #    Laravel 13 meloloskan request tanpa token (`hasValidOrigin()`), jadi
    #    pembuktian memakai HTTP client non-browser yang tidak mengirim header
    #    itu — perilaku CSRF yang sebenarnya. Empat kasus: tanpa token, token
    #    salah, token benar (harus lolos CSRF lalu ditolak validasi kredensial),
    #    dan yang membuktikan kenapa uji dari halaman tidak bisa 419.
    def api_post(path, headers, form):
        # max_redirects=0 → 302 terbaca apa adanya, bukan diikuti.
        return ctx.request.post(f"{BASE}{path}", form=form, headers=headers, max_redirects=0)

    plain = {"Accept": "application/json"}
    creds = {"email": "a@b.c", "password": "x"}

    r_api = api_post("/login", plain, creds)
    record("POST /login tanpa header CSRF (HTTP client non-browser)", "419 CSRF token mismatch.",
           f"{r_api.status} {r_api.text()[:70]}",
           r_api.status == 419 and "CSRF token mismatch" in r_api.text())

    r_api = api_post("/login", {**plain, "X-XSRF-TOKEN": "token-palsu"}, creds)
    record("POST /login dengan X-XSRF-TOKEN palsu", "419 CSRF token mismatch.",
           f"{r_api.status} {r_api.text()[:70]}",
           r_api.status == 419 and "CSRF token mismatch" in r_api.text())

    xsrf = next((c["value"] for c in ctx.cookies() if c["name"] == "XSRF-TOKEN"), "")
    r_api = api_post("/login", {**plain, "X-XSRF-TOKEN": unquote(xsrf)}, creds)
    record("POST /login dengan X-XSRF-TOKEN asli (cookie, di-decode)", "lolos CSRF → 422 kredensial",
           f"{r_api.status} {r_api.text()[:70]}",
           r_api.status == 422 and "Kredensial yang diberikan tidak cocok." in r_api.text())

    r = page.evaluate("""async () => {
        const res = await fetch('/login', {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded',
            'Accept':'application/json'}, body:'email=a%40b.c&password=x', credentials:'same-origin'});
        return {status: res.status, text: (await res.text()).slice(0,120)};
    }""")
    record("POST /login tanpa token dari halaman (Sec-Fetch-Site: same-origin)",
           "lolos CSRF (422 kredensial) — bukti jalur hasValidOrigin()",
           f"{r['status']} {r['text'][:70]}",
           r["status"] == 422 and "Kredensial yang diberikan tidak cocok." in r["text"])

    # 5. Rate limit: 5 kegagalan untuk email+IP sama, percobaan ke-6 diblokir.
    rl_email = f"ratelimit-{MARK}%40doc.test"
    statuses = [fetch(page, "POST", "/login", f"email={rl_email}&password={WRONG}")["status"] for _ in range(5)]
    sixth = fetch(page, "POST", "/login", f"email={rl_email}&password={WRONG}")
    record("Login rate limit (5 gagal / 60s)", "422 pesan 'Terlalu banyak percobaan masuk'",
           f"attempts={statuses} sixth={sixth['status']} {sixth['text'][:80]}",
           sixth["status"] == 422 and "Terlalu banyak percobaan masuk" in sixth["text"])

    # 6. Login valid (redirect tidak terbaca dari fetch manual → opaqueredirect 0).
    r = fetch(page, "POST", "/login",
              "email=" + EMAIL.replace("@", "%40") + "&password=" + PASSWORD.replace("!", "%21"))
    record("POST /login valid", "redirect 302 (opaqueredirect di fetch)", f"status={r['status']} type={r['type']}",
           r["status"] == 0 and r["type"] == "opaqueredirect")
    page.wait_for_timeout(500)
    authed = page.evaluate("(async()=>{const r=await fetch('/users',{headers:{'Accept':'application/json'},credentials:'same-origin'});return r.status})()")
    record("Session aktif setelah login", "200 pada /users", f"{authed}", authed == 200)

    page.goto(f"{BASE}/products", wait_until="networkidle")
    version = page.evaluate("""() => {
        const el = document.querySelector('script[data-page]');
        try { return JSON.parse(el.textContent).version; } catch (e) { return null; }
    }""")
    record("Versi Inertia terdeteksi dari halaman", "non-null", str(version), bool(version))

    def inertia(path):
        st = fetch(page, "GET", path, None, "application/json")
        # X-Inertia harus dikirim sebagai header; fetch di atas tanpa header Inertia → HTML.
        return st

    r = page.evaluate(
        """async ([path, ver]) => {
            const res = await fetch(path, {headers: {'X-Inertia': 'true', 'X-Inertia-Version': ver, 'Accept': 'application/json'}, credentials: 'same-origin'});
            const t = await res.text();
            let json = null; try { json = JSON.parse(t); } catch (e) {}
            return {status: res.status, component: json && json.component, props: json && json.props, text: t.slice(0, 300)};
        }""",
        ["/products", version],
    )
    record("GET /products (X-Inertia)", "200 component=products/Index",
           f"{r['status']} component={r['component']}", r["status"] == 200 and r["component"] == "products/Index")
    per_page = (((r.get("props") or {}).get("products") or {}).get("per_page"))
    record("GET /products pagination", "per_page=20", str(per_page), per_page == 20)

    r_html = page.goto(f"{BASE}/products", wait_until="networkidle")
    record("GET /products (HTML)", "200 text/html + data-page",
           f"{r_html.status} data-page={'data-page' in page.content()}",
           r_html.status == 200 and "data-page" in page.content())

    # 7. Data uji: satuan + kategori.
    in_page = """async ([path, ver]) => {
        const res = await fetch(path, {headers: {'X-Inertia': 'true', 'X-Inertia-Version': ver, 'Accept': 'application/json'}, credentials: 'same-origin'});
        return await res.json();
    }"""
    units = page.evaluate(in_page, ["/units", version])["props"]["units"]
    cats = page.evaluate(in_page, ["/categories", version])["props"]["categories"]

    r = fetch(page, "POST", "/units",
              f"code=DOC{MARK[:6].upper()}&name=" + f"Doc%20Satuan%20{MARK}".replace(" ", "%20"))
    record("POST /units (data uji)", "redirect (302/opaqueredirect)", f"{r['status']} {r['type']}",
           r["status"] in (0, 302))
    r = fetch(page, "POST", "/categories", f"name=Doc%20Kategori%20{MARK}")
    record("POST /categories (data uji)", "redirect (302/opaqueredirect)", f"{r['status']} {r['type']}",
           r["status"] in (0, 302))

    units = page.evaluate(in_page, ["/units", version])["props"]["units"]
    cats = page.evaluate(in_page, ["/categories", version])["props"]["categories"]
    unit = next((u for u in units if u["name"] == f"Doc Satuan {MARK}"), None)
    category = next((c for c in cats if c["name"] == f"Doc Kategori {MARK}"), None)
    record("Data uji terdaftar", "unit & category ditemukan", f"unit={bool(unit)} category={bool(category)}",
           bool(unit) and bool(category))

    # 8. Validasi: POST /products tanpa base_unit_id → 422.
    r = fetch(page, "POST", "/products", f"sku=DOC-{MARK}-X&name=Doc%20Uji")
    record("POST /products tanpa base_unit_id", "422 errors.base_unit_id",
           f"{r['status']} {r['text'][:120]}",
           r["status"] == 422 and "base_unit_id" in r["text"])

    if unit and category:
        r = fetch(page, "POST", "/products",
                  f"sku=DOC-{MARK}&name=Doc%20Produk%20{MARK}&base_unit_id={unit['id']}"
                  f"&category_id={category['id']}&minimum_stock=5&purchase_price=1000&sale_price=1500")
        record("POST /products (data uji)", "redirect (302/opaqueredirect)", f"{r['status']} {r['type']}",
               r["status"] in (0, 302))

        r = fetch(page, "POST", "/products", f"sku=DOC-{MARK}&name=duplikat&base_unit_id={unit['id']}")
        record("POST /products SKU duplikat", "422 errors.sku", f"{r['status']} {r['text'][:140]}",
               r["status"] == 422 and "sku" in r["text"])

        products = page.evaluate(in_page, [f"/products?search=DOC-{MARK}", version])["props"]["products"]
        product = products["data"][0] if products["data"] else None
        record("GET /products?search=", "produk uji ditemukan", f"jumlah={len(products['data'])}", bool(product))

    if unit and category and product:
        r = fetch(page, "PUT", f"/products/{product['id']}", f"name=Doc%20Produk%20Edit%20{MARK}")
        record("PUT /products/{id}", "redirect", f"{r['status']} {r['type']}", r["status"] in (0, 302))

        # Satuan kemasan harus memakai satuan LAIN: `ProductService::create()`
        # sudah memasang satuan dasar (conversion_factor=1) pada produk, sehingga
        # memakai `unit['id']` di sini akan ditolak sebagai PRODUCT_UNIT_DUPLICATE
        # dan request tidak pernah menguji pembuatan satuan kemasan.
        pack_name = f"Doc Kemasan {MARK}"
        r = fetch(page, "POST", "/units", f"code=PK{MARK[:6].upper()}&name=Doc%20Kemasan%20{MARK}")
        record("POST /units (satuan kemasan)", "redirect (302/opaqueredirect)", f"{r['status']} {r['type']}",
               r["status"] in (0, 302))
        units = page.evaluate(in_page, ["/units", version])["props"]["units"]
        pack = next((u for u in units if u["name"] == pack_name), None)
        record("Satuan kemasan terdaftar", "ditemukan & berbeda dari satuan dasar",
               f"pack={bool(pack)} berbeda={bool(pack) and pack['id'] != unit['id']}",
               bool(pack) and pack["id"] != unit["id"])

        if pack:
            r = fetch(page, "POST", f"/products/{product['id']}/units",
                      f"unit_id={pack['id']}&conversion_factor=12&sale_price=18000")
            record("POST /products/{id}/units (satuan kemasan)", "redirect", f"{r['status']} {r['type']}",
                   r["status"] in (0, 302))

            # Faktor konversi 1 dilarang (keputusan C2): harus 422 pada field yang benar.
            r = fetch(page, "POST", f"/products/{product['id']}/units",
                      f"unit_id={pack['id']}&conversion_factor=1")
            record("POST /products/{id}/units conversion_factor=1", "422 conversion_factor",
                   f"{r['status']} {r['text'][:120]}",
                   r["status"] == 422 and "conversion_factor" in r["text"])

            r = fetch(page, "POST", f"/products/{product['id']}/units",
                      f"unit_id={pack['id']}&conversion_factor=12")
            record("POST /products/{id}/units duplikat", "422 conversion_factor",
                   f"{r['status']} {r['text'][:120]}",
                   r["status"] == 422 and "conversion_factor" in r["text"])

        # Bersihkan: hapus satuan kemasan lalu produk uji lalu satuan uji.
        row = page.evaluate(in_page, [f"/products?search=DOC-{MARK}", version])["props"]["products"]["data"][0]
        for pu in row.get("product_units", []):
            if not pu.get("is_base_unit"):
                fetch(page, "DELETE", f"/products/{product['id']}/units/{pu['id']}")
        r = fetch(page, "DELETE", f"/products/{product['id']}")
        record("DELETE /products/{id} (bersihkan data uji)", "redirect", f"{r['status']} {r['type']}",
               r["status"] in (0, 302))

        if pack:
            r = fetch(page, "DELETE", f"/units/{pack['id']}")
            record("DELETE /units/{id} (bersihkan satuan kemasan)", "redirect", f"{r['status']} {r['type']}",
                   r["status"] in (0, 302))

    # 9. Objek di luar business → 404 DomainException (bukan 403).
    r = fetch(page, "PUT", "/users/00000000-0000-0000-0000-000000000000/access", "")
    record("PUT /users/{uuid-asing}/access", "404 BUSINESS_SCOPE_DENIED",
           f"{r['status']} {r['text'][:120]}",
           r["status"] == 404 and "BUSINESS_SCOPE_DENIED" in r["text"])

    # 10. Last-owner protection: nonaktifkan diri sendiri (satu-satunya Owner) → 422.
    me = page.evaluate(in_page, ["/users", version])["props"]["users"][0]
    r = fetch(page, "PUT", f"/users/{me['id']}",
              "name=" + me["name"].replace(" ", "%20") + "&email=" + me["email"].replace("@", "%40") + "&is_active=0")
    record("PUT /users/{self} nonaktifkan Owner terakhir", "422 LAST_OWNER_PROTECTED",
           f"{r['status']} {r['text'][:140]}",
           r["status"] == 422 and ("Owner aktif" in r["text"] or "LAST_OWNER" in r["text"]))

    # 11. 404 pada model binding produk tidak ada.
    r = fetch(page, "PUT", "/products/00000000-0000-0000-0000-000000000000", "name=x")
    record("PUT /products/{uuid-asing}", "404", f"{r['status']} {r['text'][:80]}", r["status"] == 404)

    # 12. Logout lewat halaman lalu pastikan session tidak sah.
    r = fetch(page, "POST", "/logout", None, "text/html")
    record("POST /logout", "redirect ke /login", f"{r['status']} {r['type']}", r["status"] in (0, 302))
    after = page.evaluate("(async()=>{const r=await fetch('/products',{headers:{'Accept':'application/json'},credentials:'same-origin'});return r.status})()")
    record("GET /products setelah logout", "401", str(after), after == 401)

    browser.close()

out = HERE / "api-results.json"
out.write_text(json.dumps(results, indent=2, ensure_ascii=False))
failed = [r for r in results if r["status"] == "FAIL"]
print(f"\n{len(results) - len(failed)}/{len(results)} PASS — saved {out}")
raise SystemExit(1 if failed else 0)
