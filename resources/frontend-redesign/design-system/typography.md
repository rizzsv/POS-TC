# Typography — Design System POS(TC) Stok Grosir

Dokumen ini menetapkan sistem tipografi untuk **POS(TC) — Stok Grosir** agar hierarki informasi jelas, angka keuangan sejajar presisi, dan antarmuka tetap terbaca cepat pada kepadatan data tinggi.

---

## 1. Status Audit Aktual & Resolusi Konflik

### 1.1 Fakta Aktual Proyek
- `resources/css/app.css` mendefinisikan `--font-sans: 'Instrument Sans', ui-sans-serif, system-ui, sans-serif, ...`.
- `resources/views/app.blade.php` **belum memuat** stylesheet atau file font untuk `Instrument Sans`; pada perangkat tanpa font tersebut terinstal, browser otomatis menggunakan fallback sistem (`Segoe UI` di Windows, `San Francisco` di macOS).
- Skala yang sudah dipakai di halaman (`dashboard/Index.tsx`, `products/Index.tsx`, `sales/Index.tsx`, `button.tsx`):
  - Judul halaman (`<h1>`): `text-2xl font-semibold tracking-tight` (`24px`).
  - Nilai KPI: `text-lg font-semibold tabular-nums` (`18px`).
  - Body, input, tombol standar, tabel: `text-sm` (`14px`).
  - Label kecil, hint, tombol `xs`: `text-xs` (`12px`).
- Format angka di `formatDecimal`: pemisah ribuan titik (`.`), pemisah desimal koma (`,`), menggunakan kelas `tabular-nums`.

### 1.2 Observasi Referensi & Keputusan (`PROPOSED`)
- **Stripe & Linear** memakai sans-serif bersih untuk teks UI dan **monospace** untuk ID transaksi (`pi_3NuF...`) serta kode teknis.
- **Mercury** memakai angka besar dengan `tabular-nums` dan berat *semibold* untuk saldo utama.
- **Konflik**: Mercury menampilkan angka desimal dengan gaya *superscript* (`.27`), sedangkan Stripe & `paymentdetail.png` menampilkan desimal sejajar inline (`2,702.50`). **Keputusan (`PROPOSED`)**: Gunakan desimal sejajar inline dengan `tabular-nums` (format Indonesia: `Rp 1.250.000` tanpa `,00` kecuali satuan/kuantitas desimal) agar pemindaian kolom harga grosir di tabel tetap lurus vertikal.

---

## 2. Font Family & Fallback

| Token CSS | Nilai | Status | Penggunaan |
|---|---|---|---|
| `--font-sans` | `'Instrument Sans', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif` | Aktual (`app.css`) | Seluruh teks UI, navigasi, heading, label form, isi tabel, dan tombol. |
| `--font-mono` | `'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace` | `PROPOSED` | SKU produk, nomor dokumen/faktur, kode akun, shortcut keyboard (`Kbd`), dan pratinjau struk kasir. |

> **Catatan Infrastruktur (`PROPOSED`):** Karena POS sering beroperasi di jaringan lokal toko yang tidak selalu stabil, aset font `Instrument Sans` disarankan di-bundle secara lokal (via Vite/aset WOFF2 lokal) alih-alih CDN eksternal, sehingga tidak terjadi *layout shift* (FOUT/FOIT) saat offline.

---

## 3. Type Scale Resmi

Seluruh ukuran mengacu pada root font-size default browser `16px` (`1rem = 16px`).

