# Responsive Specification: Tablet — POS(TC) Stok Grosir

## 1. Document Purpose
Dokumen ini menganalisis status dukungan, kondisi aktual, keterbatasan, dan rekomendasi usability pada perangkat **Tablet** untuk **POS(TC) — Stok Grosir**. Dokumen ini secara ketat mengikuti ketetapan `DEV_HANDBOOK.md` v2.0 agar tidak mengklaim dukungan penuh tanpa bukti dan *acceptance criteria* yang disahkan.

## 2. Product Context
- **Konflik Dokumentasi PRD vs Handbook (`VERIFIED`)**:
  - `PRD_Stok_Grosir_v1.2.md` (`FR-OPS-005`, `NFR-COMP-001`) menyebut "responsif tablet" tanpa mendefinisikan breakpoint maupun *acceptance criteria*.
  - `DEV_HANDBOOK.md` §5 `T-14` (`L2147`), §6 `KD-09` (`L2175`), dan FT-21 §4.5 (`L1676`, `L1685`) menegaskan: **aplikasi bersifat desktop-first; tablet bukan perangkat operasional utama**, cukup tetap *usable* tanpa acceptance criteria utama.
- **Kesimpulan Status**: Tablet berstatus **Secondary / Best-Effort Usable** (`VERIFIED` dari keputusan `KD-09`), **bukan** perangkat yang dijamin *fully supported* (`NOT VERIFIED`).

## 3. Device and Viewport Definition

| Parameter | Nilai / Kondisi | Status | Sumber / Alasan Teknis |
|---|---|---|---|
| **Status Dukungan** | Bukan perangkat utama; cukup *usable* tanpa acceptance criteria utama | `VERIFIED` | `DEV_HANDBOOK.md` `T-14`, `KD-09`, FT-21 `L1685`. |
| **Breakpoint `md` (Tailwind v4)** | `768px` (terdefinisi di Tailwind v4, **0 pemakaian** di kode TSX aktual) | `VERIFIED` | Audit seluruh `resources/js/pages/**/*.tsx` (`md: 0`). |
| **Rentang Tablet Portrait** | `768px – 1023px` (memakai layout `sm:` aktual) | `PROPOSED` | `BELUM DITETAPKAN` di PRD/Handbook; diusulkan memetakan `md` (`768px`) hingga `< lg` (`1024px`). |
| **Rentang Tablet Landscape** | `1024px – 1279px` (memicu kelas `lg:` aktual) | `PROPOSED` | Pada `>= 1024px` (mis. iPad 10.9"/11" landscape), aturan CSS bertumpang tindih dengan viewport Laptop (`lg`). |

## 4. Responsive Layout Specification

| Orientasi / Area | Kondisi Aktual (`VERIFIED`) | Perilaku yang Direkomendasikan (`PROPOSED`) |
|---|---|---|
| **Portrait (`768px–1023px`)** | Karena `md:` tidak dipakai, halaman memakai kelas `sm:` (grid 2–4 kolom, container `px-6 py-10` penuh). | **Sidebar Drawer (`Sheet`)** di balik tombol menu Topbar agar konten mendapat lebar 100%; padding `px-5 py-5`; form maksimal 2 kolom (`sm:grid-cols-2`). |
| **Landscape (`1024px+`)** | Memicu `lg:grid-cols-3` (`dashboard/Index.tsx`, `sales/Index.tsx`, `reports/Index.tsx`). | Dapat memakai layout ringkas seperti Laptop (sidebar collapsed `64px` atau Drawer) sehingga area kerja utama tetap lega. |

## 5. Navigation Behavior

| Aspek | Kondisi Aktual | Usulan Target (`PROPOSED`) |
|---|---|---|
| **Navigasi Saat Ini** | Tombol inline di `<header>` dengan `flex-wrap` (`VERIFIED`). Pada lebar `768px` tombol terbungkus rapi namun tidak seragam antar-halaman. | Pada `< 1024px` (Portrait), **Sidebar wajib menjadi Drawer (`Sheet`)** yang dibuka melalui tombol hamburger di Topbar (`52px`). |
| **Landscape (`>= 1024px`)** | Sama seperti `< 1024px` di kode saat ini. | Icon rail `64px` atau Drawer agar ruang horizontal tidak tersita oleh label sidebar `240px`. |

