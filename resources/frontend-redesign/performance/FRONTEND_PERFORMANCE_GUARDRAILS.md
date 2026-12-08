# Frontend Performance Guardrails — POS(TC) Stok Grosir

Dokumen ini menetapkan standar, batasan teknis, dan kriteria penerimaan performa frontend untuk **POS(TC) — Sistem Manajemen Stok dan Kasir Grosir** pada stack **Laravel Modular Monolith + React 19 + TypeScript + Inertia.js + Tailwind CSS v4 + shadcn/ui**.

---

## 1. Purpose and Scope
- **Tujuan**: Menjamin antarmuka POS dan backoffice tetap responsif, ringan, dan bebas regresi saat skala data bertambah (hingga ribuan SKU dan transaksi harian).
- **Cakupan**: Seluruh kode frontend di `resources/js/` dan `resources/css/`, konfigurasi asset `vite.config.ts` / `resources/views/app.blade.php`, serta interaksi Inertia.js antara browser dan backend Laravel.
- **Sasaran Pengguna Dokumen**: Seluruh Frontend Engineer, Full-Stack Engineer, dan QA yang mengerjakan fitur atau perbaikan UI pada POS(TC).
- **Hierarki Acuan**: `DEV_HANDBOOK_Stok_Grosir_v2.0.html` / `DEV_HANDBOOK.md` memegang otoritas tertinggi (stack Laravel + React + Inertia.js, RBAC, layout desktop-first). Angka target kapasitas di PRD v1.2 §19.1 diperlakukan sebagai `PRD PROPOSED TARGET` (bukan SLA resmi maupun baseline aktual).

---

## 2. Performance Principles
1. **Respons cepat terhadap interaksi**: Input kasir (pencarian SKU, ubah kuantitas keranjang, kalkulasi kembalian) harus terasa instan tanpa jeda *main-thread*.
2. **Rendering efisien**: Hindari re-render pohon komponen penuh ketika hanya satu baris keranjang atau satu field form yang berubah.
3. **Bundle dan asset terkendali**: Muat hanya JavaScript, CSS, dan aset yang dibutuhkan oleh rute aktif.
4. **Network request efisien**: Manfaatkan Inertia partial reloads (`only`), pagination server-side, dan hindari request berulang tanpa alasan.
5. **Akurasi data di atas kecepatan semu**: Jangan pernah memalsukan keberhasilan checkout (*optimistic success*) sebelum backend mengonfirmasi transaksi atomik dan idempotency.
6. **Aksesibilitas tidak boleh dikorbankan**: Optimasi DOM/rendering tidak boleh menghapus `focus-visible`, semantic HTML, `aria-*`, atau dukungan `prefers-reduced-motion`.
7. **Business logic tidak boleh diubah**: Guardrails ini tidak boleh mengubah aturan HPP moving weighted average, alokasi pembayaran manual, atau pembatasan RBAC.

---

## 3. Performance Metrics

