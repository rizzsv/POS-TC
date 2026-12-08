# Interaction Rules — Design System POS(TC) Stok Grosir

Dokumen ini menetapkan aturan perilaku interaktif, aksesibilitas, umpan balik sistem, dan transisi untuk **POS(TC) — Stok Grosir** agar pengalaman operasional cepat, konsisten, dan tahan kesalahan.

---

## 1. Status Audit Aktual

- **Fakta Aktual (`button.tsx`, `sales/Index.tsx`, `products/Index.tsx`)**:
  - `button.tsx` sudah menerapkan `focus-visible:ring-[3px] focus-visible:ring-ring/50`, `disabled:pointer-events-none disabled:opacity-50`, dan `aria-invalid:border-destructive`.
  - `sales/Index.tsx` sudah memiliki perlindungan anti-duplikasi checkout (`processing` + `idempotency_key`).
  - Belum ada standar terpusat untuk `Skeleton`, `Toast`, `EmptyState`, pintasan keyboard POS, dan `prefers-reduced-motion`.

---

## 2. State Interaktif Dasar

| State | Aturan Visual & Token | Aturan Perilaku |
|---|---|---|
| **Default** | Sesuai varian komponen (`color-palette.md`). | Siap menerima interaksi mouse, sentuh, dan keyboard. |
| **Hover** | Tombol primary: `--primary-hover`. Tombol outline/ghost & baris tabel: `--muted` / `--accent`. | Tidak boleh mengubah ukuran, layout, atau menggeser elemen di sekitarnya (*zero layout shift*). |
| **Focus (`:focus-visible`)** | Ring luar `ring-[3px] ring-ring/50 border-ring` (konsisten dengan `button.tsx`). | Hanya muncul untuk navigasi keyboard/programatik (`:focus-visible`), tidak tertahan setelah klik mouse. Jangan pernah menghapus `outline` tanpa menggantinya dengan focus ring yang jelas. |
| **Active / Pressed** | Penurunan luminance halus (mis. `active:brightness-95` atau warna hover lebih gelap). | Memberikan konfirmasi instan saat ditekan; **hindari** `scale-95` pada tombol tabel/form padat agar teks tidak buram. |
| **Disabled** | `opacity-50 pointer-events-none cursor-not-allowed`. | Elemen disabled tidak menerima klik maupun fokus Tab. Jika tombol aksi utama dinonaktifkan (mis. *Bayar* saat keranjang kosong atau alokasi belum pas), tampilkan alasan singkat di dekatnya. |
| **Invalid (`aria-invalid="true"`)** | Border `--destructive`, ring `--destructive/20`. | Wajib disertai pesan error teks yang tertaut melalui `aria-describedby`. |

---

## 3. Keyboard Navigation & Aksesibilitas (WCAG 2.2 AA)

1. **Tab Order Logis**: Mengikuti urutan visual kiri-ke-kanan, atas-ke-bawah. Tidak ada `tabIndex > 0`.
2. **Kontrol Standar Radix UI**:
   - `Dialog` / `AlertDialog` / `Sheet`: *Focus trap* aktif saat terbuka, `Escape` menutup (kecuali proses submit krusial sedang berjalan), dan fokus kembali ke elemen pemicu saat ditutup.
   - `DropdownMenu` / `Select` / `Combobox`: Navigasi opsi dengan `ArrowUp` / `ArrowDown`, pilih dengan `Enter`, tutup dengan `Escape`.
3. **Pintasan Keyboard Kasir POS (`PROPOSED`)**:
   - `F2` atau `/`: Langsung memfokuskan kolom pencarian / scan barcode katalog POS (`#pos-search`).
   - `Enter` pada kolom pencarian saat hasil tepat 1 SKU (atau hasil scan barcode): Langsung menambahkan 1 unit ke keranjang dan mengosongkan input pencarian untuk scan berikutnya.
   - `F8` / `Ctrl + Enter`: Memfokuskan bagian pembayaran atau memicu konfirmasi pembayaran jika alokasi sudah valid.
   - *Aturan*: Pintasan tunggal (seperti `/`) tidak boleh aktif ketika fokus sedang berada di dalam `<input>`, `<textarea>`, atau `<select>`.
4. **Target Sentuh & Klik**: Kontrol standar minimal `36px` (`h-9`); kontrol numpad/pembayaran layar sentuh POS minimal `44px` (`pos-touch`).

---

## 4. State Sistem: Loading, Empty, Error, & Success

### 4.1 Loading & Anti-Double Submit
- **Submit Form & Checkout**: Saat `processing === true` (Inertia `useForm`/`router`), tombol submit **wajib** disabled, menampilkan ikon spinner berputar (`Loader2` dari Lucide) + label proses (*"Menyimpan..."* / *"Memproses..."*).
- **Perlindungan Transaksi**: Pengiriman transaksi POS wajib mempertahankan mekanisme `idempotency_key` aktual agar klik ganda atau koneksi lambat tidak menciptakan transaksi ganda.
- **Pemuatan Halaman / Tabel**: Gunakan `Skeleton` (`bg-muted animate-pulse rounded-md`) yang meniru struktur baris tabel (3–6 baris) atau strip metrik, **bukan** layar putih kosong atau spinner raksasa di tengah halaman.

