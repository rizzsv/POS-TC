# Color Palette — Design System POS(TC) Stok Grosir

Dokumen ini mendefinisikan sistem warna resmi untuk **POS(TC) — Stok Grosir** (mode operasional utama **Light-first**, dengan dukungan **Dark Mode** opsional yang selaras). Seluruh nilai warna disusun untuk keterbacaan tinggi, kepadatan informasi operasional ritel grosir, dan kepatuhan **WCAG 2.2 AA**.

---

## 1. Status Audit Aktual & Resolusi Konflik Referensi

### 1.1 Fakta Aktual Proyek
Berdasarkan inspeksi `resources/css/app.css` dan `components.json`:
- Proyek menggunakan **Tailwind CSS v4** (`@theme inline`) dan **shadcn/ui** (`style: "new-york"`, `baseColor: "neutral"`, `cssVariables: true`).
- Token yang sudah ada di `:root`: `--background`, `--foreground`, `--card`, `--card-foreground`, `--popover`, `--popover-foreground`, `--primary` (`oklch(0.205 0 0)`), `--primary-foreground`, `--secondary`, `--secondary-foreground`, `--muted`, `--muted-foreground`, `--accent`, `--accent-foreground`, `--destructive` (`oklch(0.577 0.245 27.325)`), `--destructive-foreground`, `--border`, `--input`, `--ring`.
- Dark mode saat ini didefinisikan melalui `@media (prefers-color-scheme: dark)`.
- **Belum ada** token warna brand/aksi non-netral maupun token semantik `success`, `warning`, dan `info`.

### 1.2 Observasi & Konflik Referensi Visual

| Aspek | Observasi Referensi | Konflik | Keputusan Desain (`PROPOSED`) |
|---|---|---|---|
| **Tema Utama** | Mercury, Stripe, Zoho (konten), `product-selection.png` memakai **Light Mode**; Linear & `paymentdetail.png` memakai **Dark Mode**. | Light-first vs Dark-first. | **Light-first sebagai default operasional** (keterbacaan optimal di kasir/gudang terang dan konsistensi pencetakan struk). Dark mode dipertahankan sebagai mode sekunder opsional via token. |
| **Warna Aksi Utama** | `app.css` aktual: Neutral hitam (`oklch(0.205 0 0)`). Stripe/Mercury: Indigo-Biru; Zoho: Biru; `product-selection.png`: Emerald; `paymentdetail.png`: Amber. | Aksen netral vs biru/indigo vs emerald vs amber. | **`#1D4ED8` (Cobalt Blue)** untuk aksi utama (`--primary`) agar tombol CTA (Bayar/Simpan) langsung teridentifikasi di tengah data tabel padat, tanpa kesan dekoratif. |
| **Sidebar** | Zoho & Linear memakai sidebar gelap; Mercury & Stripe memakai sidebar terang. | Sidebar gelap vs terang. | **Sidebar terang (`--bg-subtle` / `#F8FAFC`)** dengan border pemisah `1px` untuk menjaga kelelahan mata tetap rendah selama shift 8 jam. |

---

## 2. Prinsip Penggunaan Warna

1. **Warna bersifat fungsional, bukan dekoratif.** Warna hanya dipakai untuk membedakan hierarki aksi, status transaksi/stok, dan batas area kerja.
2. **Permukaan datar & hairline border.** Gunakan perbedaan luminance halus (`#FFFFFF` vs `#F8FAFC`) dan border `1px` daripada shadow tebal atau gradient.
3. **Dilarang**: gradient pada background/tombol, glassmorphism, glow, dan penggunaan warna semantik (hijau/merah/kuning) untuk elemen non-status.
4. **Satu sumber kebenaran token.** Komponen hanya boleh merujuk token CSS/Tailwind di bawah ini, bukan nilai hex mentah.

---

## 3. Palet Warna & Token Sistem

> **Catatan status:** Token yang sudah ada di `app.css` tetap mempertahankan nama variabel shadcn/ui untuk kompatibilitas mundur. Nilai hex/oklch baru serta token tambahan ditandai `PROPOSED`.