| Metrik | Kategori | Definisi & Cara Pengukuran | Relevansi di POS(TC) |
|---|---|---|---|
| **LCP** (*Largest Contentful Paint*) | Frontend Rendering | Waktu hingga elemen visual terbesar di viewport tampil (`PerformanceObserver` / Chrome Trace). | Menentukan seberapa cepat kasir atau admin melihat layar kerja setelah login atau navigasi penuh. |
| **INP** (*Interaction to Next Paint*) | Frontend Interactivity | Latensi dari input pengguna (klik/ketik) hingga frame visual berikutnya tergambar (field/RUM atau trace interaksi nyata). | Kritis untuk pengetikan SKU, klik tambah keranjang, dan ubah kuantitas grosir. |
| **CLS** (*Cumulative Layout Shift*) | Visual Stability | Akumulasi pergeseran layout tak terduga selama siklus hidup halaman (`0` = stabil). | Mencegah kasir salah klik tombol (*mis. Bayar vs Hapus*) akibat elemen bergeser saat loading. |
| **FCP** (*First Contentful Paint*) | Frontend Rendering | Waktu hingga piksel teks/elemen pertama muncul (`paint` timing API). | Memberi umpan balik awal bahwa aplikasi merespons. |
| **TTFB** (*Time to First Byte*) | Backend / Network | Waktu dari permintaan HTTP hingga byte pertama respons HTML/JSON diterima (`navigation` timing). | Dipengaruhi oleh query Laravel/PostgreSQL/Redis dan Docker/Nginx; **bukan** metrik rendering React. |
| **TBT** (*Total Blocking Time*) | Lab Main-Thread Proxy | Total waktu main-thread terblokir `> 50ms` antara FCP dan TTI (Lighthouse). | Proxy lab untuk risiko INP buruk akibat evaluasi bundle JS besar atau render sinkron berat. |
| **JS / CSS / Asset Size** | Build Output | Ukuran raw, gzip, dan brotli hasil `vite build` di `public/build/assets/`. | Mengontrol waktu parse/compile JS dan transfer jaringan lokal toko. |
| **API / Inertia Request Duration** | Network & Server | Durasi XHR/fetch Inertia (`router.get`/`post`) dari request dikirim hingga respons diterima. | Mengukur performa endpoint pencarian, filter tabel, dashboard, dan posting checkout. |
| **Interaction Latency (Local)** | Frontend Runtime | Waktu eksekusi state update lokal React (mis. `addToCart`, `updateQty`). | Menjaga kalkulasi subtotal & kembalian di layar POS tetap di bawah ambang persepsi manusia. |

---

## 4. Core Web Vitals

Mengacu pada standar resmi Google Web Vitals (dengan catatan hasil lab dan field harus dibaca sesuai kondisi jaringan, CPU, dan data aktual — **bukan** hasil aktual aplikasi):

| Metrik | Good | Needs Improvement | Poor | Catatan Konteks POS(TC) |
|---|---|---|---|---|
| **LCP** | `<= 2,5 detik` | `2,5 – 4,0 detik` | `> 4,0 detik` | Diukur pada cold load dan warm navigation dengan data realistis. |
| **INP** | `<= 200 ms` | `200 – 500 ms` | `> 500 ms` | Tidak boleh disamakan dengan TBT lab; harus diukur dari interaksi nyata. |
| **CLS** | `<= 0,1` | `0,1 – 0,25` | `> 0,25` | Target internal POS(TC): `<= 0,05` (`PROPOSED`) agar tombol kasir tidak bergeser. |

---

## 5. JavaScript and Bundle Rules
1. **Route-Level Code Splitting (`PROPOSED`)**:
   - Kondisi aktual di `resources/js/app.tsx` L7–9 memakai `import.meta.glob('./pages/**/*.tsx', { eager: true })`, yang menggabungkan seluruh 24 halaman ke dalam **satu chunk** (`app-CJPrO4tW.js`, `544,8 KiB` raw / `146,7 KiB` gzip).
   - Standar baru: Setiap penambahan halaman baru atau refactor build dianjurkan mengevaluasi *lazy page resolution* (`eager: false` / dynamic import) dan *manualChunks* untuk vendor stabil (`react`, `react-dom`, `@inertiajs/react`) apabila total JS awal melewati budget.
2. **Disiplin Dependency**:
   - Dilarang menambah library baru (seperti moment.js, lodash penuh, atau library chart berat) tanpa audit ukuran gzip dan alasan kebutuhan yang tidak bisa dipenuhi oleh utilitas native/yang sudah ada (`lucide-react`, `radix-ui`, `cva`, `clsx`, `tailwind-merge`).
   - Impor ikon hanya secara *named import* (`import { Search } from 'lucide-react'`) agar *tree-shaking* Vite berjalan optimal.