## 6. Component Behavior

| Komponen | Perilaku di Tablet Portrait (`768px–1023px`) | Perilaku di Tablet Landscape (`1024px+`) |
|---|---|---|
| **Data Table** | `overflow-x-auto` aktif (`VERIFIED`). Tabel >= 6 kolom mulai mengalami horizontal scroll pada `768px`. | Tetap memakai `overflow-x-auto`; kolom teks panjang memakai `min-w-[160px]` agar tidak tertekan menjadi terlalu sempit. |
| **Search & Filter** | `sm:grid-cols-4` (`dashboard/Index.tsx` L148) membuat 4 filter memadat dalam `768px` (~`160px` per field). | **Ubah ke `sm:grid-cols-2 lg:grid-cols-4`** (`PROPOSED`) agar input tanggal/lokasi tidak terpotong di portrait. |
| **Form & Dialog** | Form `sm:grid-cols-5` (`products/Index.tsx` L715) menjadi terlalu sempit di `768px` (`VERIFIED` risk). | Batasi form pada tablet ke maksimal **2 kolom** (`grid-cols-1 sm:grid-cols-2 lg:grid-cols-4`). `Dialog` memakai `max-w-lg w-[calc(100%-2rem)]`. |
| **Button & Action Group** | `h-9` (`36px`) dan `h-8` (`32px`) pada `button.tsx` (`VERIFIED`). | Untuk aksi utama & kontrol yang sering disentuh di tablet, tingkatkan target sentuh minimal `40px–44px` (`lg` / `pos-touch`, `PROPOSED`). |
| **Dashboard Cards** | `sm:grid-cols-2` (`dashboard/Index.tsx` L216). | 2 kolom di portrait (`768px`), 3 kolom di landscape (`1024px`). |
| **Dropdown & Popover** | `NOT IMPLEMENTED` | Memastikan `Popover` tidak terpotong tepi layar kanan/bawah menggunakan Radix collision boundary. |

## 7. POS Workflow Considerations
1. **Layar Kasir (`sales/Index.tsx`) di Portrait (`768px`)**:
   - Di kondisi aktual, katalog memakai `sm:grid-cols-2`, keranjang (`#pos-cart`) di bawahnya membutuhkan `overflow-x-auto` untuk 6 kolom, dan pembayaran memakai `sm:grid-cols-4` yang sempit.
   - **Usulan (`PROPOSED`)**: Di portrait (`< 1024px`), susun katalog 2 kolom di atas dengan tinggi terbatas atau gunakan tab pengalih (*Katalog* / *Keranjang*) + sticky bottom bar total; sedangkan di landscape (`>= 1024px`) gunakan split 2 kolom (`Katalog 1fr` + `Keranjang 340px–360px`).
2. **Input Kuantitas & Nominal Sentuh**:
   - Input `h-8 w-20` pada keranjang (`sales/Index.tsx` L386) terlalu kecil untuk jari di tablet (`32px`). Perlu minimal tinggi `40px–44px` atau tombol `-` / `+` (`QuantityStepper`) di samping input (`PROPOSED`).
   - Penggunaan virtual keyboard tablet akan memakan ~`40%–50%` tinggi layar portrait/landscape saat mengetik nominal bayar — **belum diuji** (`NOT VERIFIED`).

## 8. Scrolling and Overflow Rules
- **Portrait**: Izinkan scroll vertikal dokumen normal (`min-h-dvh`); jangan mengunci `100dvh` karena kemunculan virtual keyboard akan menyembunyikan area keranjang/tombol submit.
- **Horizontal Scroll**: Diizinkan **hanya** pada wrapper tabel `overflow-x-auto` dan bar tab horizontal bila melebihi lebar layar.

