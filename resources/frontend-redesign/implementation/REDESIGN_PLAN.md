# Redesign Implementation Plan — POS(TC) Stok Grosir

## 1. Document Control

| Field | Value |
|---|---|
| **Document Purpose** | Blueprint teknis pelaksanaan frontend redesign POS(TC) — Sistem Stok dan Kasir Grosir tanpa mengubah business logic, RBAC, atau arsitektur backend. |
| **Version** | 1.0 |
| **Status** | **READY FOR REVIEW** (menunggu persetujuan *Open Decisions* oleh Project Owner sebelum eksekusi Phase 3+) |
| **Owner** | Frontend Architecture & Product Delivery (TBD — menunggu sign-off Project Owner) |
| **Last Updated** | 8 Desember 2026 |
| **Source of Truth** | 1. Keputusan Owner (`DEV_HANDBOOK.md` §6 `KD-01..09`)<br>2. Developer Handbook v2.0 (`DEV_HANDBOOK_Stok_Grosir_v2.0.html` / `DEV_HANDBOOK.md`)<br>3. Repository Aktual (`routes/web.php`, `resources/js/**`, `resources/css/app.css`) |
| **Related Documents** | - `resources/frontend-redesign/design-system/` (`color-palette.md`, `typography.md`, `spacing.md`, `components.md`, `interaction-rules.md`)<br>- `resources/frontend-redesign/responsive/` (`desktop.md`, `laptop.md`, `tablet.md`, `mobile.md`)<br>- `resources/frontend-redesign/performance/` (`FRONTEND_PERFORMANCE_GUARDRAILS.md`, `baseline-metrics.md`) |

---

## 2. Executive Summary

Redesign frontend POS(TC) diperlukan untuk menyelesaikan masalah operasional yang teridentifikasi pada implementasi aktual:
1. **Navigasi terfragmentasi**: Setiap halaman merender tombol navigasi inline yang berbeda-beda di `<header>` tanpa struktur menu terpusat.
2. **Ketiadaan komponen UI standar**: Hanya `resources/js/components/ui/button.tsx` yang tersedia; input, select, dialog, tabel, alert, dan badge ditulis ulang secara ad-hoc di tiap halaman.
3. **Alur kasir POS vertikal (`sales/Index.tsx`)**: Katalog, keranjang (`#pos-cart`), dan pembayaran ditumpuk vertikal sehingga kasir harus menggulir naik-turun saat melayani transaksi grosir.
4. **Inkonsistensi token & breakpoint**: `app.css` belum memiliki token semantik (`success`, `warning`, `info`), belum ada font lokal, serta kode halaman memakai `sm:grid-cols-4`/`5` tanpa breakpoint `md:`.
5. **Eager bundling (`app.tsx` L7–9)**: Seluruh 24 halaman TSX dimuat dalam satu chunk JS (`544.805 B` raw / `146.730 B` gzip).

**Batas Perubahan & Definisi Keberhasilan:**
Redesign **hanya** menyentuh lapisan presentasi React + Tailwind CSS + komponen `@/components/ui/`. Keberhasilan diukur melalui kepatuhan terhadap `ACCEPTANCE_CRITERIA.md`, tidak adanya regresi RBAC/bisnis/keamanan, serta pemenuhan *Performance Guardrails*.

---

## 3. Current Technical Context

