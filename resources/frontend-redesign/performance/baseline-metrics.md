# Baseline Metrics — POS(TC) Stok Grosir

Dokumen ini mencatat kondisi performa aktual **POS(TC) — Sistem Manajemen Stok dan Kasir Grosir** sebelum dilakukan optimasi. Seluruh angka di bawah ini berasal dari pengukuran langsung non-invasif; metrik yang belum dapat diukur ditandai **`NOT MEASURED`** beserta alasannya.

---

## 1. Baseline Overview

| Parameter | Nilai Terobservasi |
|---|---|
| **Tanggal Pengukuran** | 8 Desember 2026 |
| **Commit Repository** | `9711fe7` |
| **Status Aplikasi** | Aplikasi berjalan pada container Docker (`pos-tc-web` di `http://localhost:8081`, `compose.yml`) dengan build aset produksi di `public/build/` (`mtime: 2026-12-08T09:24:33Z`). |
| **Environment Server** | Docker local (`APP_ENV=local`, `APP_DEBUG=true`, Nginx + PHP-FPM + PostgreSQL 16 + Redis) |
| **Host Machine** | Microsoft Windows 11 Home Single Language, RAM ~15,2 GiB (`15.930.392 KB` visible), Node.js `v22.23.5`, npm `10.9.9` |
| **Browser** | Google Chrome `158.0.0.0` (Windows x64) via Chrome DevTools MCP |
| **Viewport Terukur** | `824 × 742` px, `devicePixelRatio: 1.5` |
| **Network Condition** | Localhost loopback (`http://localhost:8081`), *Network throttling: none*, *CPU throttling: 1x* |
| **Build Mode** | Aset terkompilasi Vite production (`public/build/manifest.json`), namun backend Laravel berjalan dalam `APP_ENV=local` (`compose.yml` L20–21). |
| **Tool Pengukuran** | Node.js `zlib` (ukuran raw/gzip/brotli), Chrome DevTools MCP (`performance_start_trace`, `lighthouse_audit`, `evaluate_script`, `list_network_requests`). |

---

## 2. Measurement Methodology
1. **Build & Asset Measurement**:
   - Menjalankan `npm run build` di host Windows gagal karena modul opsional `@rollup/rollup-win32-x64-msvc` tidak terpasang (`node_modules` terkonfigurasi untuk lingkungan container/Linux).
   - Ukuran aset diukur langsung dari artefak build aktif di `public/build/assets/` menggunakan `fs.statSync` (raw), `zlib.gzipSync({ level: 9 })` (gzip), dan `zlib.brotliCompressSync` (brotli).
2. **Browser Runtime Measurement**:
   - Menggunakan Chrome DevTools MCP pada URL publik yang dapat diakses tanpa autentikasi (`http://localhost:8081/` dan `http://localhost:8081/login`) dengan *cold reload* (`ignoreCache: true`).
3. **Lighthouse Audit**:
   - Menggunakan `lighthouse_audit` (`mode: "navigation"`, `device: "desktop"`). Catatan: Tool `lighthouse_audit` pada MCP ini mengevaluasi *Accessibility*, *Best Practices*, *SEO*, dan *Agentic Browsing* (tidak menyertakan skor *Performance* maupun TBT; metrik performa diambil dari `performance_start_trace` dan `evaluate_script`).
4. **Batasan Perbandingan**:
   - Pengukuran runtime dilakukan pada `APP_ENV=local` dan `APP_DEBUG=true` di Docker Windows; nilai TTFB tidak mewakili performa produksi Linux murni.

---

## 3. Build and Bundle Metrics

