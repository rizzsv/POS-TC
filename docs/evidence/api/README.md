# Evidence API TC POS

| Berkas | Isi |
| --- | --- |
| `archive/api-results-26pass-2fail-2026-12-04T21-39Z.json` | Hasil run LAMA: 26 PASS, 2 FAIL (CSRF, POST product units). Disimpan utuh, tidak ditimpa. |
| `api-results.json` | Hasil run TERBARU setelah skrip diperbaiki. |
| `api_check.py` | Skrip verifikasi (Playwright + Chromium). |
| `route_contract_check.py` | Pembanding route aktual ↔ OpenAPI ↔ Postman. |
| `route-contract-report.json` | Keluaran pembanding terakhir. |
| `swagger_ui_check.py`, `swagger-results.json`, `swagger-ui.png` | Verifikasi Swagger UI. |

## Kenapa dua FAIL lama hilang

Bukan karena status diubah manual — request-nya yang diperbaiki.

1. **CSRF.** Laravel 13 (`PreventRequestForgery`) meloloskan request yang
   membawa `Sec-Fetch-Site: same-origin`. Chromium memasang header itu pada
   setiap `fetch` dari halaman, jadi uji CSRF dari halaman selalu berakhir 422
   (validasi kredensial), bukan 419. Pembuktian sekarang memakai HTTP client
   non-browser (`context.request`) yang tidak mengirim header tersebut. Middleware
   CSRF tidak dinonaktifkan dan tidak ada perilaku aplikasi yang diubah.

2. **POST product units.** `ProductService::create()` sudah memasang satuan
   dasar (`conversion_factor = 1`, `is_base_unit = true`) pada produk. Skrip lama
   mengirim `unit_id` satuan dasar yang sama → ditolak `PRODUCT_UNIT_DUPLICATE`.
   Sekarang dibuat satuan kemasan baru lebih dulu, lalu request menguji
   pembuatan satuan kemasan yang sebenarnya.

## Menjalankan

```bash
API_EMAIL=... API_PASSWORD=... \
  /home/vaaleant/.local/share/uv/tools/playwright/bin/python docs/evidence/api/api_check.py

python3 docs/evidence/api/route_contract_check.py   # butuh container pos-tc-app
```
