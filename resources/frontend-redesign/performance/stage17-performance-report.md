# Stage 17 — Frontend Performance & Optimization Report

- **Tanggal**: 10 Desember 2026
- **Branch**: `feature/FE-17-18-release-readiness` (base: `519a548`)
- **Status Stage 17**: **DONE (`VERIFIED`)**
- **Catatan Sumber**: Dokumen ini tidak menimpa `baseline-metrics.md` (yang merekam commit lama `9711fe7`).

## 1. Metodologi & Kondisi Pengukuran (`ASSUMPTION` Lab)
- **Build Mode**: Production `vite build` (`public/build/manifest.json`), `0` source maps (`.map`).
- **Environment**: Docker local (`http://127.0.0.1:8081`, `APP_ENV=local`, `APP_DEBUG=true`, Nginx lokal tanpa gzip/cache header), Playwright Chromium `1280×800`, 5 pengulangan per skenario (cold context baru vs warm context terpisah).
- **Pemisahan Lab vs RUM**: Seluruh angka adalah **lab metrics** lokal; data **RUM / field** tidak tersedia (`NOT VERIFIED`).
- **Volume Uji POS (`ASSUMPTION`)**: Katalog `500` dan `2.000` SKU (client-side filter), keranjang `20` item, `5` pengulangan ubah qty cepat, `5` pengulangan hapus baris, serta uji `dblclick` konfirmasi checkout dengan latensi server simulasi `150 ms`.

## 2. Optimasi yang Diterapkan
- **Temuan**: `resources/js/app.tsx` sudah memakai route-level lazy loading (`import.meta.glob('./pages/**/*.tsx')`), namun `vite.config.ts` belum memiliki `manualChunks` sehingga `app.js` berukuran `136.19 KiB` gzip-9 (melebihi target code-split entry `<= 110 KiB` di `FRONTEND_PERFORMANCE_GUARDRAILS.md §5`) dan setiap perubahan kode aplikasi membatalkan cache vendor React/Inertia/Radix.
- **Perubahan**: Menambahkan `build.rollupOptions.output.manualChunks` di `vite.config.ts` untuk memisahkan `vendor-react`, `vendor-inertia`, dan `vendor-radix`. Tidak ada perubahan dependency, backend, business logic, maupun kontrak Inertia.

## 3. Perbandingan Baseline vs Pasca-Optimasi vs Guardrail (Median & Sebaran 5×)

| Metrik | Baseline (`519a548`) | Pasca-Optimasi (`manualChunks`) | Guardrail | Status |
|---|---|---|---|---|
| `app.tsx` entry JS (gzip-9) | `136.19 KiB` (`431.83 KiB` raw) | **`13.48 KiB`** (`40.39 KiB` raw) | `<= 110 KiB` (split) | **VERIFIED (PASS)** |
| Vendor chunks (gzip-9, cacheable) | Digabung ke `app.js` | `vendor-react` `83.44 KiB`, `vendor-inertia` `36.54 KiB`, `vendor-radix` `22.47 KiB` | Terpisah stabil | **VERIFIED (PASS)** |
| `app.css` (gzip-9) | `12.94 KiB` (`73.31 KiB` raw) | `12.94 KiB` (`73.31 KiB` raw) | `<= 20 KiB` | **VERIFIED (PASS)** |
| Production Source Maps | `0` | `0` | `0` | **VERIFIED (PASS)** |
| `/login` Cold LCP (5×) | `504 ms` (`412–1340 ms`) | **`432 ms`** (`364–556 ms`) | `<= 2500 ms` | **VERIFIED (PASS)** |
| `/login` Warm LCP (5×) | `328 ms` (`300–484 ms`) | `424 ms` (`340–504 ms`) | `<= 2500 ms` | **VERIFIED (PASS)** |
| `/login` Cold & Warm CLS (10×) | `0.00` (`0.00–0.00`) | `0.00` (`0.00–0.00`) | `<= 0.05` | **VERIFIED (PASS)** |
| POS Search 500 SKU (5×) | `84.88 ms` (`43.30–115.12 ms`) | **`40.89 ms`** (`33.34–59.80 ms`) | `<= 1000 ms` | **VERIFIED (PASS)** |
| POS Search 2.000 SKU (5×) | `110.82 ms` (`71.10–213.49 ms`) | **`60.38 ms`** (`57.72–101.22 ms`) | `<= 1000 ms` | **VERIFIED (PASS)** |
| POS Cart Add 20 item | `67.05 ms` (`61.72–80.88 ms`) | `66.56 ms` (`58.06–85.41 ms`) | `<= 200 ms` | **VERIFIED (PASS)** |
| POS Cart Qty Update (5×) | `18.81 ms` (`16.50–21.91 ms`) | `18.74 ms` (`16.77–30.01 ms`) | `<= 200 ms` | **VERIFIED (PASS)** |
| POS Cart Remove (5×) | `70.92 ms` (`57.61–72.62 ms`) | **`57.79 ms`** (`53.04–79.99 ms`) | `<= 200 ms` | **VERIFIED (PASS)** |
| Checkout Double-Click POST | `1` request | `1` request | Tepat `1` | **VERIFIED (PASS)** |

## 4. Temuan Terbuka (Di Luar Scope Frontend Read-Only)
1. **Nginx Lokal Tanpa Gzip/Cache Header**: Konfigurasi Nginx produksi sebaiknya mengaktifkan `gzip`/`brotli` dan `Cache-Control: public, max-age=31536000, immutable` untuk `/build/assets/*`.
2. **Skala Katalog 20.000 SKU (`PRD PROPOSED TARGET`)**: `SaleController::index()` mengirim seluruh katalog dalam Inertia props; jika katalog produksi tumbuh ke `20.000 SKU`, diperlukan endpoint pencarian server-side (membutuhkan persetujuan perubahan backend/kontrak).
3. **Data RUM & Uji Beban Multi-Terminal**: Belum tersedia (`NOT VERIFIED`).