### 3.1 Warna Netral (Background, Surface, Border, Text)

| Token CSS | Nama Tailwind (`@theme`) | Nilai Light (`PROPOSED`) | Nilai Dark (`PROPOSED`) | Status | Penggunaan & Batasan |
|---|---|---|---|---|---|
| `--background` | `bg-background` | `#FFFFFF` (`oklch(1 0 0)`) | `#09090B` (`oklch(0.141 0.005 285.823)`) | Aktual (Light) / `PROPOSED` (Dark) | Kanvas utama halaman, panel keranjang POS, dan area tabel. |
| `--surface-subtle` | `bg-surface-subtle` | `#F8FAFC` (`oklch(0.984 0.003 247.858)`) | `#111114` (`oklch(0.178 0.006 285.885)`) | `PROPOSED` | Sidebar navigasi, header tabel, dan panel ringkasan sekunder. |
| `--card` | `bg-card` | `#FFFFFF` (`oklch(1 0 0)`) | `#111114` (`oklch(0.178 0.006 285.885)`) | Aktual (Light) / `PROPOSED` (Dark) | Surface container berbatas border (KPI ringkas, dialog, drawer). |
| `--popover` | `bg-popover` | `#FFFFFF` (`oklch(1 0 0)`) | `#18181B` (`oklch(0.21 0.006 285.885)`) | Aktual (Light) / `PROPOSED` (Dark) | Surface dropdown, combobox, tooltip, dan menu konteks. |
| `--muted` | `bg-muted` | `#F1F5F9` (`oklch(0.968 0.007 247.896)`) | `#18181B` (`oklch(0.21 0.006 285.885)`) | `PROPOSED` | Hover state baris tabel/item navigasi, skeleton, dan badge netral. |
| `--accent` | `bg-accent` | `#F1F5F9` (`oklch(0.968 0.007 247.896)`) | `#27272A` (`oklch(0.274 0.006 286.033)`) | `PROPOSED` | Surface item aktif/terpilih pada menu, dropdown, dan ghost button hover. |
| `--foreground` | `text-foreground` | `#0F172A` (`oklch(0.208 0.042 265.755)`) | `#FAFAFA` (`oklch(0.985 0 0)`) | `PROPOSED` | Teks utama, heading, nilai mata uang, dan SKU/nama produk. |
| `--text-secondary` | `text-secondary-ink` | `#475569` (`oklch(0.446 0.043 257.281)`) | `#D4D4D8` (`oklch(0.871 0.006 286.286)`) | `PROPOSED` | Teks deskripsi, label form, subjudul, dan teks isi tabel sekunder. |
| `--muted-foreground` | `text-muted-foreground` | `#64748B` (`oklch(0.554 0.046 257.417)`) | `#A1A1AA` (`oklch(0.705 0.015 286.067)`) | `PROPOSED` | Placeholder input, caption, timestamp, dan header kolom tabel. Jangan dipakai untuk teks kritis berukuran `< 12px`. |
| `--border` | `border-border` | `#E2E8F0` (`oklch(0.929 0.013 255.508)`) | `#27272A` (`oklch(0.274 0.006 286.033)`) | `PROPOSED` | Hairline divider antar-baris tabel, sidebar, dan kartu. |
| `--border-strong` | `border-strong` | `#94A3B8` (`oklch(0.704 0.04 256.788)`) | `#3F3F46` (`oklch(0.37 0.013 285.805)`) | `PROPOSED` | Border hover non-input dan pemisah grup data penting. |
| `--input` | `border-input` | `#7B8794` (`oklch(0.62 0.025 252)`) | `#52525B` (`oklch(0.442 0.017 285.786)`) | `PROPOSED` | Border kontrol interaktif (input, select, checkbox, radio). Memenuhi WCAG 1.4.11 (`>= 3.0:1`). |

### 3.2 Warna Utama & Aksi (Primary & Secondary Actions)