| Aspek | Kondisi Aktual | Status | Bukti File |
|---|---|---|---|
| **Frontend Stack** | React `19.3.1`, TypeScript `7.0.2` (strict), Inertia.js `3.11`, Tailwind CSS `v4.0.0`, `lucide-react`, `radix-ui`, `cva` | `VERIFIED` | `package.json`, `tsconfig.json` |
| **Rendering & Entry** | Blade root `@inertia` (`app.blade.php`) + `createInertiaApp` dengan `import.meta.glob('./pages/**/*.tsx', { eager: true })` | `VERIFIED` | `resources/views/app.blade.php`, `resources/js/app.tsx` L7–9 |
| **Security Navigation** | Reload penuh pada `pageshow` (`event.persisted`) dan `router.on('navigate')` (`history` menuju `/users`) untuk cegah bfcache pasca-logout | `VERIFIED` | `resources/js/app.tsx` L38–64 |
| **Routing** | Laravel Web Routes dengan middleware `auth`, `active`, `permission:*`, dan controller Inertia | `VERIFIED` | `routes/web.php` L1–193 |
| **Layout** | Tidak ada `Sidebar`/`AppShell` bersama; setiap halaman memakai `<main className="mx-auto ... max-w-{sm|2xl|3xl|5xl|6xl} px-6 py-10">` | `VERIFIED` | `resources/js/pages/**/*.tsx` |
| **Styling & Tokens** | `@import 'tailwindcss';`, `@import 'tw-animate-css';`, token shadcn/ui `new-york` neutral di `:root` + `@media (prefers-color-scheme: dark)` | `VERIFIED` | `resources/css/app.css`, `components.json` |
| **Komponen UI** | Hanya `Button` yang tersedia di `components/ui/`. Komponen lain (`Input`, `Select`, `Dialog`, `Table`, `Badge`, `Toast`) belum ada | `VERIFIED` | `resources/js/components/ui/button.tsx` |
| **State & Data Flow** | Inertia `useForm` + `router.get`/`post` + React local `useState`/`useMemo`; tidak ada Redux/Zustand/React Query | `VERIFIED` | `sales/Index.tsx`, `products/Index.tsx`, `dashboard/Index.tsx` |
| **Build System** | Vite `7.0.7` (`@laravel/vite-plugin`, `@tailwindcss/vite`); output produksi `2` chunk (`app-CJPrO4tW.js`, `app-BxylHqE4.css`) | `VERIFIED` | `vite.config.ts`, `public/build/manifest.json` |
| **Testing Setup** | Backend: PHPUnit (`tests/Feature/**`, `tests/Concurrency/**`). Frontend: `tsc --noEmit`, `oxlint`, dan script Playwright (`docs/evidence/ft*/browser_check.py`). Belum ada unit test runner JS (Vitest/Jest). | `VERIFIED` | `package.json`, `tests/`, `docs/evidence/` |

---

## 4. Conflict Register (Context Governance)

| ID | Source A | Source B | Conflict | Impact | Proposed Resolution | Status |
|---|---|---|---|---|---|---|
| **CR-01** | `PRD_Stok_Grosir_v1.2.md` | `DEV_HANDBOOK.md` & `routes/web.php` | PRD mencantumkan Shift kasir, Stock opname/adjustment, Hold cart, Customer/piutang, Payment verification, Retur/void/refund, dan Approval/audit; Handbook v2.0 & repo aktual menghapusnya. | Risiko komponen/UI memunculkan fitur terlarang. | Patuhi Handbook v2.0 & `routes/web.php`: fitur tersebut **tidak boleh** muncul di UI. | `RESOLVED` |
| **CR-02** | `03-design-system/components.md` | `DEV_HANDBOOK.md` & `routes/web.php` | `components.md` mencantumkan contoh label badge *"Menunggu Verifikasi"* dan *"Dibatalkan/Void"* dari PRD lama. | Ambiguitas label status saat implementasi komponen `Badge`. | Pertahankan token varian `Badge`, namun gunakan **hanya** untuk status aktif di repo (mis. *Aktif/Nonaktif*, *Stok Aman/Menipis/Habis*). | `RESOLVED` |
| **CR-03** | `PRD_Stok_Grosir_v1.2.md` (`FR-OPS-005`) | `DEV_HANDBOOK.md` (`T-14`, `KD-09`) | PRD menyebut "responsif tablet" tanpa breakpoint; Handbook menetapkan desktop-first, tablet cukup *usable*. | Risiko klaim dukungan tablet tanpa bukti. | Ikuti `KD-09` dan `05-responsive/tablet/tablet.md` (best-effort usable). | `RESOLVED` |
| **CR-04** | `03-design-system/spacing.md` & `color-palette.md` | `DEV_HANDBOOK.md` & Halaman Aktual | Design System mengusulkan App Shell (`Sidebar 240px`), split-view POS `100dvh`, warna primary `#1D4ED8`, dan `--radius: 0.5rem`; sedangkan Handbook mengunci struktur layout & elemen tertentu (mis. `routes/web.php` L48: *"tanpa menu tambahan"*). | Perubahan layout mayor berisiko ditolak jika bertentangan dengan kunci Handbook. | Ajukan ke Project Owner sebagai *Open Decision* (**OD-01**, **OD-02**) sebelum Phase 3/4. | `OPEN` |
| **CR-05** | `03-design-system/typography.md` | `resources/views/app.blade.php` | `app.css` menyebut `'Instrument Sans'` tetapi aset font belum dimuat; `typography.md` mengusulkan bundling lokal WOFF2. | Penambahan aset font memengaruhi ukuran transfer/build. | Putuskan melalui **OD-03** (bundle lokal vs system-ui fallback). | `OPEN` |
| **CR-06** | `PRD_Stok_Grosir_v1.2.md` §19.1 | `DEV_HANDBOOK.md` `OQ-01` | PRD mengusulkan target `20.000 SKU`, `200 ms` keranjang, `1s` pencarian; `OQ-01` menyatakan baseline kapasitas belum ditetapkan. | Target performa belum menjadi SLA resmi. | Perlakukan angka PRD sebagai `PRD PROPOSED TARGET` hingga `OQ-01` ditutup (**OD-04**). | `OPEN` |

