# Acceptance Criteria — Frontend Redesign POS(TC) Stok Grosir

## 1. Document Control

| Field | Value |
|---|---|
| **Document Purpose** | Kontrak verifikasi dan kriteria penerimaan hasil frontend redesign POS(TC) — Stok Grosir. |
| **Version** | 1.0 |
| **Status** | **READY FOR REVIEW** |
| **Owner** | QA Lead & Principal Frontend Engineer (TBD) |
| **Last Updated** | 8 Desember 2026 |
| **Related Documents** | `REDESIGN_PLAN.md`, `03-design-system/*`, `05-responsive/*`, `06-performance/*`, `DEV_HANDBOOK.md` |
| **Acceptance Authority** | Project Owner & Tech Lead (sign-off wajib untuk rilis) |

---

## 1.1 Base Branch dan Deferred Scope

| Field | Value |
|---|---|
| **Branch kerja** | `feature/frontend-redesign` |
| **Base commit** | `development` @ `1a7914a` |
| **Keputusan Owner** | `OD-01` APPROVED (App Shell 240px/52px), `OD-02` APPROVED (split-view POS `100dvh`), `OD-03` APPROVED (Instrument Sans WOFF2 lokal), `OD-04` DEFERRED (kapasitas SKU belum ditetapkan) |

Empat halaman berikut tidak tersedia pada base dan **dikecualikan dari verifikasi**:

| Halaman | Kriteria terdampak | Alasan |
|---|---|---|
| `products/Import.tsx`, `products/ImportPreview.tsx` | `AC-FUNC-04` (bagian impor CSV) | `ProductImportController` + route + tabel impor milik FT-19, tidak ada pada base. |
| `reports/Index.tsx`, `reports/Show.tsx` | `AC-FUNC-08` (seluruhnya) | `ReportController`, route, permission `reports.view`/`reports.export`, dan tabel `report_exports` milik FT-18, tidak ada pada base. |

Pengecualian ini **tidak** mengubah kriteria lain. Critical `AC` (`AC-FUNC-01`, `AC-FUNC-02`,
`AC-FUNC-03`, `AC-FUNC-05`, `AC-FUNC-07`, `AC-SEC-01..03`) tetap wajib `PASS` penuh.

---

## 2. Acceptance Principles
1. Setiap kriteria memiliki **Criterion ID** unik, metode verifikasi eksplisit, dan ekspektasi hasil terukur.
2. Tidak ada klaim **`PASS`** tanpa bukti terlampir (*screenshot*, output PHPUnit/Playwright, laporan Lighthouse, atau hasil `vite build`).
3. Kriteria berstatus `NOT TESTED` atau `BLOCKED` **tidak boleh** dianggap selesai.
4. Satu kegagalan berstatus **Critical** memblokir rilis dan tidak dapat ditutupi oleh kelulusan kriteria lain.
5. Redesign **tidak boleh** menguji atau meloloskan fitur yang sudah dihapus oleh `DEV_HANDBOOK.md` v2.0.

---

## 3. Acceptance Status Definitions

| Status | Arti |
|---|---|
| `NOT TESTED` | Kriteria siap diuji setelah implementasi selesai, belum dijalankan. |
| `PASS` | Hasil aktual sesuai *Expected Result* dengan bukti valid terlampir. |
| `FAIL` | Hasil aktual menyimpang dari *Expected Result* atau menimbulkan regresi. |
| `BLOCKED` | Tidak dapat diuji karena *Open Decision* (`OD-01..OD-04`) atau dependency belum terpenuhi. |
| `NOT APPLICABLE` | Tidak relevan untuk modul/perangkat tertentu sesuai kontrak. |

---

## 4. Design System Compliance