3. **Budget Bundle (`PROPOSED` — berdasarkan baseline aktual `544,8 KiB` raw JS / `52,3 KiB` raw CSS)**:
   - **Initial JS entry (compressed gzip)**: Target `<= 160 KiB` (`PROPOSED`) selama eager bundling masih aktif, dan `<= 110 KiB` (`PROPOSED`) setelah code splitting per halaman diterapkan.
   - **CSS output (compressed gzip)**: Target `<= 20 KiB` (`PROPOSED`; aktual `9,34 KiB` gzip).

---

## 6. React Rendering Rules
1. **State Locality**: Simpan state input form, pencarian lokal, dan modal di komponen terdekat yang membutuhkannya. Jangan mengangkat state `search` input ke root layout sehingga memicu re-render seluruh halaman pada setiap ketikan.
2. **List Rendering & Stable Keys**:
   - Seluruh daftar produk, baris keranjang, dan baris tabel wajib memakai ID unik stabil (`product_unit_id`, `id`), **bukan** index array (catatan: `sales/Receipt.tsx` L106 dan beberapa tabel lain masih memakai `key={index}` pada list statis; untuk list dinamis/editable seperti keranjang wajib memakai ID unik).
3. **Memoization Terukur**:
   - Gunakan `useMemo` / `useCallback` / `React.memo` hanya ketika terbukti mencegah kalkulasi berat atau re-render daftar besar (mis. `byId` Map dan `filtered` di `sales/Index.tsx`). Hindari membungkus komponen sederhana secara membabi buta (*premature optimization*).
4. **Hindari Perhitungan Berat di Render**: Pemformatan ribuan baris atau pengurutan array besar harus dilakukan di backend (PostgreSQL) atau di-memoize, bukan dijalankan ulang pada setiap ketikan input yang tidak terkait.

---

## 7. Data Fetching and Network
1. **Inertia Partial Reloads**: Saat memperbarui filter, pagination, atau status tabel pada halaman yang sama, gunakan `router.get(..., { preserveState: true, replace: true, only: ['products', 'filters'] })` agar backend tidak mengirim ulang prop statis besar (seperti daftar lokasi/satuan/akun) yang tidak berubah.
2. **Pagination Wajib**: Daftar transaksi, histori penjualan, produk, kartu stok, dan laporan wajib dipaginasi di sisi server (Laravel `paginate()`). Dilarang mengirim seluruh 20.000 SKU ke browser dalam satu payload Inertia.
3. **Debouncing Pencarian**: Pencarian server-side yang memicu request otomatis wajib menggunakan debounce `250ms–350ms` (`PROPOSED`) dan membatalkan request sebelumnya (via Inertia `cancelToken` / `AbortController`).
4. **Integritas Cache Frontend**:
   - **DILARANG** menjadikan cache/state frontend (localStorage, memory cache, React state) sebagai sumber resmi saldo stok, HPP, piutang, atau total transaksi. Nilai resmi selalu berasal dari server saat transaksi diposting.

---

## 8. POS Performance Rules (`sales/Index.tsx`)
1. **Pencarian Produk**:
   - Pencarian lokal di memori hanya layak jika jumlah `catalog` pada terminal kasir kecil; untuk target kapasitas PRD `20.000 SKU` (`PRD PROPOSED TARGET`), pencarian katalog **wajib** beralih ke endpoint pencarian server-side terindeks atau *on-demand lookup* (`PRD PROPOSED TARGET`: P95 `<= 1 detik`).
2. **Perubahan Kuantitas & Kalkulasi Tampilan**:
   - Tambah item, ubah qty, dan hitung preview subtotal/kembalian di keranjang harus selesai secara lokal di bawah `200 ms` (`PRD PROPOSED TARGET`).
3. **Checkout, Idempotency & Anti-Double Submit**:
   - Tombol checkout **wajib** dinonaktifkan saat `processing === true` sambil menampilkan indikator loading.
   - Mekanisme `idempotency_key` aktual (`sales/Index.tsx` L60, L90, L254) **wajib dipertahankan** tanpa perubahan logika.
   - **Dilarang** menampilkan struk sukses atau mengosongkan keranjang sebelum respons sukses (`onSuccess`) diterima dari backend Laravel (`PRD PROPOSED TARGET`: P95 `<= 2 detik` di luar cetak/layanan eksternal).
