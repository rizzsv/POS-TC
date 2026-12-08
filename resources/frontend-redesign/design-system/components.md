# Components — Design System POS(TC) Stok Grosir

Dokumen ini mendefinisikan spesifikasi komponen UI untuk **POS(TC) — Stok Grosir**. Seluruh komponen dibangun di atas **Radix UI** (`radix-ui`), **Tailwind CSS v4**, **CVA** (`class-variance-authority`), dan **Lucide React** (`lucide-react`) sesuai `components.json` (`style: "new-york"`).

---

## 1. Status Inventaris Komponen Aktual

- **Aktual di `resources/js/components/ui/`**: Hanya `button.tsx` yang tersedia.
- **Belum tersedia (`PROPOSED`)**: `input`, `select`, `combobox`, `dialog`, `alert-dialog`, `sheet`, `dropdown-menu`, `popover`, `table`, `sidebar`, `badge`, `toast`, `alert`, `tabs`, `skeleton`, serta komponen khusus POS.
- **Aturan**: Komponen hanya boleh menggunakan token dari `color-palette.md`, skala dari `typography.md`, dan dimensi dari `spacing.md`. State interaktif harus mematuhi `interaction-rules.md`.

---

## 2. Komponen Inti (Primitives)

### 2.1 `Button` (Aktual — dengan penyesuaian token)
- **Anatomi**: Container flex `inline-flex items-center justify-center whitespace-nowrap`, ikon opsional (`size-4` default, `size-3` pada `xs`), label teks (`font-medium`).
- **Ukuran**:
  - `xs` (`h-6 px-2 text-xs rounded-md`): aksi inline dalam baris tabel.
  - `sm` (`h-8 px-3 text-sm rounded-md`): toolbar tabel, filter bar.
  - `default` (`h-9 px-4 text-sm rounded-md`): standar seluruh form & halaman.
  - `lg` (`h-10 px-6 text-sm rounded-md`): CTA utama (*Bayar*, *Masuk*).
  - `icon` (`size-9`), `icon-sm` (`size-8`), `icon-xs` (`size-6`): tombol ikon wajib memiliki `aria-label`.
- **Varian**:
  - `default`: `bg-primary text-primary-foreground hover:bg-primary-hover` (maksimal **1** per area aksi).
  - `secondary`: `bg-secondary text-secondary-foreground hover:bg-muted` (aksi sekunder).
  - `outline`: `border border-input bg-background hover:bg-accent text-foreground` (aksi netral/ekspor/batal).
  - `ghost`: `hover:bg-accent text-text-secondary hover:text-foreground` (aksi tabel, navigasi ringan).
  - `destructive`: `bg-destructive text-white hover:bg-destructive/90` (hanya untuk konfirmasi hapus/void permanen).
  - `link`: `text-primary-text underline-offset-4 hover:underline` (tautan inline seperti *Rincian*).
- **Kapan TIDAK boleh digunakan**: Jangan memakai `Button` sebagai pembungkus card besar; jangan menaruh dua tombol `default` (primary) berdampingan.

### 2.2 `Input` & `Textarea` (`PROPOSED`)
- **Anatomi**: Wrapper field (`space-y-1.5`) berisi `<label>` (`text-[13px] font-medium text-foreground`), kontrol input (`border border-input bg-background rounded-md`), opsional prefix/suffix (mis. `Rp` atau satuan `dus`/`pcs`), dan slot pesan error (`text-xs text-destructive-text`) atau helper (`text-xs text-muted-foreground`).
- **Ukuran**: `h-9 px-3 text-sm` (default), `h-8 px-2.5 text-sm` (`sm` untuk inline tabel/toolbar).
- **State**: `default`, `focus-visible` (ring `--ring`), `aria-invalid` (border `--destructive`, ring `--destructive/20`), `disabled` (`bg-muted text-muted-foreground opacity-60 cursor-not-allowed`), `readOnly` (`bg-surface-subtle`).
- **Aturan Input Angka/Uang**: Gunakan `inputMode="decimal"` (atau `"numeric"`) dan kelas `tabular-nums text-right` untuk nominal harga/qty agar sejajar. Jangan gunakan `<input type="number">` dengan panah spinner browser pada nominal uang besar.