| Criterion ID | Requirement | Verification Method | Expected Result | Actual Result | Evidence | Status | Severity |
|---|---|---|---|---|---|---|---|
| **AC-DS-01** | Seluruh warna komponen merujuk token CSS/Tailwind di `color-palette.md`; tidak ada hex/oklch hardcoded baru di `resources/js/**/*.tsx`. | Pencarian regex (`#[0-9a-fA-F]{3,8}`, `oklch(`) pada `resources/js/`. | `0` warna hardcoded baru di TSX. | — | — | `NOT TESTED` | Medium |
| **AC-DS-02** | Angka uang, kuantitas, stok, dan persentase memakai `tabular-nums` dan format Indonesia (`.` ribuan, `,` desimal) sesuai `typography.md`. | Inspeksi kode & screenshot halaman Dashboard, POS, Produk, Kartu Stok, Laporan. | Seluruh kolom angka lurus vertikal dan rata kanan. | — | — | `NOT TESTED` | High |
| **AC-DS-03** | Tinggi kontrol (`Button`, `Input`, `Select`) dalam satu baris form/toolbar seragam (`h-9` / `36px` default atau `h-8` `sm`) sesuai `spacing.md`. | Inspeksi DOM / DevTools computed height. | Selisih tinggi antar-kontrol dalam satu baris `= 0 px`. | — | — | `NOT TESTED` | Medium |
| **AC-DS-04** | Tidak ada elemen terlarang: gradient dekoratif, glassmorphism, glow, emoji sebagai ikon, atau animasi dekoratif. | Review kode & inspeksi visual seluruh halaman. | `0` pelanggaran ditemukan. | — | — | `NOT TESTED` | Medium |

---

## 5. Visual Quality & State Coverage

| Criterion ID | Requirement | Verification Method | Expected Result | Actual Result | Evidence | Status | Severity |
|---|---|---|---|---|---|---|---|
| **AC-VIS-01** | Status warna (`success`, `warning`, `destructive`, `info`) konsisten di seluruh tabel dan badge tanpa label fitur terlarang (`CR-02`). | Inspeksi visual lintas modul (Produk, Persediaan, Pengeluaran, Dashboard). | Status stok aman/menipis/habis dan status aktif/nonaktif memakai pasangan warna seragam. | — | — | `NOT TESTED` | Medium |
| **AC-VIS-02** | Setiap list/tabel/fetch state menyediakan tampilan `Loading` (`Skeleton`/spinner), `Empty` (`border-dashed` + teks + CTA bila perlu), `Error` (`Alert` / inline), dan `Success` (`Toast`). | Uji manual/Playwright memicu kondisi kosong, gagal validasi, dan sukses simpan. | Semua 4 state tampil jelas tanpa layar kosong atau layout shift. | — | — | `NOT TESTED` | High |

---

## 6. Layout and Responsive Acceptance

Mengacu langsung pada `05-responsive/` (tanpa menciptakan breakpoint baru):