4. **Timeout & Kegagalan Jaringan**:
   - Jika request checkout timeout atau jaringan terputus, tampilkan pesan error eksplisit dengan tombol *Coba Lagi* yang **mempertahankan `idempotency_key` yang sama** sehingga backend mencegah transaksi ganda jika percobaan pertama sebenarnya sudah masuk.

---

## 9. Tables and Large Data
1. **Pagination & Server-Side Filtering**: Seluruh tabel backoffice (*Produk*, *Kartu Stok*, *Histori Penjualan*, *Pengeluaran*, *Laporan*) wajib memproses filter, sorting, dan pagination di PostgreSQL.
2. **Batas DOM Baris Tabel**: Jumlah baris yang dirender per halaman tabel disarankan `20–50 baris` (`PROPOSED`). Di atas `100 baris` dalam satu tampilan tanpa pagination, evaluasi dampak DOM nodes.
3. **Virtualization**: *Windowing/virtualization* hanya boleh dipertimbangkan apabila terdapat kebutuhan terukur merender `> 200` baris interaktif sekaligus (mis. pratinjau import massal) dan terbukti menyebabkan frame drop.

---

## 10. Dashboard and Reports
1. **KPI Dashboard (`dashboard/Index.tsx`)**:
   - Pengambilan data KPI periode berjalan harus mengandalkan agregasi terindeks/cache backend (`PRD PROPOSED TARGET`: P95 `<= 5 detik`), bukan mengunduh seluruh baris transaksi mentah lalu menjumlahkannya di React.
2. **Laporan Besar & Export**:
   - Laporan periode panjang atau ekspor massal (CSV/PDF) harus diproses secara **asynchronous** (`export_jobs` pada `DEV_HANDBOOK.md` FT-18/FT-21; `PRD PROPOSED TARGET`).
   - Jika dashboard atau laporan menampilkan data hasil cache, UI wajib menampilkan timestamp pembaruan terakhir (`"Diperbarui pada ..."`). Data checkout POS **tidak boleh** membaca cache laporan.

---

## 11. Images, Fonts, and Assets
1. **Gambar**: POS(TC) mengutamakan efisiensi teks/SKU tanpa gambar produk dekoratif. Jika ada lampiran bukti pembayaran atau logo toko, batasi ukuran file, gunakan format modern (WebP/PNG terkompresi), dan terapkan `loading="lazy"` di luar *above-the-fold*.
2. **Font**:
   - `resources/css/app.css` merujuk `'Instrument Sans'`, namun `app.blade.php` belum memuat aset font tersebut. Jika font ditambahkan, **wajib** di-bundle lokal (WOFF2) dengan `font-display: swap` agar tidak memblokir FCP dan tetap berfungsi saat jaringan internet toko lambat/putus.
3. **Ikon**: Gunakan `lucide-react` secara selektif (tree-shakeable). Dilarang memuat library ikon kedua (FontAwesome, Heroicons, dll.) atau menggunakan emoji sebagai ikon.
4. **HTTP Caching**: Aset hasil Vite build (`public/build/assets/*` yang memiliki hash konten) wajib disajikan oleh Nginx dengan header `Cache-Control: public, max-age=31536000, immutable` (`PROPOSED` — saat ini terdeteksi belum aktif pada audit lokal).

---

## 12. Accessibility and Performance
- Optimasi performa (seperti *lazy loading*, *skeleton*, atau *debounce*) **tidak boleh**:
  - Menghilangkan `focus-visible` ring atau memutus urutan `Tab`.
  - Mengganti elemen `<button>` / `<a>` semantik dengan `<div>` onClick.
  - Menghapus `aria-live` / `aria-invalid` / label form.
  - Menjalankan animasi berat yang mengabaikan `@media (prefers-reduced-motion: reduce)`.