| Token / Kelas Tailwind | Ukuran | Line Height | Weight | Letter Spacing | Status | Peran & Penggunaan |
|---|---|---|---|---|---|---|
| `text-display-pos` (`text-[1.75rem]`) | `28px` (`1.75rem`) | `1.15` (`32px`) | `700` (`font-bold`) | `-0.025em` | `PROPOSED` | **Total Bayar & Kembalian** di layar kasir POS (`sales/Index.tsx`) dan struk. Wajib `tabular-nums`. |
| `text-2xl` | `24px` (`1.5rem`) | `1.25` (`30px`) | `600` (`font-semibold`) | `-0.02em` (`tracking-tight`) | Aktual | **Page Title (`<h1>`)** — satu per halaman (mis. *Kasir*, *Produk*, *Dashboard*). |
| `text-lg` | `18px` (`1.125rem`) | `1.35` (`24px`) | `600` (`font-semibold`) | `-0.015em` | Aktual | **Section Title (`<h2>`)** dan **Nilai KPI Dashboard**. |
| `text-base` | `16px` (`1rem`) | `1.5` (`24px`) | `600` (`font-semibold`) | `-0.01em` | `PROPOSED` | **Card / Dialog / Drawer Title (`<h3>`)** dan total subtotal keranjang. |
| `text-sm` | `14px` (`0.875rem`) | `1.43` (`20px`) | `400` / `500` | `0em` | Aktual | **Body Default**: isi tabel, nilai input, tombol standar (`default`/`sm`), item sidebar, nama produk di katalog. |
| `text-[13px]` | `13px` (`0.8125rem`) | `1.38` (`18px`) | `500` (`font-medium`) | `0em` | `PROPOSED` | **Form Label** dan **Dense Table Cell** pada tabel transaksi berkolom banyak. |
| `text-xs` | `12px` (`0.75rem`) | `1.33` (`16px`) | `400` / `500` | `0.01em` | Aktual | **Table Header (`<th>`)**, helper text, pesan error inline, badge status, timestamp, tombol `xs`. |
| `text-[11px]` | `11px` (`0.6875rem`) | `1.27` (`14px`) | `500` (`font-medium`) | `0.02em` | `PROPOSED` | **Micro Label / Kbd Shortcut / Group Header Sidebar** (mis. `OPERASIONAL`, `MASTER DATA`, `F2`). |

> **Batas Minimum:** Jangan gunakan ukuran teks di bawah `11px`. Teks di bawah `12px` tidak boleh memakai `--muted-foreground` jika memuat informasi operasional kritis; gunakan `--text-secondary` (`7.58:1`).

---

## 4. Aturan Penggunaan Spesifik

### 4.1 Angka, Mata Uang, dan Data Tabel
1. **Wajib `tabular-nums`** (`font-variant-numeric: tabular-nums`) pada seluruh kolom harga, stok, kuantitas, persentase, total, nomor faktur, dan tanggal/jam.
2. **Perataan (Alignment):**
   - Teks (nama produk, kategori, pelanggan, status): **rata kiri** (`text-left`).
   - Angka kuantitas, harga satuan, subtotal, HPP, nominal kas: **rata kanan** (`text-right`), termasuk header kolomnya (`<th>`).
   - Kode SKU / Nomor Dokumen: rata kiri dengan `--font-mono` (`font-mono`).
3. **Format Indonesia (sesuai implementasi aktual `formatDecimal`):**
   - Pemisah ribuan: titik (`.`), pemisah desimal: koma (`,`), contoh: `Rp 1.250.000`, stok `12,50 kg`.
   - Nilai negatif menggunakan tanda minus di depan simbol atau angka tanpa spasi berlebih (`-Rp 50.000`), berwarna `--destructive-text`.

### 4.2 Konteks POS (Kasir) vs Backoffice
- **POS (Kasir):** Mengutamakan pemindaian jarak lengan (~60–70 cm). Nama item keranjang minimal `14px` (`font-medium`), harga satuan `13px`–`14px`, dan **Total Bayar** wajib `28px` (`font-bold tabular-nums`).
- **Backoffice (Master Data, Pembelian, Laporan, Kartu Stok):** Mengutamakan kepadatan tabel. Header tabel memakai `12px` `font-medium` `--muted-foreground` (tanpa *all-caps* berlebihan; gunakan *Sentence case* atau *Title Case* agar mudah dibaca dalam Bahasa Indonesia).
- **Bahasa UI (Indonesia):** Label form dan pesan validasi harus ringkas (maksimal 2–4 kata untuk label, 1 kalimat singkat untuk helper/error) agar tidak membungkus ke 2 baris pada grid form padat.
