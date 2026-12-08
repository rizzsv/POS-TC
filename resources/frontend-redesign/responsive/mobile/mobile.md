# Responsive Specification: Mobile — POS(TC) Stok Grosir

## 1. Document Purpose
Dokumen ini menganalisis kondisi aktual, kelayakan fungsional, keterbatasan, serta risiko usability **POS(TC) — Stok Grosir** pada layar **Mobile / Smartphone**. Dokumen ini tidak mengasumsikan pendekatan *mobile-first* dan tidak mengklaim dukungan penuh pada smartphone sebelum ada keputusan produk dan verifikasi nyata.

## 2. Product Context
- **Keputusan Produk (`VERIFIED`)**: `DEV_HANDBOOK.md` §6 `KD-09` menetapkan aplikasi bersifat **desktop-first**. Mobile / smartphone **tidak** tercantum sebagai perangkat operasional yang dijamin atau memiliki *acceptance criteria* di `DEV_HANDBOOK.md`.
- **Sifat Domain**: Aplikasi grosir memiliki kepadatan data tinggi (multi-satuan, konversi, HPP, kartu stok, multi-metode pembayaran manual, dan pencetakan struk) yang secara operasional dirancang untuk layar besar dan input keyboard/scanner cepat.

## 3. Device and Viewport Definition

| Parameter | Nilai / Kondisi | Status | Sumber / Alasan Teknis |
|---|---|---|---|
| **Status Dukungan** | **Tidak menjadi target utama**; tidak ada jaminan dukungan operasional penuh | `VERIFIED` / `NOT VERIFIED` | `DEV_HANDBOOK.md` `KD-09` (desktop-first). Tidak ada uji mobile atau acceptance criteria mobile di Handbook. |
| **Rentang Viewport Mobile** | `< 640px` (di bawah breakpoint `sm` Tailwind v4; mencakup `360px–430px` portrait) | `PROPOSED` | `BELUM DITETAPKAN` di Handbook; mengacu pada area sebelum breakpoint terkecil yang dipakai kode (`sm: 640px`). |
| **Layout Aktual `< 640px`** | Single-column (`grid` 1 kolom default sebelum `sm:`), `px-6 py-10` | `VERIFIED` | Terverifikasi pada `dashboard/Index.tsx`, `products/Index.tsx`, `sales/Index.tsx`, `auth/Login.tsx`. |

## 4. Responsive Layout Specification

| Aspek Layout | Kondisi Aktual (`VERIFIED`) | Analisis & Rekomendasi (`PROPOSED`) |
|---|---|---|
| **Halaman yang Masih Usable (`< 640px`)** | `auth/Login.tsx` (`max-w-sm`), `Welcome.tsx` (`max-w-2xl`), `dashboard/Index.tsx` (kartu KPI bertumpuk 1 kolom), `sales/Receipt.tsx` (header + ringkasan). | Layak untuk **akses cepat / pemantauan ringan** (Owner mengecek ringkasan omzet/kas harian atau melihat detail struk/pengeluaran). |
| **Halaman dengan Keterbatasan Berat** | `sales/Index.tsx` (Kasir), `products/Index.tsx`, `inventory/Card.tsx`, `purchases/Index.tsx`, `reports/Show.tsx`. | **Tidak disarankan** untuk operasi kasir aktif maupun entri massal pembelian/produk di smartphone. |
| **Padding Container** | `px-6 py-10` (`48px` total margin horizontal pada layar `360px` hanya menyisakan `312px` lebar konten). | Jika mobile dipertahankan sebagai *read-only/light monitoring*, kurangi padding menjadi `px-4 py-4` (`< 640px`, `PROPOSED`). |

## 5. Navigation Behavior