---

## 5. Redesign Objectives

| Objective ID | Masalah Aktual | Perubahan yang Direncanakan | Expected Outcome | Measurement Method | Related Acceptance Criteria |
|---|---|---|---|---|---|
| **OBJ-R01** | Token warna tidak punya status semantik (`success`, `warning`, `info`) dan border input tidak terstandar. | Terapkan token `color-palette.md` & `typography.md` ke `app.css`. | Konsistensi visual & kontras WCAG 2.2 AA di seluruh halaman. | Audit token CSS & Lighthouse/axe contrast check. | `AC-DS-01..04`, `AC-A11Y-04` |
| **OBJ-R02** | Hanya `Button` yang ada di `components/ui/`; form/tabel/dialog ditulis ad-hoc. | Bangun komponen inti berbasis Radix UI + Tailwind (`Input`, `Select`, `Dialog`, `AlertDialog`, `Table`, `Badge`, `Toast`, `Alert`). | Duplikasi markup UI hilang; perilaku fokus & keyboard seragam. | Inspeksi kode & `AC-COMP-*`. | `AC-COMP-01..08` |
| **OBJ-R03** | Navigasi antar-modul tersebar di header masing-masing halaman. | Terapkan App Shell (`Sidebar` + `Topbar` + `Sheet` mobile) sesuai hak akses RBAC aktual (bila **OD-01** disetujui). | Navigasi seragam tanpa membocorkan menu terlarang RBAC. | Uji navigasi per role & `PermissionTest`. | `AC-NAV-01..03`, `AC-SEC-01` |
| **OBJ-R04** | Layar Kasir (`sales/Index.tsx`) menumpuk katalog, keranjang, dan pembayaran secara vertikal. | Terapkan split-view katalog & keranjang serta pintasan keyboard/scanner (bila **OD-02** disetujui). | Kasir dapat memindai katalog & total bayar bersamaan tanpa scroll bolak-balik. | Uji alur POS & E2E checkout. | `AC-POS-01..06` |
| **OBJ-R05** | Grid `sm:grid-cols-4`/`5` memadat sejak `640px` tanpa `md:`; bundle JS tunggal `544,8 KiB`. | Perbaiki breakpoint grid (`sm:grid-cols-2 lg:grid-cols-4`) dan evaluasi route-level code splitting. | Layout rapi di desktop/laptop/tablet usable; bundle awal terkendali. | Uji viewport & `vite build` / Trace. | `AC-RESP-01..04`, `AC-PERF-01..04` |

---

## 6. Design Direction

Mengacu pada `03-design-system/` dengan arah **Professional Retail Operations — Minimal, Dense, Structured**:
- **Prinsip**: Hierarki dibangun lewat tipografi (`tabular-nums` rata kanan untuk uang/kuantitas), jarak terstruktur (`4px` base), dan hairline border `1px`; tabel diutamakan daripada card untuk data berkolom; warna hanya bersifat fungsional/status; layout desktop-first.
- **Larangan Tegas**: Dilarang menggunakan gradient dekoratif, glassmorphism, glow, shadow tebal, card untuk setiap elemen, badge metrik tanpa fungsi, animasi dekoratif, emoji sebagai ikon (gunakan `lucide-react`), placeholder/statistik palsu, atau elemen yang menyalin referensi visual secara mentah.

---

## 7. Scope Definition