| Token CSS | Nama Tailwind | Nilai Light (`PROPOSED`) | Nilai Dark (`PROPOSED`) | Status | Penggunaan & Batasan |
|---|---|---|---|---|---|
| `--primary` | `bg-primary` | `#1D4ED8` (`oklch(0.488 0.217 264.052)`) | `#2563EB` (`oklch(0.546 0.245 262.881)`) | `PROPOSED` | Maksimal **1 tombol primary** per area aksi (mis. *Bayar*, *Simpan Produk*, *Terapkan*). |
| `--primary-hover` | `bg-primary-hover` | `#1E40AF` (`oklch(0.424 0.199 265.638)`) | `#1D4ED8` (`oklch(0.488 0.217 264.052)`) | `PROPOSED` | Hover/active state tombol primary. |
| `--primary-foreground` | `text-primary-foreground` | `#FFFFFF` | `#FFFFFF` | `PROPOSED` | Teks & ikon di atas `--primary`. |
| `--primary-subtle` | `bg-primary-subtle` | `#EFF6FF` (`oklch(0.97 0.014 254.604)`) | `#1E3A8A` (`oklch(0.379 0.146 265.522 / 35%)`) | `PROPOSED` | Highlight item aktif pada sidebar/tab/kategori terpilih dan selected row. |
| `--primary-text` | `text-primary-text` | `#1E40AF` | `#93C5FD` | `PROPOSED` | Teks tautan (*link*), teks item navigasi aktif, dan label badge informasi. |
| `--secondary` | `bg-secondary` | `#F1F5F9` | `#27272A` | `PROPOSED` | Tombol aksi sekunder non-destruktif (mis. *Batal*, *Ekspor*). |
| `--secondary-foreground` | `text-secondary-foreground` | `#0F172A` | `#FAFAFA` | `PROPOSED` | Teks di atas `--secondary`. |
| `--ring` | `ring-ring` | `#1D4ED8` | `#60A5FA` | `PROPOSED` | Focus ring (`focus-visible`) untuk seluruh elemen interaktif. |

### 3.3 Warna Semantik (Status, Validasi, Keuangan)

| Peran | Token Solid (`bg-*`) | Nilai Light (`PROPOSED`) | Token Subtle (`bg-*-subtle`) | Nilai Light Subtle (`PROPOSED`) | Token Teks (`text-*-text`) | Nilai Light Teks (`PROPOSED`) | Penggunaan di POS(TC) |
|---|---|---|---|---|---|---|---|
| **Success** | `--success` | `#15803D` | `--success-subtle` | `#F0FDF4` | `--success-text` | `#166534` | Transaksi lunas, stok aman, arus kas masuk positif, konfirmasi simpan berhasil. |
| **Warning** | `--warning` | `#B45309` | `--warning-subtle` | `#FFFBEB` | `--warning-text` | `#92400E` | Stok menipis (`quantity <= minimum_stock`), pembayaran menunggu verifikasi, peringatan validasi non-blokir. |
| **Destructive / Danger** | `--destructive` | `#DC2626` | `--destructive-subtle` | `#FEF2F2` | `--destructive-text` | `#991B1B` | Aksi hapus/batal transaksi (*void*), stok habis (`0`), saldo negatif/rugi, error validasi input. |
| **Info** | `--info` | `#0369A1` | `--info-subtle` | `#F0F9FF` | `--info-text` | `#075985` | Status draf/parsial, petunjuk sistem, banner informasi netral-informatif. |

> **Aturan Warna Keuangan & Stok:**
> - Nilai uang negatif atau selisih kurang bayar wajib memakai `--destructive-text` (`#991B1B`) atau `--destructive` (`#DC2626`) disertai tanda minus `-`.
> - Status badge **wajib** memakai kombinasi `--{status}-subtle` sebagai background dan `--{status}-text` sebagai teks/ikon agar tidak mendominasi layar tabel padat.
> - Jangan pernah mengandalkan warna saja untuk menyampaikan status; sertakan label teks atau ikon (WCAG 1.4.1).

