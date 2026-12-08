# Responsive Specification: Desktop — POS(TC) Stok Grosir

## 1. Document Purpose
Dokumen ini mendefinisikan spesifikasi, kondisi aktual, batasan, dan usulan desain responsif untuk kategori perangkat **Desktop** pada aplikasi **POS(TC) — Sistem Stok dan Kasir Grosir**. Seluruh klaim membedakan secara tegas antara fakta terverifikasi (`VERIFIED`), rekomendasi desain (`PROPOSED`), komponen yang belum tersedia (`NOT IMPLEMENTED`), dan perilaku yang belum diuji (`NOT VERIFIED`).

## 2. Product Context
- **Aplikasi**: POS(TC) — Sistem Stok dan Kasir Grosir (Laravel, React + TypeScript, Inertia.js, Tailwind CSS v4, PostgreSQL, Redis).
- **Acuan Otoritatif**: `docs/developer-handbook/DEV_HANDBOOK.md` (v2.0) menetapkan keputusan Owner **KD-09**: *"Aplikasi desktop-first; tablet bukan perangkat operasional utama"* (`VERIFIED`).
- **Prioritas Perangkat**: **Prioritas Utama**. Seluruh alur operasional inti (Kasir POS, Master Produk & Satuan, Pembelian, Kartu Stok & Valuasi, Pengeluaran, Laporan, dan Dashboard KPI) ditargetkan berjalan optimal pada layar desktop.

## 3. Device and Viewport Definition

| Parameter | Nilai / Kondisi | Status | Sumber / Alasan Teknis |
|---|---|---|---|
| **Status Dukungan** | Perangkat utama (*desktop-first*) | `VERIFIED` | `DEV_HANDBOOK.md` §6 `KD-09`, FT-21 §4.5 (`L1676`). |
| **Breakpoint Proyek (Tailwind v4)** | `lg` = `1024px`, `xl` = `1280px`, `2xl` = `1536px` (default Tailwind v4, tanpa override kustom) | `VERIFIED` | `resources/css/app.css` tidak mendefinisikan `--breakpoint-*` kustom. |
| **Penggunaan Breakpoint di Kode** | `lg:` dipakai 8 kali; `xl:` dan `2xl:` dipakai 0 kali | `VERIFIED` | Audit seluruh `resources/js/pages/**/*.tsx`. |
| **Rentang Viewport Desktop** | `>= 1280px` (hingga `1920px+`) | `PROPOSED` | `BELUM DITETAPKAN` secara resmi di PRD/Handbook; diusulkan mengacu breakpoint `xl` (`1280px`) untuk membedakan monitor desktop standar dari layar laptop sempit (`1024px–1279px`). |
| **Minimum Usable Width** | `1024px` (`lg`) untuk layout grid multi-kolom; `1152px` (`max-w-6xl`) untuk lebar penuh container aktual | `VERIFIED` | `dashboard/Index.tsx` (`max-w-6xl`, `lg:grid-cols-3`), `sales/Index.tsx` (`max-w-6xl`, `lg:grid-cols-3`). |
| **Viewport Height Target** | `>= 768px` (aktual `min-h-screen` tanpa kunci tinggi) | `PROPOSED` | `BELUM DITETAPKAN` di Handbook; `min-h-screen` terverifikasi di seluruh halaman `resources/js/pages/`. |

## 4. Responsive Layout Specification

| Elemen Layout | Kondisi Aktual (`VERIFIED`) | Usulan Target (`PROPOSED`) |
|---|---|---|
| **Struktur Utama** | Single-column terpusat `<main className="mx-auto flex min-h-screen w-full max-w-6xl flex-col gap-6 px-6 py-10">` (atau `max-w-5xl` di `products/Index.tsx`, `max-w-3xl` di `sales/Receipt.tsx` & `expenses/Show.tsx`). | **App Shell 2-kolom** untuk Backoffice: Sidebar kiri tetap (`240px`) + area konten fleksibel (`max-w-7xl` / `1280px` untuk tabel lebar, `max-w-5xl` untuk form). |
| **Layar Kasir POS (`sales/Index.tsx`)** | Vertikal bertumpuk: Header → Katalog (`lg:grid-cols-3`) → Keranjang (`#pos-cart`) → Pembayaran → Riwayat Terakhir. | **Split Layout 3-Zona (`100dvh`)**: Rail navigasi (`56px`) + Katalog fleksibel (`1fr`) + Panel Keranjang & Pembayaran tetap di kanan (`420px`). |
| **Padding Container** | `px-6 py-10` (`24px` horizontal, `40px` vertikal). | `px-6 py-6` (`24px`) agar ruang vertikal lebih efisien. |