| Area | In Scope | Out of Scope | Reason |
|---|---|---|---|
| **Visual & Tokens** | Pembaruan CSS variables di `app.css` sesuai `color-palette.md`, `typography.md`, `spacing.md`. | Perubahan skema warna per-tenant/custom theme builder. | Menjaga kesederhanaan & konsistensi sistem. |
| **Komponen UI** | Membangun komponen `components/ui/` (`Input`, `Select`, `Combobox`, `Dialog`, `AlertDialog`, `Sheet`, `Table`, `Badge`, `Toast`, `Alert`, `Tabs`, `Skeleton`). | Menambah library UI eksternal di luar Radix UI / Lucide / CVA yang sudah ada. | Menghindari dependency bloat (`FRONTEND_PERFORMANCE_GUARDRAILS.md` §5). |
| **Layout & Navigasi** | App Shell (Sidebar/Topbar berbasis permission yang sudah dikirim backend), perapihan grid halaman aktif. | Menambah menu/fitur yang dihapus Handbook v2.0 (Shift, Opname, Hold Cart, Credit, Retur/Void, Verification, Approval). | Pembatasan ketat Handbook v2.0 & `routes/web.php`. |
| **Responsive** | Penyesuaian breakpoint `sm`/`md`/`lg`/`xl` untuk Desktop (utama), Laptop, dan Tablet usable; `overflow-x-auto` & Drawer `< lg`. | Aplikasi mobile native atau redesign khusus mobile-first untuk POS. | Keputusan `KD-09` (*desktop-first*). |
| **Accessibility** | Semantic HTML, `focus-visible`, kontras WCAG 2.2 AA, `aria-invalid`, `prefers-reduced-motion`, keyboard POS. | Perubahan aturan bisnis/RBAC untuk alasan aksesibilitas. | Kepatuhan WCAG 2.2 AA tanpa mengubah logika bisnis. |
| **Performance** | Evaluasi `import.meta.glob` lazy loading, `only` partial reloads Inertia, debounce pencarian. | Perubahan arsitektur ke Next.js/Go, perubahan perhitungan HPP/DB schema. | Handbook v2.0 mengunci Laravel + React + Inertia + PostgreSQL. |
| **Functional / Backend** | **Tidak ada** perubahan business logic, controller contract, migration, maupun RBAC. | Seluruh perubahan API/DB/RBAC. | Tugas redesign murni lapisan presentasi. |

---

## 8. Design System Integration

| Dokumen Design System | Area Implementasi | Enforcement Rule |
|---|---|---|
| `color-palette.md` | `resources/css/app.css`, seluruh komponen UI & status badge/error | Dilarang menggunakan hex/oklch hardcoded di TSX; seluruh warna wajib merujuk token CSS/Tailwind. |
| `typography.md` | `app.css`, tabel keuangan, form, struk (`sales/Receipt.tsx`) | Angka uang/qty/stok **wajib** `tabular-nums`; kode SKU & nomor dokumen wajib `font-mono`. |
| `spacing.md` | Layout container, tinggi kontrol (`h-8`/`h-9`/`h-10`), radius, grid | Tinggi `Input`, `Select`, dan `Button` dalam satu baris form/toolbar wajib identik. |
| `components.md` | `resources/js/components/ui/*` dan komponen POS | Dilarang membuat komponen duplikat per halaman; seluruh modal konfirmasi destruktif wajib memakai `AlertDialog`. |
| `interaction-rules.md` | State `hover`/`focus-visible`/`disabled`, loading, validasi Inertia, POS | Wajib menjaga `idempotency_key` & `processing` disable; dilarang *optimistic checkout*. |

---

## 9. Page and Module Strategy

Seluruh rute di bawah ini diverifikasi langsung dari `routes/web.php`:

