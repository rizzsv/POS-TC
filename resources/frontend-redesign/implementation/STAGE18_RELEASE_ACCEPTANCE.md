# Stage 18 — Integration, Regression & Release Acceptance Report

- **Tanggal**: 10 Desember 2026
- **Project**: POS(TC) — Sistem Manajemen Stok dan Kasir Grosir
- **Branch**: `feature/FE-17-18-release-readiness` (base commit: `519a548`)
- **Keputusan Rilis (Release Decision)**: **`DITERIMA DENGAN CATATAN`**
- **Laporan Performa Terkait**: `resources/frontend-redesign/performance/stage17-performance-report.md` (tidak menimpa `baseline-metrics.md`)

---

## 1. Ringkasan Eksekutif & Keputusan Rilis

### Keputusan: **`DITERIMA DENGAN CATATAN`**

**Dasar Bukti (`VERIFIED`)**:
- **0 Blocker, 0 Critical, 0 Open Major** pada seluruh scope frontend Stage 1–18.
- **100% seluruh automated verification gate PASS** pada production build hasil optimasi Stage 17 (`vite build`, `0` source maps):
  - `npx tsc --noEmit`: **PASS** (`0` error)
  - `npx oxlint`: **PASS** (`0` warning, `0` error pada `54` file)
  - `npm run build` (`vite build`): **PASS** (`2.982` modul, `2m 58s`, `app.js` `13.48 KiB` gzip-9 `<= 110 KiB`, `app.css` `12.94 KiB` gzip-9 `<= 20 KiB`)
  - PHPUnit Feature & Unit (`php vendor/bin/phpunit`): **PASS — `105 tests, 298 assertions`** (`27.448s`)
  - PHPUnit PostgreSQL Integration, HTTP & Concurrency (`php vendor/bin/phpunit -c phpunit.concurrency.xml`): **PASS — `476 tests, 2.275 assertions`** (`09:06.181`)
  - Playwright E2E, Responsive & Accessibility (8 suite): **PASS — `35/35 tests`** (`49.366s` akumulasi)
- **1 Defect Major (`DEF-01`)** ditemukan saat release gate dan telah **diperbaiki (`CLOSED`)** di `resources/js/components/ui/alert-dialog.tsx`, lalu diverifikasi ulang pada build produksi penuh.
- **Backend READ-ONLY terjaga**: `0` file backend diubah, `0` dependency baru ditambahkan, `0` file referensi/Handbook/baseline ditimpa, seluruh file untracked milik Owner terlindungi.

**Catatan yang Menyertai Keputusan (Alasan `DITERIMA DENGAN CATATAN`, bukan `DITERIMA` mutlak)**:
1. **Carry-over Backend (`READ-ONLY` di luar scope Stage 17–18)**:
   - `AC-SEC-02`: `ProductController::index()` masih mengirim `purchase_price` dalam payload halaman produk (perlu keputusan/perbaikan backend terpisah).
   - `ExpenseController`: `orWhere` pada pencarian belum dikelompokkan dalam closure (potensi pelebaran filter saat kombinasi query).
   - `SaleController::index()`: mengirim katalog penuh lewat Inertia props — terverifikasi aman hingga `2.000 SKU` (`60.38 ms`), namun perlu endpoint pencarian server-side jika katalog produksi mendekati target PRD `20.000 SKU`.
2. **Item `NOT VERIFIED` di Lingkungan Headless Docker Lokal**:
   - Screen reader fisik (NVDA, JAWS, VoiceOver) dan perangkat sentuh fisik (iOS/Android).
   - Real-User Monitoring (RUM) produksi dan uji beban multi-terminal simultan (`20.000 SKU`).
   - Header `gzip`/`brotli` dan `Cache-Control: immutable` pada Nginx produksi (konfigurasi infrastruktur).
   - Unit test runner JavaScript/React (`vitest`/`jest`) tidak terpasang di `package.json`; pengujian frontend terotomatisasi berjalan via `tsc`, `oxlint`, dan `35` test Playwright E2E.

---

## 2. Daftar Perintah Verifikasi & Hasil Aktual