| Metrik / Artefak | Hasil Aktual | Catatan | Status |
|---|---|---|---|
| **Build Command di Host Windows (`npm run build`)** | Gagal (`1.554 ms`) | Error `Cannot find module @rollup/rollup-win32-x64-msvc`. | `NOT AVAILABLE` (di host Windows) |
| **Build Duration (Container)** | `NOT MEASURED` | Build pada `public/build/` dibuat pada `2026-12-08T09:24:33Z` sebelum sesi pengukuran ini. | `NOT MEASURED` |
| **Jumlah Chunk Output** | `2` file aset (`1` JS, `1` CSS) | Seluruh 24 halaman TSX digabung ke 1 bundle karena `import.meta.glob(..., { eager: true })` di `app.tsx` L7–9. | `MEASURED` |
| **JS Output (`app-CJPrO4tW.js`) — Raw** | `544.805 B` (`532,04 KiB`) | Berisi React 19, Inertia.js, Radix UI, Lucide, dan seluruh halaman TSX. | `MEASURED` |
| **JS Output (`app-CJPrO4tW.js`) — Gzip (lvl 9)** | `146.730 B` (`143,29 KiB`) | Diukur via Node `zlib.gzipSync`. | `MEASURED` |
| **JS Output (`app-CJPrO4tW.js`) — Brotli** | `125.122 B` (`122,19 KiB`) | Diukur via Node `zlib.brotliCompressSync`. | `MEASURED` |
| **CSS Output (`app-BxylHqE4.css`) — Raw** | `52.293 B` (`51,07 KiB`) | Tailwind CSS v4 + `tw-animate-css`. | `MEASURED` |
| **CSS Output (`app-BxylHqE4.css`) — Gzip (lvl 9)** | `9.340 B` (`9,12 KiB`) | Diukur via Node `zlib.gzipSync`. | `MEASURED` |
| **CSS Output (`app-BxylHqE4.css`) — Brotli** | `8.020 B` (`7,83 KiB`) | Diukur via Node `zlib.brotliCompressSync`. | `MEASURED` |
| **Total Asset Size (JS + CSS) — Raw** | `597.098 B` (`583,10 KiB`) | `public/favicon.ico` berukuran `0 B`. Tidak ada file gambar/font lokal di `public/`. | `MEASURED` |

---

## 4. Core Web Vitals and Lighthouse (Lab)

Pengukuran dilakukan pada dua rute publik yang dapat diakses:

| Halaman | LCP (Trace) | TTFB (Trace) | Render Delay (Trace) | FCP (`paint` API) | CLS (Trace) | INP | TBT | Lighthouse Perf Score | Lighthouse A11y / BP / SEO |
|---|---|---|---|---|---|---|---|---|---|
| **`/` (`Welcome.tsx`)** | `635 ms` | `490 ms` | `145 ms` | `NOT MEASURED` | `0.00` | `NOT MEASURED` | `NOT MEASURED` | `NOT MEASURED` | A11y: `87` / BP: `100` / SEO: `91` |
| **`/login` (`auth/Login.tsx`)** | `434 ms` | `283 ms` | `151 ms` | `568 ms`* | `0.00` | `NOT MEASURED` | `NOT MEASURED` | `NOT MEASURED` | A11y: `100` / BP: `100` / SEO: `91` |

> *Catatan `/login`: FCP `568 ms` diukur dari `performance.getEntriesByType('paint')` pada sesi pasca-Lighthouse (`ttfb: 433.8 ms`, `domContentLoaded: 506.3 ms`, `loadEventEnd: 554.8 ms`), sedangkan LCP `434 ms` berasal dari sesi `performance_start_trace` terpisah (`ttfb: 283 ms`).
> **Catatan A11y `/` (`87`)**: Lighthouse menandai kegagalan `color-contrast` (`2.53:1`) pada `<p class="text-sm text-neutral-600">` di `Welcome.tsx` (mode gelap sistem).

---

## 5. Page-level Performance (Halaman Terautentikasi)

Seluruh halaman operasional inti berada di balik middleware autentikasi Laravel (`auth`) dan RBAC:
- **Dashboard (`/dashboard`)**: `NOT MEASURED` (memerlukan sesi login terautentikasi & data transaksi).
- **POS Kasir (`/pos`)**: `NOT MEASURED` (memerlukan sesi login terautentikasi & data katalog).
- **Product List (`/products`)**: `NOT MEASURED` (memerlukan sesi login terautentikasi).
- **Purchases (`/purchases`)**: `NOT MEASURED` (memerlukan sesi login terautentikasi).
- **Expenses (`/expenses`)**: `NOT MEASURED` (memerlukan sesi login terautentikasi).
- **Reports (`/reports`)**: `NOT MEASURED` (memerlukan sesi login terautentikasi).