### 2.3 `Select` & `Combobox` (`PROPOSED`)
- **`Select` (Radix Select)**: Untuk pilihan tetap dan daftar pendek (<= 10 opsi), misalnya *Lokasi*, *Metode Pembayaran*, *Status*, *Satuan*. Tinggi trigger `h-9`, konten `bg-popover border-border rounded-lg shadow-sm`.
- **`Combobox` (Popover + Searchable List)**: Wajib dipakai untuk daftar panjang (> 10 opsi) seperti *Pilih Produk*, *Supplier*, atau *Akun Kas*. Mendukung pencarian keyboard langsung tanpa harus menggulir ratusan baris.
- **Kapan TIDAK boleh digunakan**: Jangan memakai `Select` untuk pilihan biner Ya/Tidak (gunakan `Switch` atau `Checkbox`) atau filter 2–4 status utama yang lebih cepat diakses dengan `Tabs` / chip filter.

### 2.4 `Dialog`, `AlertDialog`, & `Sheet` (`PROPOSED`)
- **`Dialog`**: Untuk form tambah/edit ringkas (mis. *Tambah Kategori*, *Edit Satuan*, *Atur Harga Satuan*) agar konteks halaman tabel di belakang tidak hilang. Lebar: `max-w-md` (`448px`) atau `max-w-lg` (`512px`), padding `p-5`.
- **`AlertDialog`**: Wajib untuk aksi destruktif atau tidak dapat dibatalkan (mis. *Batalkan/Void Penjualan*, *Hapus Produk*, *Nonaktifkan Akun*). Tombol konfirmasi memakai varian `destructive` dan fokus awal diarahkan ke tombol *Batal* untuk mencegah ketidaksengajaan.
- **`Sheet` (Side Drawer)**: Untuk detail transaksi panjang (*Detail Penjualan*, *Rincian Pengeluaran*, *Filter Lanjutan*), atau menu navigasi mobile (`< lg`). Lebar desktop `w-[420px]`–`w-[480px]`.
- **Kapan TIDAK boleh digunakan**: Jangan membuka `Dialog` di atas `Dialog` lain (*nested modal*). Jangan memakai modal untuk notifikasi sukses/error sederhana (mengacu pada konflik `error-states.png`, gunakan `Toast` atau inline `Alert`).

### 2.5 `DropdownMenu` & `Popover` (`PROPOSED`)
- **`DropdownMenu`**: Untuk menu aksi baris tabel (`...`), menu pengguna, atau opsi ekspor (`CSV`, `PDF`). Item minimum tinggi `h-8`, radius `rounded-md`, ikon `size-4 text-muted-foreground`.
- **`Popover`**: Untuk *Date Range Picker* (filter tanggal dashboard/laporan) dan pengaturan kolom tabel (seperti referensi Linear `table-toolbar.png`).

### 2.6 `Table` / `DataTable` (`PROPOSED`)
Tulang punggung modul backoffice (Produk, Persediaan, Kartu Stok, Pembelian, Histori Penjualan, Pengeluaran, Laporan):
- **Anatomi**:
  1. *Toolbar* (opsional): Search input kiri + Filter chips/select + Aksi kanan (*Ekspor*, *Tambah*).
  2. *Table Container*: `rounded-lg border border-border bg-background overflow-x-auto`.
  3. *Header (`<thead>`)*: `bg-surface-subtle border-b border-border`, teks `text-xs font-medium text-muted-foreground`, tinggi `36px`.
  4. *Row (`<tbody> tr`)*: Tinggi padat `40px`–`44px`, border bawah `border-b border-border last:border-b-0`, hover `hover:bg-muted/60`.
  5. *Pagination Footer*: Menampilkan rentang data (`Menampilkan 1–20 dari 219 data`) di kiri dan tombol `Sebelumnya` / `Berikutnya` di kanan (seperti referensi Stripe `transactions.png`).
- **Kapan TIDAK boleh digunakan**: Jangan mengubah data tabular menjadi daftar card pada layar desktop.

### 2.7 `Sidebar` & `Topbar` (`PROPOSED`)
- **`Sidebar`**: Lebar `240px` (`bg-surface-subtle border-r border-border`), berisi logo/nama bisnis di atas, kelompok menu terstruktur (*Operasional*: Kasir, Dashboard; *Inventori*: Produk, Persediaan, Pembelian; *Keuangan*: Pengeluaran, Mitra & Akun, Laporan; *Sistem*: Pengguna), dan item aktif memakai `bg-primary-subtle text-primary-text font-medium`.
- **`Topbar`**: Tinggi `52px`, berisi toggle sidebar (mobile/tablet), breadcrumb, pemilih *Lokasi Aktif*, dan menu pengguna.