## 5. Navigation Behavior

| Aspek | Kondisi Aktual | Status |
|---|---|---|
| **Sidebar Permanen** | Tidak ada komponen `Sidebar` di `resources/js/components/ui/`. | `NOT IMPLEMENTED` |
| **Navigasi Saat Ini** | Tombol `Button` inline (`variant="ghost"` / `"outline"`) di `<header>` masing-masing halaman menggunakan `router.get(...)` (mis. `sales/Index.tsx` L275–292, `products/Index.tsx` L79–102). | `VERIFIED` |
| **Perilaku Usulan Desktop** | Sidebar kiri expanded (`240px`) selalu terlihat pada `>= 1024px` (`lg+`), dengan opsi ciutkan ke icon rail `64px` dan Topbar `52px` untuk pemilih lokasi aktif. | `PROPOSED` |

## 6. Component Behavior

| Komponen | Kondisi Aktual (`VERIFIED`) | Perilaku Desktop Target (`PROPOSED`) |
|---|---|---|
| **Data Table** | Seluruh tabel dibungkus `<div className="overflow-x-auto rounded-md border">` dengan `w-full text-left text-sm`. | Tampil penuh tanpa scroll horizontal untuk kolom standar (<= 8 kolom); kolom angka rata kanan `tabular-nums`, tinggi baris padat `40px–44px`. |
| **Search & Filter** | Grid `sm:grid-cols-4` (`dashboard/Index.tsx` L148) atau `flex flex-wrap gap-2` (`products/Index.tsx` L105). | Toolbar 1 baris: Search kiri + Filter inline + CTA kanan. |
| **Form & Input** | Dirender inline di halaman (`products/Index.tsx` L118); grid `sm:grid-cols-2` hingga `sm:grid-cols-5`. | Tetap terstruktur 2–4 kolom; form tambah/edit ringkas dipindah ke `Dialog` (`max-w-lg`) agar tabel tetap terlihat. |
| **Button & Action Group** | `Button` (`h-9` default, `h-8` `sm`, `h-6` `xs`, `h-10` `lg`) dalam `flex gap-2`. | Tetap sejajar horizontal; maksimal 1 tombol `default` (primary) per area aksi. |
| **Dialog & Dropdown** | Belum ada komponen `Dialog`, `AlertDialog`, `DropdownMenu`, `Select` kustom di `components/ui/`. | `Dialog` terpusat (`max-w-md` / `max-w-lg`); `AlertDialog` untuk aksi *void*/hapus; `DropdownMenu` untuk aksi baris tabel. |
| **Dashboard Cards & Charts** | Grid KPI `grid gap-3 sm:grid-cols-2 lg:grid-cols-3` (`dashboard/Index.tsx` L216, L272); belum ada library chart terpasang di `package.json`. | `MetricStrip` 4 kolom (`lg:grid-cols-4`) bersekat garis vertikal; tabel stok menipis 100% lebar di bawahnya. |
| **Toast, Loading, Empty, Error** | Empty state memakai paragraf `border-dashed` (`sales/Index.tsx` L308, L346); error inline memakai `text-sm text-destructive`. `Toast` dan `Skeleton` belum ada. | `Toast` pojok kanan bawah (`bottom-4 right-4`), `Skeleton` baris tabel saat transisi, inline `Alert` untuk error transaksi. |

## 7. POS Workflow Considerations (`sales/Index.tsx` & `sales/Receipt.tsx`)
1. **Katalog Produk (`VERIFIED` vs `PROPOSED`)**: Saat ini `sales/Index.tsx` L315 menampilkan tombol kartu `lg:grid-cols-3` di atas keranjang. Pada layar desktop berjumlah ratusan SKU, susunan vertikal ini memaksa kasir menggulir bolak-balik antara katalog dan keranjang. Diusulkan (`PROPOSED`) panel katalog independen di kiri dan keranjang sticky di kanan (`420px`).
2. **Keranjang & Pembayaran Multi-Metode (`VERIFIED`)**: `sales/Index.tsx` mendukung multi-baris pembayaran (`paymentRows`) dengan alokasi tunai (`cash_received`) dan non-tunai manual (`PRD_Stok_Grosir_v1.2.md`). Pada desktop, grid `sm:grid-cols-4` cukup lebar untuk menampilkan Metode, Akun, Nominal, dan Uang Diterima dalam satu baris.
3. **Keyboard & Scanner USB (`NOT VERIFIED`)**: Input `#pos-search` menerima ketikan teks, namun pintasan keyboard (`F2`, `/`, `Enter` auto-add hasil tunggal untuk barcode scanner USB) belum diimplementasikan maupun diuji (`NOT IMPLEMENTED` / `NOT VERIFIED`).
4. **Cetak Struk (`VERIFIED`)**: `sales/Receipt.tsx` L59–80 sudah menerapkan `print:max-w-none print:p-0` dan `print:hidden` pada tombol navigasi.