### 4.2 Empty State
- **Anatomi**: Container berbatas `border-dashed border-border rounded-lg py-8 px-4 text-center`, memuat:
  1. Ikon Lucide netral (`size-8 text-muted-foreground`, opsional).
  2. Judul singkat kondisi kosong (*"Belum ada data produk"* atau *"Keranjang masih kosong"*).
  3. Keterangan 1 kalimat + maksimal 1 tombol aksi (*"Tambah Produk"* atau *"Reset Filter"* jika kosong karena filter).
- **Larangan**: Jangan menggunakan ilustrasi kartun besar atau emoji.

### 4.3 Error & Validasi
- **Validasi Field (Inline)**: Error dari backend Laravel/Inertia (`errors[field]`) ditampilkan langsung di bawah input terkait (`text-xs text-destructive-text`) dengan `aria-invalid="true"` pada input.
- **Validasi Ringkasan / Aturan Bisnis**: Error tingkat transaksi (mis. *"Total alokasi pembayaran tidak sama dengan total belanja"* atau *"Stok tidak mencukupi"*) ditampilkan menggunakan komponen `Alert` varian `destructive` di atas tombol aksi terkait.
- **Kapan Validasi Berjalan**: Validasi dilakukan saat *submit* dan secara *real-time* ringan untuk kalkulasi preview (seperti kembalian atau selisih alokasi pembayaran). Jangan memblokir pengetikan angka desimal/ribuan yang sedang berlangsung.

### 4.4 Success Feedback
- **Aksi Backoffice (CRUD)**: Gunakan `Toast` varian `success` di pojok kanan bawah (*"Produk berhasil diperbarui"*) dan tutup `Dialog` secara otomatis.
- **Checkout POS Berhasil**: Kosongkan keranjang, perbarui `idempotency_key` baru, tampilkan `Toast` sukses atau arahkan langsung ke pratinjau struk (`ReceiptView`) sesuai alur kasir. Jangan tampilkan modal konfeti/perayaan (menolak pola `receipt.png` & `error-states.png`).

---

## 5. Aturan Interaksi Spesifik Komponen

### 5.1 Tabel & Filter
- **Filter & Pencarian**: Perubahan filter dropdown/tab langsung memicu pembaruan URL Inertia dengan `{ preserveState: true, replace: true }`. Input pencarian teks memakai *submit* eksplisit (`Enter` / tombol *Cari*) atau *debounce* `300ms` (`PROPOSED`).
- **Aksi Baris**: Aksi utama baris (seperti *Edit* atau *Rincian*) dapat berupa tombol `ghost` `xs`/`sm`; aksi destruktif (seperti *Hapus* / *Void*) wajib masuk ke `DropdownMenu` atau memicu `AlertDialog` konfirmasi.

### 5.2 Keranjang POS (`sales/Index.tsx`)
- Menambah produk yang sudah ada di keranjang **menambahkan kuantitas (`+1`)** pada baris yang sama, bukan membuat baris duplikat.
- Mengubah kuantitas ke `0` atau mengklik ikon hapus langsung menghapus baris dari keranjang (tanpa modal konfirmasi karena belum tersimpan ke server).
- Tombol *Kosongkan Keranjang* (jika ada dan keranjang >= 3 item) sebaiknya meminta konfirmasi ringkas agar tidak terhapus tidak sengaja.

---

## 6. Motion, Durasi, & Reduced Motion (`PROPOSED`)

Prinsip: **Motion bersifat fungsional dan cepat**, hanya untuk membantu orientasi spasial (membuka dialog/drawer/dropdown), bukan animasi dekoratif.

| Jenis Transisi | Durasi | Easing | Penggunaan |
|---|---|---|---|
| **Micro-interaction** (hover warna, focus ring) | `100ms`–`150ms` | `ease-out` | Button, Input, Table row hover, Switch toggle. |
| **Overlay Muncul/Tutup** (Popover, Dropdown, Tooltip) | `150ms` | `cubic-bezier(0.16, 1, 0.3, 1)` | Menu konteks, Combobox, Popover filter. |
| **Dialog & Drawer (Sheet)** | `200ms` | `cubic-bezier(0.16, 1, 0.3, 1)` | Modal konfirmasi, Detail transaksi side-drawer. |
| **Toast Masuk/Keluar** | `200ms` | `ease-out` | Notifikasi pojok kanan bawah. |

- **Dukungan `prefers-reduced-motion`**:
  Seluruh animasi `tw-animate-css` dan transisi Tailwind wajib menghormati media query `@media (prefers-reduced-motion: reduce)` dengan memotong durasi ke `0.01ms` atau menonaktifkan pergeseran posisi (`translate`), menyisakan perubahan opasitas instan demi kenyamanan pengguna yang sensitif terhadap gerakan.