| Aspek | Kondisi Aktual | Risiko & Usulan (`PROPOSED`) |
|---|---|---|
| **Navigasi Saat Ini** | `<header className="flex flex-wrap ...">` dengan deretan `Button` (`products/Index.tsx` L71–102, `sales/Index.tsx` L267–293). | Di `360px`, judul halaman dan 3–4 tombol aksi membungkus ke 2–3 baris dan memakan tinggi layar atas. |
| **Navigasi Target** | `Sidebar` & `Sheet` (`NOT IMPLEMENTED`). | Pada `< 640px`, navigasi wajib masuk ke **Drawer (`Sheet`)** di balik tombol menu Topbar (`52px`), dengan maksimal 1 tombol aksi primer di kanan header. |

## 6. Component Behavior

| Komponen | Kondisi Aktual pada `< 640px` (`VERIFIED`) | Masalah & Alternatif Tampilan (`PROPOSED`) |
|---|---|---|
| **Data Table** | Semua tabel dibungkus `overflow-x-auto` agar tidak merusak lebar `<body>`. | Tabel 6–9 kolom (seperti *Kartu Stok*, *Produk*, *Histori*) mengharuskan *swipe* horizontal berulang dan menyulitkan perbandingan kolom nama (kiri) dengan angka harga/saldo (kanan). **Alternatif (`PROPOSED`)**: Pada `< 640px`, tabel daftar sederhana dapat diubah menjadi *stacked list item* ringkas atau mempertahankan `overflow-x-auto` dengan kolom pertama `sticky left-0`. |
| **Search & Filter** | `flex-wrap gap-2` atau `grid gap-3` (1 kolom). | Input dan tombol *Cari* masih usable, namun 4 filter bertumpuk vertikal memakan hampir seluruh layar pertama (*above the fold*). **Alternatif**: Sembunyikan filter ke dalam *Filter Sheet/Drawer*. |
| **Form & Dialog** | Form 1 kolom penuh (`w-full`). | Form panjang (seperti tambah produk + multi-satuan) menghasilkan scroll sangat panjang. `Dialog` pada `< 640px` sebaiknya tampil sebagai *full-width bottom/side sheet* (`w-[calc(100%-1rem)]`). |
| **Button & Action Group** | `Button` `default` (`36px`), `sm` (`32px`), `xs` (`24px`). | Tombol `xs` (`24px`) dan `sm` (`32px`) berisiko tinggi salah tekan dengan jari. |
| **Dashboard Cards** | Kartu KPI bertumpuk 1 kolom (`grid gap-3`). | Sudah usable untuk baca cepat; diusulkan menampilkan angka utama terlebih dahulu dengan jarak lebih rapat (`p-3`). |
| **Toast & Notification** | `NOT IMPLEMENTED` | Pada `< 640px`, `Toast` ditempatkan di atas (`top-4 inset-x-4`) atau bawah penuh (`bottom-4 inset-x-4`) agar tidak terpotong. |

## 7. POS Workflow Considerations
1. **Checkout Kasir (`sales/Index.tsx`) di Smartphone (`VERIFIED` limitations)**:
   - Katalog, tabel keranjang `#pos-cart` (6 kolom), form multi-pembayaran, dan histori transaksi bertumpuk vertikal dalam satu halaman panjang.
   - Kasir harus menggulir naik-turun berulang kali antara daftar barang, tabel keranjang (ditambah scroll horizontal di dalam tabel untuk melihat subtotal & tombol *Hapus*), dan tombol submit pembayaran.
   - Input kuantitas `h-8 w-20` (`32px`) di dalam sel tabel terlalu kecil untuk sentuhan cepat.
2. **Kesimpulan POS di Mobile**: Alur kasir POS di smartphone **tidak efisien dan rawan salah input** untuk transaksi grosir. Tidak direkomendasikan tanpa antarmuka mobile khusus yang terpisah.

## 8. Scrolling and Overflow Rules
- **Vertical Scrolling**: Wajib menggunakan scroll vertikal dokumen normal (`min-h-dvh`). Jangan pernah memakai `h-dvh overflow-hidden` pada mobile.
- **Horizontal Overflow**: Tabel `overflow-x-auto` mencegah halaman pecah secara teknis, namun memicu beban interaksi tinggi pada layar `< 400px`.