## 8. Scrolling and Overflow Rules
- **Halaman Backoffice (`VERIFIED`)**: Mengikuti scroll vertikal dokumen (`min-h-screen`); setiap tabel memiliki `overflow-x-auto` sebagai pengaman jika kolom melebihi lebar container (`max-w-5xl` / `max-w-6xl`).
- **Halaman POS (`PROPOSED`)**: Mengunci viewport ke `h-dvh overflow-hidden` dengan scroll independen pada daftar katalog dan daftar item keranjang agar tombol *Bayar* selalu terlihat tanpa scrolling halaman.

## 9. Accessibility Considerations
- `button.tsx` (`VERIFIED`) sudah memiliki `focus-visible:ring-[3px] focus-visible:ring-ring/50` dan `disabled:opacity-50`.
- Pada desktop yang mengandalkan keyboard kasir, urutan `Tab` logis dari pencarian → kuantitas keranjang → alokasi pembayaran → tombol submit wajib terjaga (`PROPOSED` / `NOT VERIFIED`).

## 10. Known Limitations
1. **Navigasi Terfragmentasi (`VERIFIED`)**: Belum ada sidebar/topbar global; pengguna harus berpindah antar-halaman lewat tombol di header tiap halaman.
2. **Ketiadaan Komponen Overlay (`NOT IMPLEMENTED`)**: Belum ada `Dialog`, `Sheet`, `Combobox`, atau `Toast`; form edit/create menambah panjang vertikal halaman.
3. **Konflik Viewport POS (`VERIFIED`)**: Layout vertikal `sales/Index.tsx` saat ini menyebabkan kasir tidak dapat melihat ringkasan pembayaran sambil memilih barang jika daftar katalog panjang.

## 11. Verified Findings
- Breakpoint Tailwind v4 default; kode aktual hanya menggunakan `sm:` (41×) dan `lg:` (8×).
- Container aktual terbesar adalah `max-w-6xl` (`1152px`).
- Seluruh tabel memakai pembungkus `overflow-x-auto`.
- `DEV_HANDBOOK.md` `KD-09` mengonfirmasi arah `desktop-first`.

## 12. Proposed Improvements
1. Terapkan App Shell (`Sidebar 240px` + `Topbar 52px`) untuk seluruh halaman backoffice pada `>= 1024px`.
2. Ubah `sales/Index.tsx` menjadi split-view `100dvh` (`Katalog 1fr` + `Keranjang 420px`) pada `>= 1280px`.
3. Tambahkan pintasan keyboard kasir (`F2` fokus cari/scan, `Enter` tambah SKU tunggal, `F8` fokus bayar) dan uji dengan scanner USB fisik.

## 13. Open Questions
- **OQ-RESP-01**: Berapa resolusi monitor fisik kasir dan admin gudang yang digunakan di lokasi operasional? (Terkait `DEV_HANDBOOK.md` `OQ-14` yang masih terbuka).
- **OQ-RESP-02**: Apakah layar kasir memerlukan *virtual numpad* di desktop, atau 100% mengandalkan keyboard fisik + scanner USB?

## 14. Acceptance Criteria / Verification Status

| Kriteria | Status | Catatan |
|---|---|---|
| Dokumen Handbook menetapkan desktop-first | `VERIFIED` | `DEV_HANDBOOK.md` `KD-09` |
| Container & tabel berjalan di `>= 1024px` tanpa rusak | `VERIFIED` | Terlihat pada implementasi `max-w-6xl` & `overflow-x-auto` |
| Split-view POS `100dvh` tanpa scroll dokumen | `NOT IMPLEMENTED` | Masih berstatus `PROPOSED` |
| Uji input barcode scanner USB & keyboard-only checkout | `NOT VERIFIED` | Belum ada uji E2E khusus scanner/keyboard |

## 15. Source References
- `docs/developer-handbook/DEV_HANDBOOK.md` (Baris 1649, 1676, 1685, 2147 `T-14`, 2175 `KD-09`, 2192 `OQ-14`)
- `resources/css/app.css`
- `resources/js/components/ui/button.tsx`
- `resources/js/pages/dashboard/Index.tsx`
- `resources/js/pages/sales/Index.tsx`
- `resources/js/pages/sales/Receipt.tsx`
- `resources/js/pages/products/Index.tsx`