| # | Kategori | Perintah Aktual | Durasi | Hasil | Status |
|---|---|---|---|---|---|
| 1 | TypeScript | `npx tsc --noEmit` | ~4s | `0` error | **VERIFIED (PASS)** |
| 2 | Linter | `npx oxlint` | ~1s | `0` warning, `0` error (`54` file) | **VERIFIED (PASS)** |
| 3 | Production Build | `npm run build` (`vite build`) | `2m 58s` | `2.982` modul, `0` source maps | **VERIFIED (PASS)** |
| 4 | Static Hygiene Scan | Regex scan `resources/js/**/*.{ts,tsx}` | <1s | `any: 0`, `@ts-ignore: 0`, `console.log: 0`, `debugger: 0`, `TODO/FIXME: 0`, `decorative top border: 0` | **VERIFIED (PASS)** |
| 5 | Removed Features Scan | Scan `routes/web.php` | <1s | `0` route aktif untuk shift, opname, adjustment, credit, receivable, return, refund, void, approval, barcode, hold | **VERIFIED (PASS)** |
| 6 | PHPUnit Feature & Unit | `docker exec pos-tc-app php vendor/bin/phpunit` | `27.448s` | `OK (105 tests, 298 assertions)` | **VERIFIED (PASS)** |
| 7 | PHPUnit PostgreSQL & Concurrency | `docker exec pos-tc-app php vendor/bin/phpunit -c phpunit.concurrency.xml` | `09:06.181` | `OK (476 tests, 2275 assertions)` | **VERIFIED (PASS)** |
| 8 | Playwright Responsive (Stage 15) | `python3 -m unittest tests/Frontend/stage15_responsive.py` | `12.341s` | `7/7 OK` | **VERIFIED (PASS)** |
| 9 | Playwright A11y (Stage 16) | `python3 -m unittest tests/Frontend/stage16_a11y.py` | `5.782s` | `2/2 OK` | **VERIFIED (PASS)** |
| 10 | Playwright FT-01 Auth/RBAC | `python3 -m unittest tests/Frontend/ft01_browser.py` | `14.537s` | `11/11 OK` | **VERIFIED (PASS)** |
| 11 | Playwright FT-07 Inventory/HPP | `python3 -m unittest tests/Frontend/ft07_browser.py` | `3.192s` | `3/3 OK` | **VERIFIED (PASS)** |
| 12 | Playwright FT-10 POS Checkout | `python3 -m unittest tests/Frontend/ft10_browser.py` | `8.376s` | `5/5 OK` | **VERIFIED (PASS)** |
| 13 | Playwright FT-17 Dashboard/Nav | `python3 -m unittest tests/Frontend/ft17_browser.py` | `4.210s` | `3/3 OK` | **VERIFIED (PASS)** |
| 14 | Playwright FT-18 Reports/Export | `python3 -m unittest tests/Frontend/ft18_browser.py` | `2.706s` | `2/2 OK` | **VERIFIED (PASS)** |
| 15 | Playwright FT-19 Import CSV | `python3 -m unittest tests/Frontend/ft19_browser.py` | `2.678s` | `2/2 OK` | **VERIFIED (PASS)** |

---

## 3. Verifikasi End-to-End per Alur Operasional (Flow 1–9)

