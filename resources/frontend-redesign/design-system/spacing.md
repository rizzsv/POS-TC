# Spacing, Layout & Breakpoints — Design System POS(TC) Stok Grosir

Dokumen ini mengatur skala jarak, dimensi kontrol, struktur layout, radius, dan perilaku responsif agar kepadatan informasi tetap konsisten di seluruh modul POS(TC).

---

## 1. Status Audit Aktual

### 1.1 Fakta Aktual Proyek
- **Container halaman saat ini**: `max-w-6xl` (`1152px`, mis. `dashboard/Index.tsx`, `sales/Index.tsx`) atau `max-w-5xl` (`1024px`, `products/Index.tsx`) dengan `px-6 py-10` dan `gap-6` / `gap-8`. Belum menggunakan App Shell dengan sidebar permanen.
- **Tinggi kontrol saat ini (`button.tsx`, input halaman)**: `h-9` (`36px`) default, `h-8` (`32px`) `sm`, `h-6` (`24px`) `xs`, `h-10` (`40px`) `lg`.
- **Breakpoint aktual**: Tidak ada breakpoint kustom di `resources/css/app.css`; seluruh kode TSX menggunakan breakpoint default Tailwind CSS v4 (`sm: 640px`, `lg: 1024px` paling sering dipakai pada grid 2–4 kolom).
- **Radius aktual (`app.css`)**: `--radius: 0.625rem` (`10px`), menghasilkan `--radius-sm: 6px`, `--radius-md: 8px`, `--radius-lg: 10px`, `--radius-xl: 14px`.

### 1.2 Keputusan Desain (`PROPOSED`)
- **Base unit `4px` (`0.25rem`)** untuk seluruh jarak dan ukuran kontrol.
- **Migrasi dari container terpusat (`max-w-5xl`/`6xl` tanpa sidebar) ke App Shell operasional** (`PROPOSED`): Sidebar navigasi kiri untuk modul backoffice, dan *locked-viewport split layout* (`100dvh`) khusus untuk layar Kasir POS agar kasir tidak perlu menggulir halaman utama.
- **Radius lebih tajam (`--radius: 0.5rem` / `8px`)** (`PROPOSED`): Mengikuti presisi Linear & Stripe dan menghindari kesan konsumer/bubble dari referensi `product-selection.png` & `error-states.png`.

---

## 2. Skala Spacing (Base `4px`)

| Token / Kelas Tailwind | Nilai `rem` | Nilai `px` | Status | Penggunaan Utama |
|---|---|---|---|---|
| `0.5` (`space-0.5`) | `0.125rem` | `2px` | Aktual | Jarak mikro antara angka dan satuan atau garis tipis. |
| `1` (`gap-1`) | `0.25rem` | `4px` | Aktual | Jarak antar-elemen dalam satu chip/badge, jarak label-ke-error. |
| `1.5` (`gap-1.5`) | `0.375rem` | `6px` | Aktual | Jarak ikon ke teks pada tombol `sm`, jarak label ke input (`space-y-1.5`). |
| `2` (`gap-2`) | `0.5rem` | `8px` | Aktual | Jarak antar-tombol dalam satu grup aksi (`flex gap-2`), ikon ke teks pada tombol `default`. |
| `3` (`gap-3` / `p-3`) | `0.75rem` | `12px` | Aktual | Padding horizontal sel tabel, jarak antar-item list padat, gap filter bar. |
| `4` (`gap-4` / `p-4`) | `1rem` | `16px` | Aktual | Padding default kartu KPI, padding panel keranjang POS, gap antar-field form grid. |
| `5` (`p-5`) | `1.25rem` | `20px` | `PROPOSED` | Padding dalam dialog/modal standar dan drawer. |
| `6` (`gap-6` / `p-6`) | `1.5rem` | `24px` | Aktual | Padding horizontal & vertikal area konten utama desktop (`px-6 py-6`), gap antar-section halaman. |
| `8` (`gap-8`) | `2rem` | `32px` | `PROPOSED` | Pemisah antar-blok besar pada halaman pengaturan atau laporan cetak. |