---

## 6. Interaction Performance
Seluruh metrik interaksi pengguna nyata belum dapat diukur pada sesi ini:
- Pencarian produk (`#pos-search`): `NOT MEASURED` (memerlukan akses `/pos` terautentikasi).
- Perubahan kuantitas keranjang & total keranjang: `NOT MEASURED`.
- Navigasi antar-halaman Inertia: `NOT MEASURED`.
- Filter tabel & interaksi form/modal: `NOT MEASURED`.
- Checkout UI response: `NOT MEASURED`.

---

## 7. Network Performance (Terobservasi pada `/` dan `/login`)

| Aspek Network | Hasil Aktual (`/` & `/login`) | Status |
|---|---|---|
| **Request Count (Initial Cold Load)** | `4` requests (`GET /` atau `/login`, `app-BxylHqE4.css`, `app-CJPrO4tW.js`, `favicon.ico`) | `MEASURED` |
| **HTTP Compression di Nginx Lokal** | Tidak aktif (`transferSize` JS `545.105 B` vs `encodedBodySize` `544.805 B`; CSS `52.593 B` vs `52.293 B`) | `MEASURED` |
| **Total Transfer Size (`/login`)** | `599.316 B` (~`585,27 KiB`) | `MEASURED` |
| **Cache Lifetime Aset Statis** | Lighthouse Insight `Cache`: *estimated wasted bytes: 597.6 kB* (aset `/build/assets/*` belum memiliki header cache jangka panjang pada konfigurasi lokal) | `MEASURED` |
| **API Request Duration (POS / Filter / Checkout)** | `NOT MEASURED` (memerlukan sesi terautentikasi) | `NOT MEASURED` |

---

## 8. Findings

### 8.1 Verified Findings
1. **Single Eager JS Bundle (`app.tsx` L7–9)**: Seluruh 24 halaman dikompilasi ke dalam satu file `app-CJPrO4tW.js` (`544.805 B` raw / `146.730 B` gzip).
2. **Nginx Lokal Tidak Mengaktifkan Gzip/Brotli & Cache Header**: Browser mengunduh `545 KB` JS dan `52 KB` CSS tanpa kompresi HTTP pada `http://localhost:8081` (`wasted bytes: 597.6 kB`).
3. **CLS `0.00` pada Halaman Publik**: Tidak terjadi pergeseran layout pada `/` dan `/login`.
4. **Kontras Aksesibilitas di `Welcome.tsx` (Dark Mode)**: Lighthouse mendeteksi kontras `2.53:1` pada `text-neutral-600` di background gelap.

### 8.2 Potential Bottlenecks & Performance Risks
1. **Pertumbuhan Bundle**: Menambahkan komponen UI baru (`Dialog`, `Table`, `Combobox`, `Chart`) ke eager bundle akan langsung memperlambat *parse/compile* awal di semua rute, termasuk `/login` dan `/pos`.
2. **Katalog POS tanpa Pagination (`sales/Index.tsx`)**: `sales/Index.tsx` menerima `catalog: CatalogRow[]` dan memfilter di memori browser; jika katalog mencapai target PRD `20.000 SKU` (`PRD PROPOSED TARGET`), payload awal dan filter `.toLowerCase().includes()` di client berisiko menjadi bottleneck utama.
3. **TTFBLokal `283 ms – 490 ms`**: Pada `APP_ENV=local` di Docker Windows (`9p/DrvFs` bind mount), TTFB relatif tinggi untuk halaman sederhana; perlu diukur ulang pada lingkungan produksi Linux/`APP_DEBUG=false`.

### 8.3 Not Measured / Not Applicable
- **INP, TBT, Lighthouse Performance Score**: `NOT MEASURED` (keterbatasan tool MCP & belum ada data RUM/field).
- **Halaman Terautentikasi & Uji Beban (`20.000 SKU`, `10 terminal`, `2.000 transaksi/hari`)**: `NOT MEASURED` (tidak ada kredensial uji pada prompt dan di luar ruang lingkup tugas dokumentasi).