| Flow | Alur Operasional | Bukti Otomatis | Status |
|---|---|---|---|
| **1** | Login, Session, Logout, Redirect & RBAC Navigation | `ft01_browser.py` (`11/11`), `ft17_browser.py` (`3/3`), `phpunit` (`105/105`) | **VERIFIED (PASS)** |
| **2** | Dashboard KPI, Drilldown & Global Navigation | `ft17_browser.py` (`3/3`), `stage15_responsive.py` (`7/7`), `DashboardHttpTest` (bagian dari `476/476`) | **VERIFIED (PASS)** |
| **3** | Master Data Produk, Satuan, Harga & Pemasok | `ft17_browser.py`, `ProductHttpTest`, `SupplierHttpTest` (bagian dari `476/476`) | **VERIFIED (PASS)** |
| **4** | Import Master Barang CSV (Template, Preview, Error, Atomic Post) | `ft19_browser.py` (`2/2`), `ProductImportHttpTest` (bagian dari `476/476`) | **VERIFIED (PASS)** |
| **5** | Pembelian & Barang Masuk (Purchasing & Moving Weighted Average) | `PurchaseHttpTest`, `PurchaseServiceTest` (bagian dari `476/476`) | **VERIFIED (PASS)** |
| **6** | Inventory Stok, Kartu Stok & Valuasi HPP | `ft07_browser.py` (`3/3`), `InventoryHttpTest`, `InventoryConcurrencyTest` (bagian dari `476/476`) | **VERIFIED (PASS)** |
| **7** | POS Kasir, Split Payment, Uang Diterima, Kembalian, Idempotency & Anti-Double-Submit | `ft10_browser.py` (`5/5`), `stage17_bench.py` (`dblclick` = 1 POST), `SaleHttpTest`, `SaleConcurrencyTest` (bagian dari `476/476`) | **VERIFIED (PASS)** |
| **8** | Biaya Operasional (Expenses) | `ExpenseHttpTest`, `ExpenseServiceTest` (bagian dari `476/476`) | **VERIFIED (PASS)** |
| **9** | Laporan 7 Katalog & Ekspor CSV/XLSX (HPP Gating 2-Role) | `ft18_browser.py` (`2/2`), `ReportHttpTest`, `ResponseLeakageTest` (bagian dari `476/476`) | **VERIFIED (PASS)** |

---

## 4. Matriks Permission, Keamanan & Anti-Kebocoran HPP

- **Otorisasi Backend Tetap Otoritatif**: Seluruh route dilindungi middleware/permission backend; navigasi sidebar hanya menyaring tampilan UI berdasarkan `auth.permissions`.
- **Anti-Kebocoran HPP / Laba (`dashboard.view`)**:
  - `InventoryController` (`/inventory`, `/inventory/{product}/card`): pengguna tanpa `dashboard.view` tidak menerima `avg_cost` maupun nilai valuasi stok (`ft07_browser.py` + `ResponseLeakageTest` PASS).
  - `ReportController` (`/reports`, `/reports/{type}`, `/reports/{type}/export`): pengguna dengan `reports.view` tanpa `dashboard.view` hanya melihat 6 laporan umum, ditolak `403` pada `/reports/laba` dan `/reports/laba/export`, serta kolom/total/ekspor HPP & laba dihilangkan (`ft18_browser.py` + `ReportHttpTest` PASS).
- **Carry-Over Terbuka (`BLOCKED — BACKEND READ-ONLY`)**:
  - `AC-SEC-02`: `ProductController::index()` masih menyertakan `purchase_price` dalam Inertia props. Tidak diubah pada stage ini karena backend READ-ONLY.

---

## 5. Audit Layout, Fitur Dihapus, Responsive, Accessibility & Performa

1. **Konsistensi Layout & Handbook v2.0**:
   - Seluruh halaman terautentikasi menggunakan `AppShell` tunggal, navigasi global konsisten, token Warm Editorial POS (`#C94A08`, `#FAF9F6`, `#FFFFFF`, `#BD9E84`, `#C5DFDF`, `#E68815`, `#D31638`), tanpa garis dekoratif horizontal di bagian atas komponen (`0` temuan).
   - Fitur yang dihapus di Handbook v2.0 (shift, stock opname, adjustment, kredit/piutang/utang, retur/refund/void, approval, barcode, hold) terverifikasi **0 route aktif** di `routes/web.php`.
2. **Responsive (`stage15_responsive.py` — 7/7 PASS)**:
   - Terverifikasi pada desktop (`1440×900`), laptop (`1280×800`), tablet (`768×1024`), dan mobile (`360×800`) tanpa horizontal overflow yang tidak disengaja pada halaman utama, termasuk toolbar Produk, POS, Dashboard, Laporan, dan Import CSV.
3. **Accessibility & Interaction (`stage16_a11y.py` — 2/2 PASS + `ft10_browser.py` — 5/5 PASS)**:
   - Skip link ke `#main-content`, navigasi keyboard, focus trap & Escape pada drawer mobile dan `AlertDialog`, restore focus saat dibatalkan, serta focus-first-invalid saat validasi backend gagal (`DEF-01` terverifikasi `CLOSED`).
