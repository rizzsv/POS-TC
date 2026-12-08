# Responsive Specification: Laptop — POS(TC) Stok Grosir

## 1. Document Purpose
Dokumen ini mendefinisikan perilaku layout, batasan ruang horizontal dan vertikal, serta aturan penyesuaian komponen pada perangkat **Laptop** untuk **POS(TC) — Stok Grosir**. Laptop bukan sekadar versi desktop yang diperkecil; keterbatasan tinggi viewport (sering `768px`–`800px` dengan area efektif browser ~`620px–680px`) berdampak langsung pada tabel, dialog, dan panel kasir POS.

## 2. Product Context
- **Pengguna Laptop Utama**: Owner, Admin Backoffice, Finance, dan Kasir yang menggunakan laptop kasir di meja toko (`DEV_HANDBOOK.md` §2 & §6 `KD-09`: *desktop-first*).
- **Konteks Operasional**: Pengelolaan master produk, input pembelian supplier, rekonsiliasi pengeluaran, pemantauan kartu stok, dan pengoperasian kasir saat tidak memakai monitor eksternal.

## 3. Device and Viewport Definition

| Parameter | Nilai / Kondisi | Status | Sumber / Alasan Teknis |
|---|---|---|---|
| **Status Dukungan** | Bagian dari cakupan *desktop-first* pada rentang `lg` | `VERIFIED` | Kode aktual menggunakan `lg:` (`1024px`, 8 kemunculan) untuk layout multi-kolom. |
| **Rentang Viewport Laptop** | `1024px – 1279px` (di bawah `xl: 1280px`; mencakup `1024×768` dan `1280×720`/`1366×768` bila sidebar/zoom aktif) | `PROPOSED` | `BELUM DITETAPKAN` secara resmi di Handbook; diusulkan di antara breakpoint Tailwind v4 `lg` (`1024px`) dan `xl` (`1280px`). |
| **Keterbatasan Tinggi Viewport** | Tinggi layar laptop umum `768px` (area konten efektif ~`620px–660px` setelah OS taskbar & browser bar) | `PROPOSED` | `BELUM DIVERIFIKASI` pada perangkat fisik proyek; menjadi risiko nyata pada layout `100dvh` dan form panjang. |
| **Perbedaan dari Desktop** | Ruang horizontal lebih sempit `128px–256px` dan ruang vertikal jauh lebih pendek dibanding monitor desktop `1080p`. | `PROPOSED` | Konsekuensi teknis terhadap lebar sidebar, jumlah kolom tabel, dan tinggi modal/keranjang. |

## 4. Responsive Layout Specification

| Elemen Layout | Kondisi Aktual (`VERIFIED`) | Perilaku Target pada Laptop (`PROPOSED`) |
|---|---|---|
| **App Shell Backoffice** | Belum ada sidebar; `<main className="mx-auto ... max-w-6xl px-6 py-10">` menyesuaikan lebar penuh hingga `1152px`. | Sidebar kiri `220px`–`240px` dengan **opsi collapse ke icon rail `64px`** agar tabel lebar (*Kartu Stok*, *Histori Penjualan*) mendapat ruang ekstra ~`176px`. |
| **Padding Halaman** | `px-6 py-10` (`40px` vertikal atas & bawah cukup boros pada tinggi `768px`). | Kurangi padding vertikal menjadi `py-5` (`20px`) dan jarak antar-section `gap-5` (`20px`) agar lebih banyak baris data terlihat tanpa scroll. |
| **Layar Kasir POS (`sales/Index.tsx`)** | Vertikal bertumpuk dengan `lg:grid-cols-3` (`sales/Index.tsx` L315). | Split-view 3-zona: Rail `56px` + Katalog `1fr` (2 kolom atau list padat) + Panel Keranjang `360px–380px` (lebih ramping dari `420px` desktop). |

## 5. Navigation Behavior