## 9. Accessibility Considerations
- **Target Sentuh (`PROPOSED`)**: Sesuai praktik usability sentuh dan `spacing.md`, elemen interaktif primer pada perangkat sentuh disarankan `>= 44px × 44px` (saat ini tombol `xs` `24px`, `sm` `32px`, `default` `36px` belum memenuhi target sentuh nyaman `44px`).
- **Orientasi**: Tidak boleh mengunci orientasi layar (mendukung rotasi portrait <-> landscape, WCAG 2.2 SC 1.3.4).

## 10. Known Limitations
1. **Tidak Ada Breakpoint `md:` di Kode Aktual (`VERIFIED`)**: Tablet portrait `768px` diperlakukan sama dengan mobile besar `640px` (`sm:`).
2. **Grid Form 4–5 Kolom Terlalu Rapat (`VERIFIED`)**: `dashboard/Index.tsx` (`sm:grid-cols-4`), `products/Index.tsx` (`sm:grid-cols-5`), dan `sales/Index.tsx` (`sm:grid-cols-4` pada baris pembayaran) langsung membagi menjadi 4–5 kolom sejak `640px`.
3. **Target Sentuh Kecil (`VERIFIED`)**: Kontrol tabel (`h-8` = `32px`, `h-6` = `24px`) dan input qty keranjang (`h-8` = `32px`) berisiko salah sentuh pada layar sentuh tablet.
4. **Virtual Keyboard & Scanner Bluetooth (`NOT VERIFIED`)**: Belum ada pengujian perilaku viewport saat virtual keyboard muncul atau penggunaan scanner eksternal pada tablet.

## 11. Verified Findings
- `DEV_HANDBOOK.md` `T-14` dan `KD-09` secara eksplisit membatasi status tablet menjadi *usable* tanpa acceptance criteria utama.
- `md:` berjumlah `0` di seluruh `resources/js/pages/**/*.tsx`.
- Beberapa grid form (`sm:grid-cols-4`, `sm:grid-cols-5`) berpotensi sempit pada `640px–768px`.

## 12. Proposed Improvements
1. Ubah grid 4–5 kolom yang menggunakan `sm:grid-cols-4` / `sm:grid-cols-5` menjadi `sm:grid-cols-2 lg:grid-cols-4` agar nyaman di tablet portrait (`768px`).
2. Gunakan `Sheet` (Drawer) untuk navigasi sidebar pada `< 1024px`.
3. Pertimbangkan ukuran kontrol `pos-touch` (`h-11` / `44px`) untuk tombol kuantitas dan metode pembayaran di layar kasir apabila tablet digunakan oleh staf gudang/kasir lapangan.

## 13. Open Questions
- **OQ-RESP-04**: Apakah manajemen/owner berencana menetapkan *acceptance criteria* resmi untuk tablet di fase pasca-P0, atau tetap mempertahankannya sebagai *best-effort usable* sesuai `KD-09`?
- **OQ-RESP-05**: Apakah peran Gudang (stok opname / cek persediaan) menggunakan tablet saat berjalan di lorong gudang?

## 14. Acceptance Criteria / Verification Status

| Kriteria | Status | Catatan |
|---|---|---|
| Status tablet ditetapkan sebagai *usable*, bukan perangkat utama | `VERIFIED` | `DEV_HANDBOOK.md` `T-14`, `KD-09` |
| Uji layout aktual di `768×1024` (Portrait) & `1024×768` (Landscape) | `NOT VERIFIED` | Belum ada uji visual/E2E pada viewport tablet |
| Target sentuh `44px` & virtual keyboard handling | `NOT IMPLEMENTED` | Berstatus `PROPOSED` |

## 15. Source References
- `docs/developer-handbook/DEV_HANDBOOK.md` (Baris 1676, 1685, 2147 `T-14`, 2175 `KD-09`)
- `docs/prd/PRD_Stok_Grosir_v1.2.md` (`FR-OPS-005`, `NFR-COMP-001`)
- `resources/css/app.css`
- `resources/js/components/ui/button.tsx`
- `resources/js/pages/dashboard/Index.tsx`
- `resources/js/pages/products/Index.tsx`
- `resources/js/pages/sales/Index.tsx`