---

## 13. Monitoring and Regression
1. **Sebelum & Sesudah Perubahan**: Setiap PR yang menambah dependency frontend, mengubah `app.tsx`, atau menambah komponen tabel/POS kompleks wajib membandingkan output `vite build` (ukuran raw & gzip).
2. **Audit Berkala**: Jalankan Chrome DevTools Performance Trace & Lighthouse pada mode production build (`vite build`, `APP_DEBUG=false`) setelah perubahan mayor layout/App Shell.
3. **Pelaporan Regresi**: Jika ukuran JS gzip naik `> 10%` dalam satu perubahan atau LCP/TBT memburuk signifikan, catat penyebab chunk/dependency sebelum merge.

---

## 14. Performance Acceptance Criteria

| Metrik | Target | Kondisi Pengujian | Metode Pengukuran | Status | Sumber Keputusan |
|---|---|---|---|---|---|
| **JS Entry Bundle (gzip)** | `<= 160 KiB` (saat ini) / `<= 110 KiB` (split) | Production `vite build` | `vite build` + `gzip -9` | `PROPOSED` | Guardrails §5 (berbasis baseline `146,7 KiB`) |
| **CSS Bundle (gzip)** | `<= 20 KiB` | Production `vite build` | `vite build` + `gzip -9` | `PROPOSED` | Guardrails §5 (berbasis baseline `9,34 KiB`) |
| **LCP (Halaman Utama & Kasir)** | `<= 2,5 detik` | Production mode, cold load | Chrome DevTools Performance Trace | `PROPOSED` | Google Web Vitals (`Good`) |
| **CLS** | `<= 0,05` | Production mode, navigasi & interaksi | Chrome DevTools Performance Trace | `PROPOSED` | Guardrails §4 (ketat untuk layar kasir) |
| **Perubahan Keranjang Lokal** | `<= 200 ms` | Interaksi ubah qty / tambah baris di POS | Chrome Performance Trace / User Timing | `PROPOSED` | `PRD v1.2 §19.1` (`PRD PROPOSED TARGET`) |
| **Pencarian Produk** | `P95 <= 1,0 detik` | Uji beban target `20.000 SKU` | Benchmark terukur / E2E API + UI | `PROPOSED` | `PRD v1.2 §19.1` (`PRD PROPOSED TARGET`) |
| **Posting Checkout** | `P95 <= 2,0 detik` | Di luar cetak & layanan eksternal | Uji beban & network timing | `PROPOSED` | `PRD v1.2 §19.1` (`PRD PROPOSED TARGET`) |
| **Dashboard Periode Berjalan** | `P95 <= 5,0 detik` | Uji beban dengan data terisi | Server + UI trace | `PROPOSED` | `PRD v1.2 §19.1` (`PRD PROPOSED TARGET`) |

---

## 15. Anti-patterns
1. **Menggunakan `import.meta.glob(..., { eager: true })` tanpa batas** ketika jumlah halaman dan komponen chart/tabel terus bertambah.
2. **Menyimpan 20.000 SKU di Inertia page props `sales/Index.tsx`** tanpa pagination atau endpoint pencarian.
3. **Mengirim seluruh prop halaman pada setiap filter** tanpa Inertia partial reload (`only`).
4. **Optimistic UI pada Checkout POS** (menampilkan struk sebelum backend mengonfirmasi stok & idempotency).
5. **Menambahkan library UI/chart/utility ganda** (mis. Moment + Date-fns, atau dua icon pack).
6. **Mengabaikan header `Cache-Control` aset ber-hash** pada web server Nginx sehingga browser mengunduh ulang `~597 kB` aset pada setiap kunjungan.
7. **Mengukur performa pada `APP_ENV=local` / `vite dev`** lalu menjadikannya patokan produksi.