---

## 9. Limitations
1. **Build Host Windows**: `npm run build` gagal di host Windows karena ketiadaan `@rollup/rollup-win32-x64-msvc` (tidak diinstal karena larangan mengubah `node_modules`/dependency).
2. **Akses Terbatas pada Rute Publik**: Pengukuran browser hanya mencakup `/` dan `/login` karena halaman operasional memerlukan autentikasi pengguna.
3. **Lingkungan Local Development**: Server berjalan di Docker Desktop Windows dengan `APP_ENV=local` dan `APP_DEBUG=true`.
4. **Keterbatasan Tool Lighthouse MCP**: `lighthouse_audit` MCP mengecualikan kategori *Performance* (skor Performance & TBT tidak tersedia dalam output tool).

---

## 10. Baseline Summary

| Metric | Result | Unit | Environment | Status | Evidence |
|---|---|---|---|---|---|
| JS Bundle Size (Raw) | `544.805` | Bytes | Vite build (`public/build/assets/`) | `MEASURED` | `app-CJPrO4tW.js` via Node `fs` |
| JS Bundle Size (Gzip-9) | `146.730` | Bytes | Vite build (`public/build/assets/`) | `MEASURED` | Node `zlib.gzipSync` |
| JS Bundle Size (Brotli) | `125.122` | Bytes | Vite build (`public/build/assets/`) | `MEASURED` | Node `zlib.brotliCompressSync` |
| CSS Bundle Size (Raw) | `52.293` | Bytes | Vite build (`public/build/assets/`) | `MEASURED` | `app-BxylHqE4.css` via Node `fs` |
| CSS Bundle Size (Gzip-9) | `9.340` | Bytes | Vite build (`public/build/assets/`) | `MEASURED` | Node `zlib.gzipSync` |
| CSS Bundle Size (Brotli) | `8.020` | Bytes | Vite build (`public/build/assets/`) | `MEASURED` | Node `zlib.brotliCompressSync` |
| Chunk Count | `2` (`1` JS, `1` CSS) | Files | Vite build (`manifest.json`) | `MEASURED` | `public/build/manifest.json` |
| LCP (`/`) | `635` | ms | Chrome `158`, `localhost:8081` (`APP_ENV=local`) | `MEASURED` | `performance_start_trace` |
| LCP (`/login`) | `434` | ms | Chrome `158`, `localhost:8081` (`APP_ENV=local`) | `MEASURED` | `performance_start_trace` |
| FCP (`/login`) | `568` | ms | Chrome `158`, `localhost:8081` (`APP_ENV=local`) | `MEASURED` | `performance.getEntriesByType('paint')` |
| CLS (`/` & `/login`) | `0.00` | Score | Chrome `158`, `localhost:8081` | `MEASURED` | `performance_start_trace` |
| TTFB (`/`) | `490` | ms | Docker local (`APP_ENV=local`) | `MEASURED` | `performance_start_trace` |
| TTFB (`/login`) | `283` | ms | Docker local (`APP_ENV=local`) | `MEASURED` | `performance_start_trace` |
| Transfer Size (`/login`) | `599.316` | Bytes | Nginx local (uncompressed) | `MEASURED` | `evaluate_script` Resource Timing |
| Accessibility Score (`/`) | `87` | Score (0–100) | Lighthouse MCP (`desktop`) | `MEASURED` | `lighthouse_audit` |
| Accessibility Score (`/login`) | `100` | Score (0–100) | Lighthouse MCP (`desktop`) | `MEASURED` | `lighthouse_audit` |
| INP / TBT / Perf Score | `—` | ms / Score | — | `NOT MEASURED` | Tidak tersedia pada tool / tidak ada data RUM |
| Authenticated Pages (`/dashboard`, `/pos`, dll.) | `—` | ms | — | `NOT MEASURED` | Memerlukan sesi terautentikasi |
| Interaction Latency (POS & Table) | `—` | ms | — | `NOT MEASURED` | Memerlukan sesi terautentikasi |
| Load Test (`20.000 SKU`, `10 terminal`) | `—` | — | — | `NOT MEASURED` | Belum dilakukan uji beban |