| Route Aktual | Module | User Task | Referensi File Aktual | Perubahan Terencana | Risiko Utama | Related AC |
|---|---|---|---|---|---|---|
| `/` & `/login` | Auth & Entry | Masuk ke sistem dengan email/password | `Welcome.tsx`, `auth/Login.tsx` | Perbaiki kontras `Welcome.tsx` (gagal Lighthouse A11y `87`), terapkan komponen `Input`/`Button` standar di `Login.tsx`. | Regresi rate limiter / redirect auth | `AC-FUNC-01`, `AC-A11Y-04` |
| `/dashboard`, `/dashboard/{indicator}` | Dashboard & KPI | Memantau penjualan, kas, laba (terpisah) & stok menipis; drill-down indikator | `dashboard/Index.tsx`, `dashboard/Drilldown.tsx` | Terapkan `MetricStrip`/KPI grid terstruktur, filter bar rapi, tabel stok menipis padat. Pertahankan pemisahan Penjualan/Kas/Laba & `dashboard.view`. | Penggabungan angka kas vs omzet atau kebocoran HPP | `AC-FUNC-07`, `AC-SEC-02` |
| `/pos`, `/pos/sales`, `/pos/sales/{sale}` | POS (Kasir) | Pilih produk, ubah qty, keranjang, pembayaran tunai/lunas, checkout, cetak struk | `sales/Index.tsx`, `sales/History.tsx`, `sales/Receipt.tsx` | Split-view katalog & keranjang (`OD-02`), `QuantityStepper`, `ReceiptView` tanpa emoji, pertahankan `print:*` & `idempotency_key`. | Gagal checkout atomik, duplikasi transaksi, scroll berlebih di laptop | `AC-POS-01..06`, `AC-FUNC-03` |
| `/products`, `/products/import*`, `/categories`, `/units` | Master Produk | Kelola barang, multi-satuan, harga, impor CSV, kategori, satuan | `products/Index.tsx`, `Import.tsx`, `ImportPreview.tsx`, `categories/Index.tsx`, `units/Index.tsx` | Gunakan `DataTable` + `Dialog` untuk tambah/edit agar halaman tidak memanjang; pertahankan alur impor tanpa menu baru (`routes/web.php` L48). | Kehilangan form validasi inline multi-satuan | `AC-FUNC-04`, `AC-COMP-04` |
| `/inventory`, `/inventory/card` | Persediaan | Lihat saldo stok & kartu stok; inisialisasi saldo awal (`products.update`) | `inventory/Index.tsx`, `inventory/Card.tsx` | `DataTable` padat dengan angka `tabular-nums` rata kanan; pastikan tidak ada tombol adjustment/opname. | Memunculkan aksi opname/adjustment terlarang | `AC-FUNC-05`, `AC-SEC-01` |
| `/purchases` | Pembelian | Catat pembelian satu langkah dari supplier | `purchases/Index.tsx` | Gunakan `Combobox` untuk pemilihan supplier/produk & ringkasan total sejajar. | Kesalahan input baris item pembelian | `AC-FUNC-06` |
| `/expenses`, `/expenses/{expense}` | Biaya Operasional | Catat dan lihat detail pengeluaran | `expenses/Index.tsx`, `expenses/Show.tsx` | `DataTable` + `Sheet`/`Show` detail bersih dengan `MetricStrip`. | Error tanggal masa depan tidak tampil jelas | `AC-FUNC-06` |
| `/suppliers`, `/accounts`, `/expense-categories`, `/payment-methods` | Mitra & Referensi | Kelola data referensi operasional | `partners/*.tsx` | Satukan pola tabel & form `Dialog` menggunakan `DataTable` + `Input` standar. | Inkonsistensi antar-halaman master | `AC-COMP-05` |
| `/reports`, `/reports/{report}` | Laporan | Lihat 7 kategori laporan & unduh ekspor (`reports.export`) | `reports/Index.tsx`, `reports/Show.tsx` | Perjelas filter periode, status ekspor asinkron, dan tabel laporan padat. | Kebocoran akses ke non-Owner | `AC-FUNC-08`, `AC-SEC-01` |
| `/users` | Pengguna & RBAC | Kelola akun dan akses pengguna | `users/Index.tsx` | Terapkan `DataTable` + `Badge` status aktif/nonaktif; pertahankan proteksi bfcache di `app.tsx` L61. | Regresi guard pemilik terakhir / proteksi bfcache | `AC-SEC-01`, `AC-SEC-03` |

---

## 10. Component Strategy

1. **Reuse Existing**: Pertahankan `Button` (`resources/js/components/ui/button.tsx`) dan utilitas `cn` (`resources/js/lib/utils.ts`).
2. **Modify Existing**: Sesuaikan `button.tsx` agar merujuk token warna `--primary` / `--radius` terbaru dari `app.css` bila **OD-01/OD-04** disetujui; perbaiki `Welcome.tsx` untuk kontras aksesibilitas.
3. **New Shared Primitives (`resources/js/components/ui/`)**:
   - `Input`, `Label`, `Textarea`, `Select`, `Combobox`
   - `Dialog`, `AlertDialog`, `Sheet`, `DropdownMenu`, `Popover`
   - `Table` / `DataTable`, `Badge`, `Tabs`, `Alert`, `Toast`, `Skeleton`
   - `AppShell` (`Sidebar` + `Topbar`) — bergantung pada persetujuan **OD-01**.
4. **Page-Specific Components (`resources/js/components/pos/` — hanya untuk POS)**:
   - `PosCatalogList`, `QuantityStepper`, `PaymentAllocationRow`, `ReceiptView`.
5. **Testing & State Coverage**: Setiap komponen shared wajib mendukung seluruh state di `interaction-rules.md` (`default`, `hover`, `focus-visible`, `disabled`, `aria-invalid`) serta lolos `tsc --noEmit` dan `oxlint`.

---

## 11. Implementation Phases