> **Aturan Konsistensi Jarak:**
> - Jarak antar-tombol dalam satu toolbar/header: selalu `gap-2` (`8px`).
> - Jarak antar-field dalam satu form: `gap-4` (`16px`), dengan jarak label ke input `gap-1.5` (`6px`).
> - Padding dalam cell tabel: horizontal `px-3` (`12px`), vertikal `py-2` (`8px`) untuk mode padat atau `py-2.5` (`10px`) untuk mode standar.

---

## 3. Dimensi Kontrol & Radius

### 3.1 Tinggi Kontrol Standar
Mengacu pada `button.tsx` aktual agar input, select, dan tombol selalu sejajar horizontal dalam satu baris toolbar atau form:

| Ukuran | Tinggi | Nilai `px` | Status | Penggunaan |
|---|---|---|---|---|
| `xs` | `h-6` | `24px` | Aktual (`button.tsx`) | Aksi inline dalam baris tabel, badge interaktif, tombol hapus baris kecil. |
| `sm` | `h-8` | `32px` | Aktual (`button.tsx`) | Toolbar tabel, filter bar, tombol aksi sekunder di dalam panel padat. |
| `default` | `h-9` | `36px` | Aktual (`button.tsx`) | **Standar global** untuk `Button`, `Input`, `Select`, dan `Search` pada desktop. |
| `lg` | `h-10` | `40px` | Aktual (`button.tsx`) | CTA utama layar POS (*Bayar / Checkout*) dan form login. |
| `pos-touch` | `h-11`–`h-12` | `44px`–`48px` | `PROPOSED` | Tombol numpad kasir dan tombol metode pembayaran pada layar sentuh POS (memenuhi target sentuh >= `44px`). |

### 3.2 Border Radius

| Token CSS | Nilai Aktual (`app.css`) | Nilai Usulan (`PROPOSED`) | Kelas Tailwind | Penggunaan |
|---|---|---|---|---|
| `--radius` | `0.625rem` (`10px`) | `0.5rem` (`8px`) | — | Nilai dasar kalkulasi radius. |
| `--radius-sm` | `6px` | `4px` | `rounded-sm` | Checkbox, kbd shortcut, badge status kompak. |
| `--radius-md` | `8px` | `6px` | `rounded-md` | Button, Input, Select, item aktif sidebar, popover item. |
| `--radius-lg` | `10px` | `8px` | `rounded-lg` | Card ringkas, Panel keranjang, Dialog, Dropdown container, Table wrapper. |
| `--radius-xl` | `14px` | `12px` | `rounded-xl` | Modal konfirmasi besar / drawer utama. |
| `rounded-full` | `9999px` | `9999px` | `rounded-full` | Hanya untuk avatar pengguna atau status dot indikator (`8px`). **Jangan** pakai pill penuh untuk tombol aksi utama tabel/form. |

---

## 4. Layout, Grid & Dimensi App Shell

### 4.1 Backoffice Shell (`PROPOSED`)
Mengadopsi struktur **Mercury + Stripe** yang bersih dan datar:
- **Sidebar Kiri**: Lebar tetap `240px` (`w-60`) pada desktop (`lg+`), dapat diciutkan menjadi icon rail `64px` (`w-16`). Background `--surface-subtle` (`#F8FAFC`), border kanan `1px solid var(--border)`.
- **Topbar Konteks**: Tinggi `52px` (`h-13`), berisi *breadcrumb* / judul halaman aktif, pemilih lokasi/cabang aktif (karena POS(TC) mendukung multi-lokasi), dan status pengguna. Border bawah `1px solid var(--border)`.
- **Area Konten Utama**: `flex-1 min-w-0`, padding `px-6 py-6` (desktop) / `px-4 py-4` (mobile). Lebar maksimal konten teks/form pengaturan `max-w-5xl` (`1024px`); halaman tabel lebar (Produk, Kartu Stok, Laporan, Histori Penjualan) boleh mengisi hingga `max-w-7xl` (`1280px`) atau penuh dengan padding `24px`.