---

## 4. Matriks Kontras WCAG 2.2 AA (Terhitung)

Seluruh pasangan warna dihitung menggunakan formula *relative luminance* WCAG 2.2:
- **Teks normal (< 18pt / < 14pt bold)**: minimum `4.5:1`.
- **Teks besar (>= 18pt atau >= 14pt bold) & Komponen UI / Border Input (SC 1.4.11)**: minimum `3.0:1`.

| Pasangan Foreground / Background | Kode Hex | Rasio Terhitung | Status WCAG 2.2 |
|---|---|---|---|
| `--foreground` on `--background` | `#0F172A` / `#FFFFFF` | **17.85 : 1** | AAA (Teks Normal) |
| `--foreground` on `--surface-subtle` | `#0F172A` / `#F8FAFC` | **17.06 : 1** | AAA (Teks Normal) |
| `--foreground` on `--muted` | `#0F172A` / `#F1F5F9` | **16.30 : 1** | AAA (Teks Normal) |
| `--text-secondary` on `--background` | `#475569` / `#FFFFFF` | **7.58 : 1** | AAA (Teks Normal) |
| `--text-secondary` on `--surface-subtle` | `#475569` / `#F8FAFC` | **7.24 : 1** | AAA (Teks Normal) |
| `--muted-foreground` on `--background` | `#64748B` / `#FFFFFF` | **4.76 : 1** | AA (Teks Normal) |
| `--muted-foreground` on `--surface-subtle` | `#64748B` / `#F8FAFC` | **4.55 : 1** | AA (Teks Normal) |
| `--primary-foreground` on `--primary` | `#FFFFFF` / `#1D4ED8` | **6.70 : 1** | AA+ (Teks Normal) |
| `--primary-foreground` on `--primary-hover` | `#FFFFFF` / `#1E40AF` | **8.72 : 1** | AAA (Teks Normal) |
| `--primary-text` on `--primary-subtle` | `#1E40AF` / `#EFF6FF` | **8.01 : 1** | AAA (Teks Normal) |
| `#FFFFFF` on `--success` | `#FFFFFF` / `#15803D` | **5.02 : 1** | AA (Teks Normal) |
| `--success-text` on `--success-subtle` | `#166534` / `#F0FDF4` | **6.81 : 1** | AA+ (Teks Normal) |
| `#FFFFFF` on `--warning` | `#FFFFFF` / `#B45309` | **5.02 : 1** | AA (Teks Normal) |
| `--warning-text` on `--warning-subtle` | `#92400E` / `#FFFBEB` | **6.84 : 1** | AA+ (Teks Normal) |
| `#FFFFFF` on `--destructive` | `#FFFFFF` / `#DC2626` | **4.83 : 1** | AA (Teks Normal) |
| `--destructive-text` on `--destructive-subtle` | `#991B1B` / `#FEF2F2` | **7.60 : 1** | AAA (Teks Normal) |
| `#FFFFFF` on `--info` | `#FFFFFF` / `#0369A1` | **5.93 : 1** | AA+ (Teks Normal) |
| `--info-text` on `--info-subtle` | `#075985` / `#F0F9FF` | **7.09 : 1** | AAA (Teks Normal) |
| `--input` (border) on `--background` | `#7B8794` / `#FFFFFF` | **3.66 : 1** | AA UI (SC 1.4.11) |
| `--input` (border) on `--surface-subtle` | `#7B8794` / `#F8FAFC` | **3.50 : 1** | AA UI (SC 1.4.11) |
| Dark: `--foreground` on `--background` | `#FAFAFA` / `#09090B` | **19.06 : 1** | AAA (Teks Normal) |
| Dark: `--muted-foreground` on `--background` | `#A1A1AA` / `#09090B` | **7.76 : 1** | AAA (Teks Normal) |
| Dark: `--primary-foreground` on `--primary` | `#FFFFFF` / `#2563EB` | **5.17 : 1** | AA (Teks Normal) |