- **Phase 0 — Context and Scope Lock**: Tutup seluruh *Open Decisions* (**OD-01..OD-04**) bersama Project Owner; pastikan tidak ada fitur terlarang masuk backlog.
- **Phase 1 — Design System Readiness**: Finalisasi token CSS di `app.css` sesuai `color-palette.md`, `typography.md`, `spacing.md`.
- **Phase 2 — Architecture and Component Foundation**: Bangun komponen primitif `resources/js/components/ui/` berbasis `radix-ui` + `cva`; verifikasi `tsc --noEmit` dan `oxlint`.
- **Phase 3 — Shared Application UI**: Implementasikan `AppShell` (`Sidebar` + `Topbar` berbasis props permission backend), `Toast` provider, dan `Skeleton` / `EmptyState`.
- **Phase 4 — Core Business Modules**: Migrasi halaman secara bertahap dimulai dari Master (`products`, `categories`, `units`, `partners`, `users`), lalu Operasional (`inventory`, `purchases`, `expenses`), `dashboard`, `reports`, dan terakhir `sales` (POS + `Receipt`).
- **Phase 5 — Responsive and Accessibility**: Uji viewport Desktop (`>= 1280px`), Laptop (`1024px–1279px`), Tablet (`768px–1023px` usable), dan Mobile (`< 640px` monitoring); uji navigasi keyboard penuh & kontras WCAG 2.2 AA.
- **Phase 6 — Performance and Regression**: Evaluasi *lazy page resolution* di `app.tsx`, verifikasi ukuran bundle terhadap `baseline-metrics.md`, dan jalankan seluruh test PHPUnit (`tests/Feature/**`, `tests/Concurrency/**`) serta Playwright (`browser_check.py`).
- **Phase 7 — Final Acceptance**: Isi seluruh bukti di `ACCEPTANCE_CRITERIA.md` dan lakukan sign-off rilis.

---

## 12. Dependency and Sequencing

| ID | Dependency | Required By | Status | Blocking Impact |
|---|---|---|---|---|
| **DEP-01** | Persetujuan Owner atas **OD-01** (App Shell / Sidebar vs layout header aktual) | Phase 3 & Phase 4 | `RESOLVED` (OD-01 APPROVED) | Tidak lagi memblokir. `AppShell` diimplementasikan. |
| **DEP-02** | Persetujuan Owner atas **OD-02** (Split-view POS `100dvh` vs layout vertikal aktual) | Phase 4 (POS) | `RESOLVED` (OD-02 APPROVED) | Tidak lagi memblokir. `sales/Index.tsx` di-redesign split-view. |
| **DEP-03** | Ketersediaan environment build Linux/Docker atau `@rollup/rollup-win32-x64-msvc` untuk menjalankan `vite build` | Phase 1–6 | `RESOLVED` | `npm run build` berhasil pada environment aktual Node `v26.8.2`; modul Windows rollup sudah tidak relevan. |
| **DEP-04** | Penyelesaian `DEV_HANDBOOK.md` `OQ-01` (Baseline kapasitas SKU/terminal aktual) | Phase 6 (Load/Search Perf) | `OPEN` | Menentukan apakah pencarian POS wajib segera diubah menjadi server-side endpoint. |

---

## 13. Risk Register

| ID | Risk | Probability | Impact | Mitigation | Detection | Owner |
|---|---|---|---|---|---|---|
| **RSK-01** | Munculnya fitur terlarang (Shift/Opname/Hold/Credit/Retur) dari referensi/PRD lama | Medium | Critical | Checklist Phase 0 & review PR terhadap `routes/web.php` | Audit `ACCEPTANCE_CRITERIA.md` §8 | Tech Lead |
| **RSK-02** | Regresi `idempotency_key` atau double-submit saat refactor `sales/Index.tsx` | Low | Critical | Pertahankan logic `useForm` & `idempotency_key`; wajib uji Playwright checkout | `SaleConcurrencyTest` & `AC-POS-05` | Frontend Lead |
| **RSK-03** | Kebocoran data HPP atau menu terlarang pada `Sidebar` untuk role Kasir/Gudang | Medium | Critical | Sidebar hanya merender menu dari permission backend; HPP tetap difilter server | `PermissionTest` & `ResponseLeakageTest` | Backend & Frontend |
| **RSK-04** | Bundle JS membengkak (`> 160 KiB` gzip) akibat penambahan komponen UI & eager bundling | High | Medium | Aktifkan code splitting per halaman di `app.tsx` & audit `vite build` tiap PR | Perbandingan terhadap `baseline-metrics.md` | Frontend Lead |
| **RSK-05** | Layout terpotong di laptop tinggi `620px–680px` jika POS dikunci `100dvh` | Medium | High | Terapkan fallback `min-h-dvh` untuk tinggi `< 640px` (`laptop.md` §8) | Uji viewport `1024×640` & `1366×768` | QA / Frontend |
| **RSK-06** | Kerusakan selector `data-testid` / `id` yang dipakai script Playwright (`docs/evidence/`) | High | High | Pertahankan `id` dan `data-testid` yang ada di JSX selama migrasi komponen | Eksekusi `browser_check.py` | QA & Frontend |