### 4.2 Layar Kasir POS (`sales/Index.tsx` — `PROPOSED`)
Mengadopsi pola 3-zona `product-selection.png` + `paymentdetail.png` tanpa elemen dekoratif:
- **Viewport**: `h-dvh overflow-hidden flex` pada desktop (`lg+`) agar seluruh operasi kasir terjadi dalam satu layar tanpa scroll dokumen utama.
- **Rail Navigasi Kiri**: `56px` (`w-14`) berisi ikon cepat (Kasir, Histori, Persediaan, Keluar).
- **Area Katalog & Pencarian (Tengah)**: `flex-1 min-w-0 flex flex-col`, memuat bar pencarian/scan barcode di atas, filter kategori ringkas, dan daftar/grid katalog padat yang dapat di-scroll independen (`overflow-y-auto`).
- **Panel Keranjang & Pembayaran (Kanan)**: Lebar tetap `380px` (`w-[380px]`) pada `lg` dan `420px` (`w-[420px]`) pada `xl+`. Terbagi atas header keranjang, daftar item yang dapat di-scroll (`flex-1 overflow-y-auto`), dan footer ringkasan total + tombol Bayar yang selalu menempel di bawah (*sticky bottom*).

### 4.3 Grid Sistem
- **KPI Strip / Ringkasan**: `grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4`. (Untuk strip metrik gaya Stripe, gunakan satu container berbatas border dengan pembagi vertikal `divide-x` pada desktop agar tidak menciptakan terlalu banyak kotak terpisah).
- **Form Grid**: `grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4` (maksimum 2 kolom pada modal/dialog, hingga 4 kolom pada filter bar horizontal).

---

## 5. Breakpoint & Perilaku Responsif

Seluruh proyek menggunakan **Tailwind CSS v4 default breakpoints** (terverifikasi dari penggunaan aktual di `resources/js/pages/**`):

| Breakpoint | Lebar Minimum | Target Perangkat | Perilaku Backoffice (`PROPOSED`) | Perilaku Layar POS (`PROPOSED`) |
|---|---|---|---|---|
| **Base (`< 640px`)** | `0px` | Mobile (Owner/Admin cek cepat) | Sidebar menjadi Drawer (`Sheet`), topbar ringkas, tabel scroll horizontal (`overflow-x-auto`), form 1 kolom. | Katalog & Keranjang bertumpuk atau beralih via tab (*Katalog* / *Keranjang (N)*) dengan bottom bar total tetap. |
| **`sm`** | `640px` | Large Mobile / Small Tablet | Grid form & filter menjadi 2 kolom (`sm:grid-cols-2`). | Sama seperti base, dengan grid katalog 2 kolom. |
| **`md`** | `768px` | Tablet Portrait | Sidebar masih Drawer; tabel menampilkan kolom prioritas; dialog maksimal `max-w-lg`. | Panel keranjang dapat muncul sebagai side-sheet atau split `55% / 45%`. |
| **`lg`** | `1024px` | Tablet Landscape / Laptop Kasir | **Sidebar permanen (`240px`)** aktif; grid KPI hingga 3–4 kolom; toolbar filter 1 baris. | **Split layout 3-zona aktif** (`Rail 56px` + `Katalog 1fr` + `Keranjang 380px`) dalam `100dvh`. |
| **`xl`** | `1280px` | Desktop Monitor Standar | Area konten nyaman hingga `max-w-7xl`; semua kolom tabel transaksi tampil penuh. | Panel keranjang melebar ke `420px`; katalog menampilkan kepadatan baris/kolom optimal. |
| **`2xl`** | `1536px` | Monitor Lebar | Konten terpusat atau dibatasi `max-w-7xl` (`1280px`) agar panjang baris baca tidak melelahkan mata. | Area katalog lebih lapang; panel keranjang tetap dibatasi `420px–440px`. |