| Criterion ID | Requirement | Verification Method | Expected Result | Actual Result | Evidence | Status | Severity |
|---|---|---|---|---|---|---|---|
| **AC-RESP-01** | **Desktop (`>= 1280px`, target `1280×800` & `1920×1080`)**: Seluruh halaman inti tampil penuh tanpa horizontal scroll pada `<body>`; split-view POS aktif (jika `OD-02` disetujui). | Screenshot & cek `document.documentElement.scrollWidth <= window.innerWidth`. | `0` horizontal overflow pada `<body>`; seluruh tombol aksi terlihat jelas. | — | — | `READY` (`OD-01`/`OD-02` APPROVED) | High |
| **AC-RESP-02** | **Laptop (`1024px–1279px`, target `1024×768` & `1366×768`)**: `Dialog` memiliki `max-h-[85dvh] overflow-y-auto`; halaman POS fallback ke scroll normal jika tinggi `< 640px`. | Uji DevTools viewport `1024×640` & `1366×768`. | Tombol *Simpan*/*Batal* di modal dan tombol *Bayar* di POS tetap terjangkau. | — | — | `NOT TESTED` | High |
| **AC-RESP-03** | **Tablet (`768px–1023px` Portrait, best-effort usable sesuai `KD-09`)**: Navigasi masuk `Sheet`/Drawer; grid form maksimal 2 kolom (`sm:grid-cols-2`); tabel terbungkus `overflow-x-auto`. | Uji DevTools viewport `768×1024`. | Tidak ada field form terpotong atau menumpuk tak terbaca. | — | — | `NOT TESTED` | Medium |
| **AC-RESP-04** | **Mobile (`< 640px`, target `360×800`, pemantauan ringan)**: `Login`, `Dashboard` KPI, dan `Receipt` terbaca tanpa overflow `<body>`; header tidak menumpuk > 2 baris. | Uji DevTools viewport `360×800`. | Konten utama terbaca utuh dengan scroll vertikal normal. | — | — | `NOT TESTED` | Low |

---

## 7. Component Acceptance

| Criterion ID | Requirement | Verification Method | Expected Result | Actual Result | Evidence | Status | Severity |
|---|---|---|---|---|---|---|---|
| **AC-COMP-01** | Seluruh komponen UI di `components/ui/` mendukung state `default`, `hover`, `focus-visible`, `disabled`, dan `aria-invalid` sesuai `interaction-rules.md`. | Uji interaksi keyboard & mouse pada setiap komponen primitif. | Semua state konsisten dan tidak menggeser layout. | — | — | `NOT TESTED` | High |
| **AC-COMP-02** | `AlertDialog` dipakai untuk seluruh konfirmasi destruktif (hapus produk/kategori/satuan/mitra) dengan fokus awal pada tombol *Batal*. | Uji keyboard `Tab` & `Escape` saat membuka konfirmasi hapus. | Fokus awal di tombol aman; `Escape` menutup tanpa menghapus data. | — | — | `NOT TESTED` | High |
| **AC-COMP-03** | `DataTable` membungkus tabel dengan `overflow-x-auto` dan mempertahankan selector `id` / `data-testid` yang dipakai suite Playwright. | Eksekusi `docs/evidence/ft*/browser_check.py` dan cek DOM. | Seluruh selector eksisting tetap ditemukan dan berfungsi. | — | — | `NOT TESTED` | High |

---

## 8. Functional Regression & POS Workflow

Seluruh skenario berikut wajib diuji sesuai alur aktif `DEV_HANDBOOK.md` v2.0 dan `routes/web.php`:

| Criterion ID | Requirement | Verification Method | Expected Result | Actual Result | Evidence | Status | Severity |
|---|---|---|---|---|---|---|---|
| **AC-FUNC-01** | **Auth & Session**: Login valid/invalid, logout, dan proteksi bfcache (`pageshow` + `/users` history reload di `app.tsx`) tetap berfungsi. | PHPUnit `AuthenticationTest` & uji browser Back setelah logout. | Halaman privat tidak pulih dari bfcache setelah logout. | — | — | `NOT TESTED` | Critical |
| **AC-FUNC-02** | **Larangan Fitur Dihapus**: Tidak ada menu, tombol, modal, atau field UI untuk Shift kasir, Opname/Adjustment, Hold cart, Customer/Piutang, Payment verification, Retur/Void/Refund, maupun Approval/Audit. | Audit seluruh `resources/js/` & inspeksi setiap halaman per role. | `0` elemen UI untuk fitur yang dihapus ditemukan. | — | — | `NOT TESTED` | Critical |
| **AC-FUNC-03** | **POS Checkout & Idempotency (`sales/Index.tsx`, `Receipt.tsx`)**: Pilih produk → ubah qty → keranjang → pembayaran → checkout atomik → struk. Double-click submit diblokir (`processing`) dan `idempotency_key` dipertahankan saat retry. | Uji Playwright checkout, uji klik ganda, dan `SaleConcurrencyTest`. | Transaksi tersimpan tepat 1 kali; struk menampilkan nominal akurat & `print:*` bersih. | — | — | `NOT TESTED` | Critical |
| **AC-FUNC-04** | **Master Produk & Impor**: CRUD produk, multi-satuan, harga, kategori, dan satuan bekerja penuh. Alur impor CSV (`Import` → `ImportPreview` → `Post`) **`DEFERRED`** — halaman dan controller tidak tersedia pada base `development@1a7914a` (FT-19). | Uji Playwright & PHPUnit fitur produk/impor. | Data tersimpan dan validasi error tampil inline per baris/field. | — | — | `NOT TESTED` | High |
| **AC-FUNC-05** | **Persediaan & Pembelian**: Tampilan saldo stok, kartu stok (`/inventory/card`), inisialisasi saldo awal (`products.update`), dan pencatatan pembelian (`/purchases`) berjalan tanpa regresi. | Uji Playwright `ft05` & `ft07` + `InventoryConcurrencyTest`. | Saldo & HPP moving average tetap konsisten dengan backend. | — | — | `NOT TESTED` | Critical |
| **AC-FUNC-06** | **Pengeluaran & Mitra**: CRUD Supplier, Akun, Kategori Pengeluaran, Metode Bayar, serta pencatatan & detail Pengeluaran (`/expenses`) bekerja penuh. | Uji Playwright `ft15`. | Validasi tanggal masa depan tetap ditolak dan tampil jelas. | — | — | `NOT TESTED` | High |
| **AC-FUNC-07** | **Dashboard KPI**: Angka **Penjualan**, **Kas**, dan **Laba** tetap tampil terpisah; drill-down `/dashboard/{indicator}` mempertahankan filter `from`, `to`, `location`. | Uji navigasi Dashboard → Drilldown dan verifikasi angka. | Penjualan, Kas, dan Laba tidak tercampur; filter terbawa ke drill-down. | — | — | `NOT TESTED` | Critical |
| **AC-FUNC-08** | **Laporan & Ekspor**: 7 kategori laporan dapat diakses oleh Owner (`reports.view`) dan diekspor (`reports.export`) tanpa error. **`DEFERRED`** — tidak ada route, controller, maupun permission `reports.*` pada base `development@1a7914a` (FT-18). | Uji akun Owner mengakses `/reports` dan memicu ekspor. | Laporan tampil rapi dan file ekspor terunduh valid. | — | — | `NOT TESTED` | High |

---

## 9. Accessibility Acceptance (WCAG 2.2 AA)

| Criterion ID | Requirement | Verification Method | Expected Result | Actual Result | Evidence | Status | Severity |
|---|---|---|---|---|---|---|---|
| **AC-A11Y-01** | Seluruh halaman memiliki tepat 1 `<h1>`, struktur heading berurutan, dan landmark `<main>`/`<nav>` semantik. | Lighthouse A11y audit & inspeksi DOM. | `0` error struktur landmark/heading. | — | — | `NOT TESTED` | High |
| **AC-A11Y-02** | Seluruh alur utama (Login, Tambah Produk, Checkout POS) dapat diselesaikan 100% menggunakan keyboard (`Tab`, `Enter`, `Escape`, `Arrow`). | Uji manual *keyboard-only* tanpa mouse. | Fokus terlihat (`focus-visible`) di setiap kontrol; tidak ada *keyboard trap*. | — | — | `NOT TESTED` | High |
| **AC-A11Y-03** | Kontras teks normal `>= 4.5:1` dan border input/komponen `>= 3.0:1` (termasuk perbaikan `Welcome.tsx` yang sebelumnya `2.53:1`). | Lighthouse Accessibility Audit pada seluruh rute. | Skor Accessibility `>= 95` dan `0` kegagalan `color-contrast`. | — | — | `NOT TESTED` | High |
| **AC-A11Y-04** | Seluruh input memiliki `<label>` tertaut (`htmlFor`/`id`) dan pesan error tertaut `aria-describedby` + `aria-invalid="true"`. | Inspeksi DOM form & axe/Lighthouse audit. | `0` form control tanpa label aksesibel. | — | — | `NOT TESTED` | High |
| **AC-A11Y-05** | Animasi/transisi mematuhi `@media (prefers-reduced-motion: reduce)`. | Uji dengan emulasi *Reduce Motion* di Chrome DevTools. | Tidak ada transisi geser/animasi berlebih saat *reduce motion* aktif. | — | — | `NOT TESTED` | Medium |

---

## 10. Performance Acceptance

Mengacu pada `06-performance/FRONTEND_PERFORMANCE_GUARDRAILS.md` §14 dan dibandingkan terhadap `baseline-metrics.md`:

| Criterion ID | Requirement | Verification Method | Expected Result | Actual Result | Evidence | Status | Severity |
|---|---|---|---|---|---|---|---|
| **AC-PERF-01** | Ukuran JS entry (gzip-9) tidak melebihi budget `<= 160 KiB` (saat eager) atau `<= 110 KiB` (setelah code splitting). | `vite build` + `gzip -9` pada environment build valid. | Memenuhi budget tanpa regresi `> 10%` vs baseline (`146.730 B`). | — | — | `READY` (`DEP-03` RESOLVED — `vite build` berhasil) | High |
| **AC-PERF-02** | CSS bundle (gzip-9) `<= 20 KiB`. | `vite build` + `gzip -9`. | `<= 20 KiB` (baseline aktual `9.340 B`). | — | — | `READY` (`DEP-03` RESOLVED) | Medium |
| **AC-PERF-03** | LCP `<= 2,5 detik` dan CLS `<= 0,05` pada `/`, `/login`, `/dashboard`, `/pos` di mode production. | Chrome DevTools Performance Trace (cold load, CPU 1x, no throttling). | LCP `<= 2.500 ms` dan CLS `<= 0,05` pada semua rute uji. | — | — | `NOT TESTED` | High |
| **AC-PERF-04** | Tidak ada penambahan dependency baru di `package.json` tanpa persetujuan tertulis. | Diff `package.json` & `package-lock.json`. | `0` dependency tidak sah ditambahkan. | — | — | `NOT TESTED` | High |

---

## 11. Browser and Environment Acceptance

| Parameter | Target Pengujian Wajib | Catatan |
|---|---|---|
| **Browser** | Google Chrome / Chromium versi stabil terbaru (terverifikasi baseline `Chrome 158.0.0.0`) | Cross-browser Firefox/Safari hanya diklaim bila benar-benar diuji (`NOT TESTED`). |
| **Environment** | Docker (`pos-tc-web` + `pos-tc-app` + PostgreSQL 16 + Redis) dengan aset `vite build` | Pengukuran performa wajib mencantumkan status `APP_ENV` & `APP_DEBUG`. |
| **Viewport Uji** | `1920×1080` / `1280×800` (Desktop), `1366×768` / `1024×768` (Laptop), `768×1024` (Tablet Portrait), `360×800` (Mobile) | Mengacu kategori di `05-responsive/`. |

---

## 12. Security and Data Presentation

| Criterion ID | Requirement | Verification Method | Expected Result | Actual Result | Evidence | Status | Severity |
|---|---|---|---|---|---|---|---|
| **AC-SEC-01** | Menu navigasi (`Sidebar`/Header) & akses route mematuhi RBAC; role non-berizin tidak melihat menu maupun dapat mengakses route terlarang. | PHPUnit `PermissionTest` + uji login per role (Owner, Kasir, Gudang, Finance). | `403` pada route terlarang; `0` menu terlarang tampil. | — | — | `NOT TESTED` | Critical |
| **AC-SEC-02** | Nilai HPP (`sales_hpp`, `purchase_price`, `cost`) tidak bocor ke payload maupun UI untuk role tanpa permission (`Kasir`). | PHPUnit `ResponseLeakageTest` + inspeksi Inertia props di Network tab. | `0` field HPP/harga beli terkirim ke role tanpa izin. | — | — | `NOT TESTED` | Critical |
| **AC-SEC-03** | Respons halaman terautentikasi tidak tersimpan di cache publik (`AuthenticatedResponseCachingTest` lulus). | PHPUnit `AuthenticatedResponseCachingTest`. | Test lulus 100%. | — | — | `NOT TESTED` | Critical |

---

## 13. Severity Classification

| Severity | Definisi | Dampak terhadap Rilis |
|---|---|---|
| **CRITICAL** | Alur bisnis rusak, bypass RBAC/permission, kebocoran HPP/data sensitif, transaksi ganda atau saldo tidak akurat. | **Blocker mutlak**. Rilis ditolak. |
| **HIGH** | Halaman utama tidak dapat digunakan, interaksi utama gagal, layout rusak signifikan di Desktop/Laptop, blocker A11y pada alur utama, regresi performa berat. | **Blocker**, kecuali ada pengecualian tertulis dari Project Owner. |
| **MEDIUM** | Inkonsistensi komponen minor, masalah visual/responsif pada Tablet/Mobile yang masih memiliki workaround. | Dapat diterima sementara dengan tiket perbaikan terjadwal. |
| **LOW** | Ketidaksempurnaan kosmetik tanpa dampak pada fungsi maupun usability. | Dicatat sebagai backlog minor. |

---

## 14. Release Acceptance Gate
Redesign hanya dapat dinyatakan **`ACCEPTED`** apabila seluruh syarat berikut terpenuhi:
- [ ] Seluruh kriteria **Critical** berstatus `PASS`.
- [ ] Seluruh kriteria **High** berstatus `PASS` (atau memiliki pengecualian tertulis Owner).
- [ ] Seluruh suite PHPUnit (`tests/Feature/**`, `tests/Concurrency/**`) dan Playwright (`docs/evidence/ft*/browser_check.py`) lulus tanpa regresi.
- [ ] `npm run typecheck` (`tsc --noEmit`) dan `npm run lint` (`oxlint`) lulus `0` error.
- [ ] Design System compliance, Responsive (`Desktop` & `Laptop` utama, `Tablet` usable), Performance Guardrails, dan Accessibility WCAG 2.2 AA terverifikasi dengan bukti terlampir.
- [ ] Seluruh *unresolved issues* dan `OPEN` decisions tercatat dan ditandatangani oleh Project Owner & Tech Lead.

---

## 15. Final Acceptance Report Template

```markdown
# Final Acceptance Report — Frontend Redesign POS(TC)

- **Tanggal Uji**: [YYYY-MM-DD]
- **Commit / Tag**: [hash]
- **Environment**: [Docker / Staging / APP_ENV / Browser Version]
- **Penguji**: [Nama QA / Engineer]

## Ringkasan Hasil
- Total Kriteria: [N] | PASS: [N] | FAIL: [N] | BLOCKED: [N] | N/A: [N]
- PHPUnit (`Feature` & `Concurrency`): [PASS / FAIL + link log]
- Playwright Evidence (`browser_check.py`): [PASS / FAIL + link log]
- Typecheck & Lint (`tsc --noEmit`, `oxlint`): [PASS / FAIL]
- Build Size (`app-*.js` gzip / `app-*.css` gzip): [nilai vs baseline]

## Daftar Kegagalan / Unresolved Issues
| Criterion ID | Severity | Ringkasan Masalah | Rencana Tindak Lanjut | Status |
|---|---|---|---|---|

## Keputusan Rilis
- Status Akhir: **[ACCEPTED / REJECTED / CONDITIONAL]**
- Sign-off Project Owner: _______________________ Tanggal: __________
- Sign-off Tech Lead:     _______________________ Tanggal: __________
```