4. **Performance (`stage17-performance-report.md` — VERIFIED PASS)**:
   - `app.tsx` entry JS turun dari `136.19 KiB` menjadi **`13.48 KiB` gzip-9** (`<= 110 KiB`), vendor chunks terpisah cacheable (`vendor-react`, `vendor-inertia`, `vendor-radix`), `app.css` `12.94 KiB` (`<= 20 KiB`), `0` source maps.
   - Cold `/login` LCP median `432 ms` (`<= 2500 ms`), CLS `0.00` (`<= 0.05`), POS Search 2.000 SKU `60.38 ms` (`<= 1000 ms`), Cart Add/Qty/Remove `<= 67 ms` (`<= 200 ms`), Checkout double-click `1` POST request.

---

## 6. Defect Register

| ID | Severity | Lokasi | Deskripsi | Status | Verifikasi |
|---|---|---|---|---|---|
| **DEF-01** | **Major** | `resources/js/components/ui/alert-dialog.tsx` | `AlertDialogContent::onCloseAutoFocus` menarik fokus kembali ke tombol pembuka (`#pos-submit`) setelah dialog konfirmasi POS ditutup akibat error validasi backend, menimpa fokus `useFocusFirstInvalid` pada field tidak valid (`#pay-amount-0`). | **CLOSED** | Dilewati jika `document.activeElement?.getAttribute("aria-invalid") === "true"`. Diverifikasi ulang pada production build: `ft10_browser.py` `5/5 PASS` & `stage16_a11y.py` `2/2 PASS`. |
| **CO-01** | Minor/Sec (Carry-over) | `app/Http/Controllers/ProductController.php` | `AC-SEC-02`: `purchase_price` masih terkirim pada `ProductController::index()`. | **OPEN (Out of Scope — Backend Read-Only)** | Menunggu approval perbaikan backend terpisah. |
| **CO-02** | Minor (Carry-over) | `app/Http/Controllers/ExpenseController.php` | `orWhere` pada pencarian belum dikelompokkan dalam closure. | **OPEN (Out of Scope — Backend Read-Only)** | Menunggu approval perbaikan backend terpisah. |

---

## 7. Perubahan File pada Branch `feature/FE-17-18-release-readiness` (Uncommitted)

- `M vite.config.ts` — Penambahan `manualChunks` (`vendor-react`, `vendor-inertia`, `vendor-radix`) untuk Stage 17.
- `M resources/js/components/ui/alert-dialog.tsx` — Perbaikan `DEF-01` pada `onCloseAutoFocus` agar tidak menimpa fokus field `[aria-invalid="true"]`.
- `A resources/frontend-redesign/performance/stage17-performance-report.md` — Laporan pengukuran & optimasi Stage 17.
- `A resources/frontend-redesign/implementation/STAGE18_RELEASE_ACCEPTANCE.md` — Laporan final Stage 18 ini.

**File Untracked Milik Owner (Terlindungi & Tidak Disentuh)**:
- `database/seeders/SupermarketDemoSeeder.php`
- `docs/user-manual/`
- `scripts/`
- `storage/backups/`
- `tests/Frontend/__pycache__/`

---

## 8. Keputusan Owner yang Diperlukan Selanjutnya

1. **Persetujuan Commit Lokal Stage 17–18**: Apakah Owner menyetujui pembuatan 1 commit lokal untuk tepat 4 file Stage 17–18 di atas pada `feature/FE-17-18-release-readiness` (tetap tanpa push/merge)?
2. **Tindak Lanjut Carry-Over Backend (`CO-01` / `AC-SEC-02` & `CO-02`)**: Apakah ingin dijadwalkan pada ticket/branch backend terpisah sebelum rilis produksi penuh?
3. **Verifikasi Staging / Infrastruktur**: Pengaktifan `gzip`/`brotli` + immutable cache header Nginx serta uji manual perangkat sentuh fisik & screen reader di lingkungan staging.