## 9. Accessibility Considerations
- **Target Sentuh**: Kontrol aktual `h-6` (`24px`), `h-8` (`32px`), `h-9` (`36px`) berada **di bawah** standar nyaman target sentuh `44px × 44px` (`PROPOSED`).
- **Virtual Keyboard**: Ketika input angka/pencarian aktif di mobile, keyboard virtual mengambil ~`45%–55%` tinggi layar, menutupi ringkasan total atau tombol submit di bawahnya.
- **Zoom & Font Size**: Input `text-sm` (`14px`) pada iOS Safari dapat memicu *auto-zoom* halaman bila font-size `< 16px` (`NOT VERIFIED` pada perangkat iOS nyata).

## 10. Known Limitations
1. **Tidak Ada Optimasi Mobile Khusus (`VERIFIED`)**: Seluruh kode TSX hanya mengandalkan stacking 1 kolom sebelum `sm:` (`640px`).
2. **Risiko Salah Input di POS & Master Data (`VERIFIED` risk)**: Target sentuh kecil (`32px`) dan tabel horizontal 6+ kolom menyulitkan pengoperasian cepat.
3. **Auto-Zoom iOS & Virtual Keyboard (`NOT VERIFIED`)**: Belum diuji di perangkat iOS/Android nyata.

## 11. Verified Findings
- `DEV_HANDBOOK.md` `KD-09` menetapkan `desktop-first` dan tidak menjamin dukungan mobile.
- Halaman login (`max-w-sm`) dan kartu KPI dashboard sudah menggunakan stacking 1 kolom sebelum `sm:`.
- Seluruh tabel memakai `overflow-x-auto`.

## 12. Proposed Improvements
1. **Batasi Ruang Lingkup Mobile (`PROPOSED` Kebijakan Produk)**: Tetapkan smartphone hanya untuk **pemantauan ringan & persetujuan cepat oleh Owner/Finance** (Dashboard, Laporan ringkas, Struk, Detail Pengeluaran), bukan untuk operasional Kasir POS atau entri gudang massal.
2. Terapkan `px-4 py-4` pada `< 640px` dan `Sheet` navigasi agar header tidak menumpuk 3 baris.
3. Gunakan `text-base` (`16px`) pada `<input>` di `< 640px` (`text-base sm:text-sm`) jika ingin mencegah auto-zoom iOS Safari.

## 13. Open Questions
- **OQ-RESP-06**: Apakah Owner membutuhkan akses smartphone resmi untuk melihat Dashboard & Laporan harian, atau mobile sepenuhnya di luar cakupan (*out of scope*)?
- **OQ-RESP-07**: Apakah akses halaman Kasir (`/pos`) di layar `< 640px` perlu menampilkan banner peringatan (*"Disarankan menggunakan layar desktop/laptop"*)?

## 14. Acceptance Criteria / Verification Status

| Kriteria | Status | Catatan |
|---|---|---|
| Mobile ditetapkan bukan target utama operasional | `VERIFIED` | Selaras dengan `DEV_HANDBOOK.md` `KD-09` |
| Uji halaman Dashboard & Login pada `360px–390px` | `NOT VERIFIED` | Belum ada uji visual/E2E pada viewport smartphone |
| Alternatif tampilan *stacked card* untuk tabel & *bottom sheet* | `NOT IMPLEMENTED` | Berstatus `PROPOSED` |

## 15. Source References
- `docs/developer-handbook/DEV_HANDBOOK.md` (`KD-09`)
- `resources/css/app.css`
- `resources/js/components/ui/button.tsx`
- `resources/js/pages/auth/Login.tsx`
- `resources/js/pages/dashboard/Index.tsx`
- `resources/js/pages/sales/Index.tsx`
- `resources/js/pages/sales/Receipt.tsx`
- `resources/js/pages/products/Index.tsx`