---

## 14. Quality Gates

1. **Gate 0 (Context Approved)**: Semua `OPEN` decision pada §16 memiliki keputusan tertulis Owner.
2. **Gate 1 (Foundation Ready)**: `tsc --noEmit` & `oxlint` lulus `0` error; komponen `ui/` memenuhi kontrak token & state.
3. **Gate 2 (Module Functional & RBAC)**: Seluruh test PHPUnit (`tests/Feature/**`) & skenario `ACCEPTANCE_CRITERIA.md` §8–12 lulus tanpa regresi.
4. **Gate 3 (Performance & A11y)**: Bundle tidak melampaui budget `FRONTEND_PERFORMANCE_GUARDRAILS.md` §14; Lighthouse A11y `>= 95` dan `0` Critical/High violation.
5. **Gate 4 (Release Acceptance)**: Seluruh kriteria Critical & High di `ACCEPTANCE_CRITERIA.md` berstatus `PASS` dengan bukti terlampir.

---

## 15. Rollback and Change Control
- **Rollback**: Karena redesign tidak mengubah database/API/route Laravel, setiap regresi UI pada satu modul dapat di-revert di level commit Git frontend/komponen halaman terkait tanpa migrasi mundur database.
- **Change Control**: Setiap usulan perubahan token, penambahan dependency di `package.json`, atau perubahan layout yang menyentuh batasan Handbook v2.0 wajib dicatat sebagai pembaruan dokumen ini dan disetujui sebelum kode digabungkan ke branch utama.

---

## 16. Open Decisions

| ID | Decision Needed | Why It Matters | Options | Recommendation | Status |
|---|---|---|---|---|---|
| **OD-01** | Persetujuan penggunaan **App Shell (Sidebar `240px` + Topbar `52px`)** menggantikan navigasi tombol header per halaman | Mengubah struktur layout global yang saat ini sederhana; Handbook v2.0 mengunci perilaku layout tertentu. | A. Terapkan Sidebar + Topbar<br>B. Pertahankan Topbar horizontal tanpa Sidebar | **Opsi A** untuk konsistensi operasional lintas 15+ halaman terautentikasi. | **`APPROVED` (Owner, Opsi A)** — Sidebar `240px`, Topbar `52px`, satu authenticated shell, tanpa header per halaman. |
| **OD-02** | Persetujuan **Split-View POS `100dvh`** pada `sales/Index.tsx` menggantikan layout vertikal | Mengubah posisi keranjang & pembayaran di layar kasir. | A. Split-view kiri katalog, kanan keranjang<br>B. Pertahankan susunan vertikal | **Opsi A** pada `>= 1024px` (dengan fallback tinggi `< 640px`). | **`APPROVED` (Owner, Opsi A)** — split-view desktop `100dvh`, fallback di bawah `640px`, seluruh fungsi POS tetap tersedia, mobile tidak dipaksa dua kolom. |
| **OD-03** | Penambahan aset font lokal **`Instrument Sans`** vs tetap memakai system font stack | `app.blade.php` belum memuat font; bundling lokal menambah ukuran transfer aset. | A. Bundle WOFF2 lokal<br>B. System UI font stack | **Opsi A** jika tipografi seragam lintas OS diprioritaskan; **Opsi B** untuk transfer minimal. | **`APPROVED` (Owner, Opsi A)** — WOFF2 lokal, lisensi diverifikasi, tanpa request runtime eksternal, `font-display: swap`, lewat typography token, tanpa duplikasi aset. |
| **OD-04** | Konfirmasi skala `20.000 SKU` (`OQ-01`) untuk menentukan apakah pencarian POS perlu endpoint server-side baru | `sales/Index.tsx` saat ini memuat seluruh `catalog` di props; tidak skalabel untuk `20.000 SKU`. | A. Tetap client-filter untuk P0 (bila SKU kecil)<br>B. Tambah endpoint lookup server-side | Tentukan berdasarkan jawaban `OQ-01` sebelum Phase 4 POS. | **`DEFERRED` (Owner)** — `20.000 SKU` tidak dipakai sebagai asumsi kapasitas. Tidak ada perubahan API/backend tanpa bukti kebutuhan. Kemampuan pencarian yang sudah ada diperiksa dan didokumentasikan. |