| Aspek | Kondisi Aktual | Perilaku Target pada Laptop (`PROPOSED`) |
|---|---|---|
| **Sidebar** | `NOT IMPLEMENTED` | Default expanded (`220px`–`240px`) pada halaman standar, atau **auto-collapse ke `64px`** pada layar Kasir POS dan halaman tabel padat (`1024px–1199px`). |
| **Topbar** | `NOT IMPLEMENTED` | Tinggi ringkas `48px`–`52px` (`h-12` / `h-13`) agar tidak memakan ruang vertikal berharga. |

## 6. Component Behavior

| Komponen | Perilaku pada Laptop (`1024px–1279px`) | Perubahan dari Desktop |
|---|---|---|
| **Data Table** | Pembungkus `overflow-x-auto` (`VERIFIED`) tetap aktif untuk tabel berkolom banyak (*Produk + Satuan*, *Kartu Stok*, *Valuasi*). | **Sticky header (`thead`)** dan kolom aksi kanan (`PROPOSED`). Pada lebar `1024px` dengan sidebar `240px`, sisa lebar konten hanya ~`736px`; tabel > 7 kolom **wajib** memakai horizontal scroll internal atau menyembunyikan kolom sekunder (mis. tanggal dibuat/catatan) ke dalam drawer detail. |
| **Search & Filter** | Grid `sm:grid-cols-4` (`dashboard/Index.tsx` L148). | Tetap 1 baris untuk <= 4 kontrol; jika lebih dari 4 filter, gunakan popover *Filter Lanjutan* agar tidak membungkus menjadi 2 baris yang memakan tinggi layar. |
| **Form & Dialog** | Form inline di halaman (`VERIFIED`); `Dialog` (`NOT IMPLEMENTED`). | `Dialog` dibatasi `max-h-[85dvh] overflow-y-auto` (`PROPOSED`) dengan header & footer tombol aksi tetap (*sticky*) sehingga tombol *Simpan*/*Batal* tidak terpotong di layar tinggi `640px–720px`. |
| **Button & Action Group** | Ukuran `default` (`h-9` / `36px`) atau `sm` (`h-8` / `32px`). | Di dalam toolbar tabel dan panel kasir sempit, prioritaskan ukuran `sm` (`h-8`) untuk tombol sekunder agar muat dalam satu baris. |
| **Dashboard Cards & Charts** | `dashboard/Index.tsx` L216 memakai `lg:grid-cols-3` (`VERIFIED`). | Pertahankan maksimal 3 kolom (`lg:grid-cols-3`) atau `MetricStrip` 4 kolom ringkas; hindari kartu terlalu tinggi (`p-4` -> `p-3` opsional `PROPOSED`). |
| **Toast & Notification** | `NOT IMPLEMENTED` | Pojok kanan bawah (`bottom-4 right-4`), `max-w-sm` agar tidak menutupi tombol *Bayar* di panel kanan POS. |

## 7. POS Workflow Considerations
1. **Katalog & Keranjang (`sales/Index.tsx`)**:
   - Pada lebar `1024px–1279px`, jika panel keranjang memakan `380px` dan rail `56px`, area katalog tersisa `588px–843px`. Oleh karena itu, katalog pada laptop lebih efektif menggunakan **tampilan list padat 1 kolom** atau **grid 2 kolom** (alih-alih 3 kolom seperti `lg:grid-cols-3` saat ini) agar nama produk grosir & satuan tidak terpotong (*truncated*).
2. **Keterbatasan Vertikal saat Pembayaran Multi-Metode**:
   - Di `sales/Index.tsx`, setiap baris pembayaran memiliki 4 field (`sm:grid-cols-4`). Jika kasir menambah 2–3 metode pembayaran sekaligus di layar tinggi `660px`, area daftar item keranjang tidak boleh terhimpit hingga `0px`.
   - **Aturan (`PROPOSED`)**: Area daftar item keranjang harus memiliki `min-h-[160px]`, sedangkan form multi-pembayaran dibuka dalam *collapsible section* atau `Dialog`/`Sheet` pembayaran saat klik *Lanjut Bayar* (mirip alur `paymentdetail.png`).

## 8. Scrolling and Overflow Rules
- **Minimum Viewport Height (`PROPOSED`)**: Tata letak split-view POS `100dvh` hanya boleh mengunci scroll dokumen jika tinggi viewport `>= 640px`. Di bawah `640px` (misalnya laptop `1366×768` dengan zoom browser 125% atau *split-window*), izinkan scroll vertikal halaman normal (`min-h-dvh`) agar panel pembayaran tetap dapat dijangkau.
- **Horizontal Overflow**: Dilarang terjadi horizontal scroll pada level `<body>`. Seluruh overflow horizontal hanya boleh terjadi di dalam container `overflow-x-auto` milik `<table>`.

## 9. Accessibility Considerations
- Saat sidebar diciutkan ke mode icon rail (`64px`) pada laptop untuk memberi ruang tabel, seluruh item navigasi **wajib** memiliki `Tooltip` dan `aria-label` yang jelas (`PROPOSED`).
- Fokus keyboard (`focus-visible`) pada modal `overflow-y-auto` harus memastikan elemen yang difokuskan otomatis ter-scroll ke dalam area pandang (`scroll-margin`).

## 10. Known Limitations
1. **Sempitnya Ruang Konten jika Sidebar Terbuka (`PROPOSED` risk)**: Pada `1024px` dengan sidebar `240px` dan padding `48px`, lebar bersih tabel hanya `736px` — hampir pasti memicu scroll horizontal pada tabel `products/Index.tsx` dan `inventory/Card.tsx`.
2. **Kepadatan Vertikal `sales/Index.tsx` (`VERIFIED`)**: Susunan vertikal katalog + keranjang + pembayaran saat ini memaksa scrolling panjang pada layar laptop `768px`.

## 11. Verified Findings
- Prefix `lg:` (`1024px`) sudah digunakan di `dashboard/Index.tsx`, `sales/Index.tsx`, `reports/Index.tsx`, dan `inventory/Index.tsx`.
- Prefix `xl:` (`1280px`) belum digunakan sama sekali (`0` kemunculan), sehingga belum ada pembedaan perilaku antara laptop (`1024px–1279px`) dan desktop lebar (`>= 1280px`).
- Seluruh tabel sudah aman dari kebocoran overflow halaman berkat `overflow-x-auto`.

## 12. Proposed Improvements
1. Tambahkan mekanisme *collapsible sidebar* (`240px` <-> `64px`) yang dapat di-toggle manual oleh pengguna laptop dan otomatis ringkas pada layar Kasir POS.
2. Terapkan `max-h-[85dvh]` pada seluruh `Dialog` dan fallback `min-h-dvh` bila tinggi layar `< 640px`.
3. Pisahkan langkah input item keranjang dan langkah multi-pembayaran pada layar laptop tinggi terbatas, atau gunakan panel kanan `360px` dengan daftar item minimal `160px`.

## 13. Open Questions
- **OQ-RESP-03**: Apakah kasir menggunakan laptop beresolusi `1366×768` dengan OS scaling `125%` (yang secara efektif menghasilkan viewport CSS ~`1093×614`)? Jika ya, fallback tinggi `< 640px` wajib diprioritaskan.

## 14. Acceptance Criteria / Verification Status

| Kriteria | Status | Catatan |
|---|---|---|
| Layout aktual tidak pecah di `1024px` (`lg`) | `VERIFIED` (parsial) | Grid `lg:grid-cols-3` ada di kode, namun belum diuji penuh dengan sidebar permanen |
| Sidebar collapsible & `Dialog` `max-h-[85dvh]` | `NOT IMPLEMENTED` | Berstatus `PROPOSED` |
| Uji kenyamanan tinggi `620px–680px` pada Kasir POS | `NOT VERIFIED` | Belum diuji pada resolusi laptop nyata |

## 15. Source References
- `docs/developer-handbook/DEV_HANDBOOK.md` (`KD-09`, `OQ-14`)
- `resources/css/app.css`
- `resources/js/pages/dashboard/Index.tsx`
- `resources/js/pages/sales/Index.tsx`
- `resources/js/pages/products/Index.tsx`
- `resources/js/pages/inventory/Card.tsx`