### 2.8 `Badge` (Status) (`PROPOSED`)
- **Anatomi**: Pill kompak `inline-flex items-center gap-1 rounded-sm px-2 py-0.5 text-xs font-medium`.
- **Varian Semantik**:
  - `success`: `bg-success-subtle text-success-text` (Lunas, Aktif, Stok Aman).
  - `warning`: `bg-warning-subtle text-warning-text` (Stok Menipis, Menunggu Verifikasi).
  - `destructive`: `bg-destructive-subtle text-destructive-text` (Habis, Dibatalkan/Void, Selisih Minus).
  - `info`: `bg-info-subtle text-info-text` (Draf, Parsial).
  - `neutral`: `bg-muted text-text-secondary` (Nonaktif, Arsip).
- **Kapan TIDAK boleh digunakan**: Jangan memakai `Badge` untuk menampilkan angka metrik dekoratif atau label kategori yang tidak bermakna status.

### 2.9 `Toast` & `Alert` (`PROPOSED`)
- **`Toast`**: Notifikasi non-blokir di pojok kanan bawah (`bottom-4 right-4`) untuk umpan balik aksi cepat (*"Produk berhasil disimpan"*, *"Stok diperbarui"*). Hilang otomatis dalam 4 detik (kecuali `destructive` yang memberi tombol tutup).
- **`Alert` (Inline Banner)**: Untuk peringatan kontekstual di dalam halaman/form (mis. *"Total alokasi pembayaran belum sama dengan total belanja"* pada layar POS, atau pratinjau error import CSV).

### 2.10 `Tabs` & `MetricStrip` (`PROPOSED`)
- **`Tabs`**: Mendukung varian *underline* (gaya Stripe untuk sub-navigasi halaman seperti *Semua / Lunas / Void*) dan varian *segmented* (`bg-muted p-1 rounded-md`) untuk pengalih tampilan ringkas.
- **`MetricStrip`**: Menggantikan deretan kartu KPI terpisah pada halaman transaksi/persediaan. Satu container `rounded-lg border border-border bg-background grid divide-y sm:divide-y-0 sm:divide-x divide-border`, menampilkan label (`text-xs text-muted-foreground`) dan angka (`text-lg font-semibold tabular-nums`).

---

## 3. Komponen Khusus POS(TC) (`PROPOSED`)

### 3.1 `PosCatalogList` (Pengganti Card Bergambar)
- **Alasan**: Referensi `product-selection.png` menampilkan card makanan bergambar besar; untuk grosir dengan ratusan/ribuan SKU dan multi-satuan (*pcs, pak, dus*), tampilan list/grid teks padat jauh lebih cepat dipindai.
- **Anatomi per Item**: Nama produk (`text-sm font-medium`), SKU (`font-mono text-xs text-muted-foreground`), badge satuan (`dus` / `pcs` + faktor konversi), stok tersedia, dan harga jual rata kanan (`tabular-nums font-semibold`).

### 3.2 `QuantityStepper`
- **Anatomi**: Tombol `-` (`size-8` atau `size-9`) + input angka tengah (`w-14 text-center tabular-nums`) + tombol `+`.
- **Aturan Grosir**: Input tengah **wajib** bisa diketik langsung (bukan hanya klik `+`/`-`), karena pelanggan grosir sering membeli `50` atau `120` unit sekaligus. Mendukung desimal jika `allows_decimal: true`.

### 3.3 `PaymentAllocationRow` & `CashNumpad`
- **Anatomi**: Mendukung multi-metode pembayaran manual-only (`PRD_Stok_Grosir_v1.2.md`), terdiri dari: Pilih Metode Pembayaran, Pilih Akun Kas/Bank, Input Nominal Alokasi, dan (khusus tunai `is_cash`) Input Uang Diterima + kalkulasi otomatis Kembalian (`text-display-pos text-success-text`).
- **`CashNumpad`** (opsional untuk layar sentuh kasir): Grid 3×4 tombol `0–9`, `.` / `000`, `Backspace` dengan tinggi tombol `44px–48px` (`pos-touch`).

### 3.4 `ReceiptView` (`sales/Receipt.tsx`)
- **Anatomi**: Container putih bersih `max-w-[360px]` untuk pratinjau struk 80mm, menggunakan `--font-mono` untuk kolom item, qty, harga, subtotal, metode bayar, dan kembalian. **Dilarang** menggunakan emoji/konfeti (konflik dari `receipt.png` referensi).