---

## 17. Implementation Deliverables
- **Phase 0–1**: Keputusan tertulis `OD-01..OD-04`, pembaruan `resources/css/app.css`.
- **Phase 2–3**: Pustaka komponen `resources/js/components/ui/*` dan `AppShell`.
- **Phase 4–5**: Pembaruan halaman `resources/js/pages/**` dengan seluruh `data-testid`/`id` terjaga dan verifikasi multi-viewport.
- **Phase 6–7**: Laporan hasil pengukuran performa pasca-redesign (membandingkan dengan `baseline-metrics.md`) dan `ACCEPTANCE_CRITERIA.md` terisi penuh dengan bukti.

---

## 17.1 Base Branch dan Deferred Scope

| Field | Value |
|---|---|
| **Branch kerja** | `feature/frontend-redesign` |
| **Base commit** | `development` @ `1a7914a` (`Merge branch 'feature/FT-17-dashboard-kpi' into development`) |
| **Status base** | `VERIFIED` — `development` tidak memuat `fbad157` (FT-18), `131b7b8` (FT-19), maupun `9711fe7` (FT-20). |
| **Alasan base** | Keputusan Owner. Redesign tidak mewarisi commit fitur FT-18/FT-19/FT-20. |

### Halaman yang tidak tersedia pada base (`DEFERRED SCOPE`)

Base `development` memiliki **20** halaman; branch FT-20 memiliki **24**. Empat halaman berikut
**tidak ada** pada base dan **tidak** dibawa ke branch redesign:

| # | Halaman | Route | Dependency backend | Status |
|---|---|---|---|---|
| 1 | `products/Import.tsx` | `/products/import` | `ProductImportController` (`index`, `template`, `store`, `show`, `post`) + tabel `product_import*` + `products.create`. **Perlu `phpoffice/phpspreadsheet` (CSV/Spreadsheet).** | `DEFERRED` — FT-19 |
| 2 | `products/ImportPreview.tsx` | `/products/import/{batch}` | Bergantung pada batch impor yang sama (`ProductImportController::show`). | `DEFERRED` — FT-19 |
| 3 | `reports/Index.tsx` | `/reports` | `ReportController::index` + permission `reports.view` + `ReportPermissionSeeder` + `config/reports.php`. **Perlu `barryvdh/laravel-dompdf` + `phpspreadsheet`.** | `DEFERRED` — FT-18 |
| 4 | `reports/Show.tsx` | `/reports/{report}`, `/reports/{report}/export`, `/reports/downloads/{export}` | `ReportController::show/export/download` + tabel `report_exports` + permission `reports.export`. **Perlu `dompdf` + `phpspreadsheet`.** | `DEFERRED` — FT-18 |

**Verifikasi dependency:** permission `reports.view` dan `reports.export` **tidak ada** pada
`development`; `routes/web.php` base juga tidak memuat route `/reports*` maupun `/products/import*`.
Kedua kelompok punya dependency berbeda (Impor = `phpspreadsheet`; Laporan = `dompdf` + `phpspreadsheet`),
sehingga tidak dapat diperlakukan sebagai satu paket.

**Konsekuensi terhadap coverage redesign:**
- `AC-FUNC-04` (Master Produk & Impor) — bagian **impor CSV tidak dapat diverifikasi**; hanya CRUD produk,
  multi-satuan, harga, kategori, dan satuan yang masuk scope.
- `AC-FUNC-08` (Laporan & Ekspor) — **seluruhnya di luar scope** karena tidak ada route, controller,
  maupun permission pada base.
- Seluruh `AC` lain (Dashboard, POS, Persediaan, Pembelian, Pengeluaran, Pengguna, Mitra, Design System,
  Responsive, A11y, Performance) tetap berlaku penuh atas 20 halaman yang tersedia.
- **Tidak ada** halaman palsu, mock data, atau penyalinan backend dari feature branch yang dibuat.

---

## 18. Source References
- `docs/developer-handbook/DEV_HANDBOOK.md` (`KD-01..KD-09`, `T-14`, `OQ-01`, `FT-01..FT-21`)
- `docs/prd/PRD_Stok_Grosir_v1.2.md` (§19.1)
- `routes/web.php`
- `resources/js/app.tsx`, `resources/css/app.css`, `resources/views/app.blade.php`, `package.json`, `vite.config.ts`
- `resources/frontend-redesign/design-system/*`, `responsive/*`, `performance/*`
