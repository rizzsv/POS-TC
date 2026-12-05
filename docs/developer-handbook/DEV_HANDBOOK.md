# Sistem Manajemen Stok dan Kasir Grosir

## Developer Handbook

| | |
|---|---|
| Dokumen | Developer Handbook |
| Versi | 1.0 |
| Tanggal | 2 Desember 2026 |
| Stack utama | Laravel PHP &middot; React + TypeScript &middot; Inertia.js &middot; PostgreSQL &middot; Redis &middot; Tailwind CSS &middot; shadcn/ui |
| Arsitektur | Laravel Modular Monolith |
| Status | **Draft &mdash; Ready for Review** |
| Sumber aturan bisnis | `docs/prd/PRD_Stok_Grosir_v1.2.md` |
| Sumber struktur data | `ERD.pdf` (ERD logis, 70 tabel) |
| Total fitur | 21 (FT-01 &ndash; FT-21) |
| Total task | 181 (TSK-0001 &ndash; TSK-0181) |

Buku ini adalah panduan implementasi untuk developer. Buku ini **bukan** pengganti PRD dan **bukan** pengganti ERD.

---

## Table of Contents

- [Bagian 0 &mdash; Cara Menggunakan Buku](#bagian-0--cara-menggunakan-buku)
- [Bagian 1 &mdash; Phase Berjalan](#bagian-1--phase-berjalan)
- [Bagian 2 &mdash; Aturan Lintas Fitur](#bagian-2--aturan-lintas-fitur)
- [Bagian 3 &mdash; Feature Catalog](#bagian-3--feature-catalog)
- [Bagian 4 &mdash; Task Breakdown](#bagian-4--task-breakdown)
- [Bagian 5 &mdash; Temuan Inkonsistensi](#bagian-5--temuan-inkonsistensi)
- [Bagian 6 &mdash; Keputusan Terbuka](#bagian-6--keputusan-terbuka)
- [Bagian 7 &mdash; Pemetaan Requirement &amp; Tabel](#bagian-7--pemetaan-requirement--tabel)

---

## Bagian 0 &mdash; Cara Menggunakan Buku

PRD (`PRD_Stok_Grosir_v1.2.md`) adalah sumber aturan bisnis &mdash; bila buku ini dan PRD berbeda, PRD yang berlaku kecuali untuk keputusan tambahan Project Owner yang tercatat di Bagian 5.
ERD adalah sumber struktur data logis; nama tabel di buku ini diambil dari ERD, bukan dikarang.
Buku ini adalah panduan operasional developer: apa yang dibangun, route yang diharapkan, tabel yang disentuh, dan jebakan yang harus dihindari.
Baca satu kartu fitur sebelum mulai task fitur tersebut; setiap kartu memuat PRD reference, ekspektasi API, tabel, rekomendasi teknis, jebakan, dan OQ terkait.
Task berada pada Bagian 4 dan file `TASKS.csv`; checklist pada kartu fitur memakai Task ID yang sama.
Label **USULAN** berarti rekomendasi teknis dari penulis buku, bukan keputusan yang sudah disetujui PRD.

---

## Bagian 1 &mdash; Phase Berjalan

### A. Current Phase

| Item | Nilai |
|---|---|
| Phase aktif | **Belum ditetapkan** |
| Status phase | Belum dimulai |
| Periode mulai | TBD |
| Periode selesai | TBD |
| Tujuan phase | TBD &mdash; menunggu Project Owner menetapkan phase pertama |
| Milestone aktif | TBD |
| Jumlah fitur (seluruh roadmap) | 21 |
| Jumlah task (seluruh roadmap) | 181 |
| Status seluruh task | To Do |
| Blocker utama | OQ-05 (ambang diskon/approval/selisih kas), OQ-02 (koreksi valuasi), OQ-15 (ambang approval) |

Phase, tanggal, dan milestone di bawah ini adalah **USULAN struktur** yang diturunkan dari prioritas PRD (P0/P1). Tidak ada phase yang dinyatakan sudah berjalan.

### B. Phase Overview

| Phase | Goal | Milestone | Fitur Utama | Status |
|---|---|---|---|---|
| PH-0 Platform Foundation | Kerangka aplikasi, autentikasi, RBAC, kernel transaksi, governance | MILESTONE 0.1–0.3 | FT-01, FT-16, FT-20 | To Do |
| PH-1 Master & Pricing | Master data, satuan, barcode, pricing engine, import | MILESTONE 1.1–1.3 | FT-02, FT-03, FT-04, FT-19 | To Do |
| PH-2 Goods Inbound | Pembelian, penerimaan, invoice pemasok, utang | MILESTONE 2.1–2.2 | FT-05, FT-06 | To Do |
| PH-3 Inventory & Valuation | Ledger stok, saldo, HPP MWA, opname | MILESTONE 3.1–3.3 | FT-07, FT-08, FT-14 | To Do |
| PH-4 Point of Sale | Shift kasir, checkout, pembayaran & verifikasi | MILESTONE 4.1–4.3 | FT-09, FT-10, FT-11 | To Do |
| PH-5 Finance | Piutang, retur, biaya, kas | MILESTONE 5.1–5.3 | FT-12, FT-13, FT-15 | To Do |
| PH-6 Reporting | Dashboard, KPI, laporan & ekspor | MILESTONE 6.1–6.2 | FT-17, FT-18 | To Do |
| PH-7 Hardening & Go Live | Security hardening, backup, observability, UAT | MILESTONE 7.1 | FT-21 | To Do |

Jumlah task per phase dihitung dari fitur penyusun phase tersebut.

### C. Current Task Overview

Seluruh task berstatus To Do. Tabel berikut memuat task gelombang pertama (foundation), yang harus selesai sebelum phase lain berjalan.

| Task | Fitur | Status | Prioritas | Blocker |
|---|---|---|---|---|
| TSK-0001 &mdash; Tambahkan index dan constraint untuk tabel Identity, Session & RBAC | FT-01 | To Do | Tinggi | OQ-12 |
| TSK-0002 &mdash; Implementasikan domain model & service Identity, Session & RBAC | FT-01 | To Do | Tinggi | OQ-12 |
| TSK-0003 &mdash; Implementasikan route, controller & FormRequest Identity, Session & RBAC | FT-01 | To Do | Tinggi | OQ-12 |
| TSK-0004 &mdash; Implementasikan authorization, permission & location scope Identity, Session & RBAC | FT-01 | To Do | Tinggi | OQ-12 |
| TSK-0005 &mdash; Implementasikan error handling & domain error Identity, Session & RBAC | FT-01 | To Do | Tinggi | OQ-12 |
| TSK-0006 &mdash; Tulis feature test Identity, Session & RBAC | FT-01 | To Do | Tinggi | OQ-12 |
| TSK-0007 &mdash; Tulis boundary, concurrency & idempotency test Identity, Session & RBAC | FT-01 | To Do | Tinggi | OQ-12 |
| TSK-0008 &mdash; Code review & Definition of Done Identity, Session & RBAC | FT-01 | To Do | Tinggi | OQ-12 |
| TSK-0153 &mdash; Tambahkan index dan constraint untuk tabel Integrity Kernel — Atomicity, Idempotency, Locking, Numbering | FT-20 | To Do | Tinggi | &mdash; |
| TSK-0154 &mdash; Implementasikan domain model & service Integrity Kernel — Atomicity, Idempotency, Locking, Numbering | FT-20 | To Do | Tinggi | &mdash; |
| TSK-0155 &mdash; Implementasikan route, controller & FormRequest Integrity Kernel — Atomicity, Idempotency, Locking, Numbering | FT-20 | To Do | Tinggi | &mdash; |
| TSK-0156 &mdash; Implementasikan authorization, permission & location scope Integrity Kernel — Atomicity, Idempotency, Locking, Numbering | FT-20 | To Do | Tinggi | &mdash; |
| TSK-0157 &mdash; Implementasikan error handling & domain error Integrity Kernel — Atomicity, Idempotency, Locking, Numbering | FT-20 | To Do | Tinggi | &mdash; |
| TSK-0158 &mdash; Tulis feature test Integrity Kernel — Atomicity, Idempotency, Locking, Numbering | FT-20 | To Do | Tinggi | &mdash; |
| TSK-0159 &mdash; Tulis boundary, concurrency & idempotency test Integrity Kernel — Atomicity, Idempotency, Locking, Numbering | FT-20 | To Do | Tinggi | &mdash; |
| TSK-0160 &mdash; Code review & Definition of Done Integrity Kernel — Atomicity, Idempotency, Locking, Numbering | FT-20 | To Do | Tinggi | &mdash; |
| TSK-0161 &mdash; Tambahkan index dan constraint untuk tabel Security Hardening & Operations | FT-21 | To Do | Tinggi | OQ-03, OQ-04 |
| TSK-0162 &mdash; Implementasikan domain model & service Security Hardening & Operations | FT-21 | To Do | Tinggi | OQ-03, OQ-04 |

### D. Blockers

| OQ ID | Pertanyaan | Fitur Terdampak |
|---|---|---|
| OQ-01 | Baseline operasional aktual (SKU, transaksi, pengguna, terminal, lokasi) belum diukur | FT-17 |
| OQ-02 | Pembagian dampak koreksi valuasi saat barang sudah terjual dan invoice berbeda biaya | FT-05, FT-06, FT-08 |
| OQ-03 | SLA ketersediaan belum disepakati | FT-21 |
| OQ-04 | Kebutuhan distributed tracing belum terbukti | FT-21 |
| OQ-05 | Ambang diskon, approval, dan selisih kas belum ditetapkan | FT-04, FT-09, FT-10, FT-12 |
| OQ-06 | Tarif dan komponen pajak belum ditetapkan | FT-05, FT-08 |
| OQ-07 | Library decimal PHP belum dipilih | FT-08 |
| OQ-08 | Algoritma hash password dan parameter | FT-01 |
| OQ-09 | Driver queue dan mekanisme outbox | FT-20 |
| OQ-12 | Kebijakan retensi dan akses data pribadi | FT-01, FT-16 |
| OQ-13 | Jenis barang baseline (sebagian tertutup keputusan Owner) | FT-02 |
| OQ-14 | Jumlah toko, gudang, dan kasir | FT-07, FT-09 |
| OQ-15 | Batas nilai dan isi dokumen yang memerlukan approval berjenjang | FT-16 |

OQ-10 dan OQ-11 **tertutup** oleh keputusan Project Owner. Lihat Bagian 5 temuan T-01 dan T-02.

---

## Bagian 2 &mdash; Aturan Lintas Fitur

Aturan berikut berlaku untuk **seluruh** fitur. Tidak diulang pada setiap kartu.

1. **Posted document immutable.** Dokumen berstatus `posted` tidak boleh di-update atau di-delete. Koreksi hanya melalui dokumen pembalik. (FR-SAL-003, BR-INT-04)
2. **Koreksi melalui reversal.** Setiap koreksi menciptakan entri lawan yang mereferensikan dokumen asal lewat `reversal_of_id`.
3. **Posting atomic.** Seluruh efek posting ditulis dalam satu transaksi database. Gagal sebagian berarti rollback penuh. (FR-INT-001)
4. **Snapshot pada baris transaksi.** Nama produk, SKU, satuan, `conversion_factor_snapshot`, harga, diskon, dan `hpp_unit_cost_snapshot` disimpan pada baris transaksi, bukan dibaca ulang dari master. (FR-COST-004, FR-COST-005)
5. **Idempotency untuk operasi kritis.** Checkout, posting penerimaan, posting invoice, posting stocktake, verifikasi pembayaran, dan pembuatan dokumen bernomor memakai `idempotency_records` dengan unique key pada scope `business_id` + `operation` + `idempotency_key`. (FR-INT-002, FR-INT-012)
6. **Penomoran aman concurrency.** Nomor dokumen diambil dari `document_sequences` dengan row lock di dalam transaksi. Dilarang memakai `MAX()+1`. (FR-SAL-004)
7. **Periode tertutup menolak posting.** `business_periods.status = closed` menyebabkan penolakan dengan kode `PERIOD_CLOSED`. (FR-INT-011)
8. **Stock ledger adalah sumber.** `stock_movements` bersifat append-only; setiap perubahan `inventory_balances` wajib disertai penulisan ledger pada transaksi yang sama. (FR-INV-002, FR-INV-003)
9. **Decimal arithmetic.** Nominal dan kuantitas memakai `numeric` di PostgreSQL dan tipe decimal di PHP. Dilarang `float`/`double` untuk nilai resmi. Presisi: qty `numeric(20,6)`, harga `numeric(20,4)`, biaya per unit `numeric(24,8)`. (FR-COST-011)
10. **Pembatasan business dan location.** Setiap query operasional memfilter `business_id`, dan `location_id` sesuai `user_location_access`. Ditegakkan di backend pada setiap endpoint dan objek. (FR-SEC-002)
11. **Audit trail.** Aksi sensitif menulis `audit_events` yang append-only dan tidak dapat diedit pengguna operasional. Audit tidak menyimpan password atau token. (FR-AUD-001, FR-AUD-002, FR-AUD-003)
12. **Format error dan logging konsisten.** Kode error domain: `INSUFFICIENT_STOCK`, `CREDIT_LIMIT_EXCEEDED`, `PRICE_CHANGED`, `LOCATION_LOCKED`, `PERIOD_CLOSED`, `IDEMPOTENCY_CONFLICT`. Status HTTP: 401 sesi tidak sah, 403 akses ditolak, 409 konflik state atau stok, 422 input bisnis tidak valid. Log memuat request ID dan durasi tanpa data sensitif. (FR-OPS-004)
13. **Payment adalah Financial Recording, bukan sistem terpisah.** `payments` merekam uang yang diterima atau dibayar dan terhubung ke transaksi sumber lewat `payment_allocations`. Tidak ada basis data, saldo, atau ledger pembayaran terpisah, dan tidak ada payment gateway, webhook, callback, maupun penyedia pembayaran eksternal. (FR-PAY-010)
14. **Hanya `verified` yang mengakui uang.** Pembayaran `pending_verification` atau `rejected` tidak mengurangi piutang, tidak mengurangi utang pemasok, dan tidak menambah saldo kas/bank terverifikasi. (FR-PAY-003, FR-CASH-004, FR-AP-003)
15. **Tempo bukan metode pembayaran.** Tempo adalah *settlement type* penjualan kredit. Nilainya dicatat pada `sales.credit_total` dan menjadi piutang, tidak pernah menjadi baris `payments`. (T-18)
16. **Pergerakan kas adalah hilir.** `cash_movements` hanya ditulis setelah pembayaran `verified`, atau untuk pergerakan nonpembayaran yang dimiliki FT-15. `cash_movements.payment_id` menjadi rujukan; fitur pembayaran tidak menulis `cash_movements` sendiri.

### Definition of Done (berlaku semua fitur)

- [ ] Seluruh acceptance criteria Given/When/Then untuk FR terkait lulus.
- [ ] Setiap route memiliki authorization check di backend, bukan hanya di UI.
- [ ] Query memfilter `business_id` dan, bila relevan, `location_id`.
- [ ] Operasi tulis kritis berada dalam transaksi database yang sama dengan penulisan ledger, balance, dan audit.
- [ ] Operasi yang dapat dikirim ulang memakai idempotency key dan unique constraint.
- [ ] Nilai uang dan kuantitas memakai tipe decimal; tidak ada `float`.
- [ ] Tidak ada N+1 pada daftar dan detail; relasi di-eager-load.
- [ ] Feature test mencakup happy path, validation failure, dan permission failure.
- [ ] Tidak ada informasi internal (SQL, stack trace, nilai HPP untuk Kasir) bocor pada response.
- [ ] Code review selesai dan checklist DoD ini ditandai.

---
## Bagian 3 &mdash; Feature Catalog

Seluruh 21 fitur di bawah memetakan 189 dari 189 Functional Requirement PRD v1.2. ID fitur stabil dan dipakai lintas dokumen.

### [FT-01] Identity, Session & RBAC

**Domain:** Identity & Access  
**Phase:** PH-0 Platform Foundation  
**Milestone:** MILESTONE 0.1: Platform Foundation  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-SEC-001, FR-SEC-002, FR-SEC-003, FR-SEC-005, FR-SEC-009, FR-SEC-010  
**Owner:** TBD

#### 1. Deskripsi Singkat

Autentikasi session Laravel, otorisasi RBAC berbasis permission, pembatasan lokasi, dan manajemen pengguna. Dipakai semua role. Hasil: setiap route dan objek terlindungi di backend, bukan hanya di UI.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| GET | `/login` | `AuthenticatedSessionController@create` | Inertia page | `guest` | USULAN |
| POST | `/login` | `AuthenticatedSessionController@store` | Redirect | `guest` | USULAN |
| POST | `/logout` | `AuthenticatedSessionController@destroy` | Redirect | `auth` | USULAN |
| GET | `/users` | `UserController@index` | Inertia page | `users.view` | USULAN |
| POST | `/users` | `UserController@store` | Redirect | `users.create` | USULAN |
| PUT | `/users/{user}` | `UserController@update` | Redirect | `users.update` | USULAN |
| PUT | `/users/{user}/access` | `UserLocationAccessController@update` | Redirect | `users.manage_access` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `businesses` | Data fitur FT-01 | Read / Insert / Update / Reference |
| `locations` | Data fitur FT-01 | Read / Insert / Update / Reference |
| `permissions` | Data fitur FT-01 | Read / Insert / Update / Reference |
| `role_permissions` | Data fitur FT-01 | Read / Insert / Update |
| `roles` | Data fitur FT-01 | Read / Insert / Update / Reference |
| `terminals` | Data fitur FT-01 | Read / Insert / Update / Reference |
| `user_location_access` | Data fitur FT-01 | Read / Insert / Update |
| `user_roles` | Data fitur FT-01 | Read / Insert / Update |
| `users` | Data fitur FT-01 | Read / Insert / Update / Reference |

#### 4. Rekomendasi Teknis

1. Simpan sesi di database dengan rotasi ID setelah login dan setelah perubahan hak.
2. Terapkan permission lewat policy per objek, bukan hanya middleware per route.
3. Ambil daftar lokasi yang diizinkan sekali per request dan simpan pada konteks user untuk dipakai seluruh query.
4. Rate limit login memakai cache Redis dengan key per email+IP.
5. Hash password dengan algoritma adaptif; parameter diuji pada server target (OQ-08).
6. Tolak penonaktifan user aktif terakhir ber-role Owner.

#### 5. Jebakan Implementasi

- Menaruh cek permission hanya di komponen React — semua route Inertia wajib lewat middleware/permission di backend.
- Lupa menerapkan location scope pada query daftar, bukan hanya pada halaman detail.
- Menonaktifkan user terakhir yang berstatus Owner tanpa guard.
- Cache sidebar/menu lintas user sehingga permission bocor.

#### 6. Open Questions

| OQ ID | Pertanyaan | Dampak | Status |
|---|---|---|---|
| OQ-12 | Lihat Bagian 6 | Implementasi FT-01 tidak dapat diverifikasi penuh | Terbuka |

#### 7. Task Checklist

- [ ] TSK-0001 &mdash; Tambahkan index dan constraint untuk tabel Identity, Session & RBAC
- [ ] TSK-0002 &mdash; Implementasikan domain model & service Identity, Session & RBAC
- [ ] TSK-0003 &mdash; Implementasikan route, controller & FormRequest Identity, Session & RBAC
- [ ] TSK-0004 &mdash; Implementasikan authorization, permission & location scope Identity, Session & RBAC
- [ ] TSK-0005 &mdash; Implementasikan error handling & domain error Identity, Session & RBAC
- [ ] TSK-0006 &mdash; Tulis feature test Identity, Session & RBAC
- [ ] TSK-0007 &mdash; Tulis boundary, concurrency & idempotency test Identity, Session & RBAC
- [ ] TSK-0008 &mdash; Code review & Definition of Done Identity, Session & RBAC

---

### [FT-02] Master Data — Product, Unit & Barcode

**Domain:** Master Data  
**Phase:** PH-1 Master & Pricing  
**Milestone:** MILESTONE 1.1: Catalog Master  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-MD-001, FR-MD-002, FR-MD-003, FR-MD-005, FR-MD-009, FR-MD-010  
**Owner:** TBD

#### 1. Deskripsi Singkat

Master produk dengan SKU unik, satuan dasar wajib satu, satuan kemasan, dan barcode sebagai teks. Dipakai Admin dan Gudang. Hasil: katalog konsisten yang menjadi dasar seluruh transaksi.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| GET | `/products` | `ProductController@index` | Inertia page | `products.view` | USULAN |
| POST | `/products` | `ProductController@store` | Redirect | `products.create` | USULAN |
| PUT | `/products/{product}` | `ProductController@update` | Redirect | `products.update` | USULAN |
| DELETE | `/products/{product}` | `ProductController@destroy` | Redirect | `products.delete` | USULAN |
| GET | `/api/products/lookup` | `ProductLookupController@index` | JSON | `products.view` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `barcodes` | Data fitur FT-02 | Read / Insert / Update |
| `categories` | Data fitur FT-02 | Read / Insert / Update / Reference |
| `product_units` | Data fitur FT-02 | Read / Insert / Update |
| `products` | Data fitur FT-02 | Read / Insert / Update / Reference |
| `units` | Data fitur FT-02 | Read / Insert / Update / Reference |

#### 4. Rekomendasi Teknis

1. Barcode disimpan `varchar` dan dibandingkan sebagai string, tidak pernah dikonversi ke integer.
2. Tegakkan tepat satu `is_base_unit = true` per produk dengan CHECK/partial unique index (lihat T-09).
3. Konversi qty dengan `numeric(20,6)`; jangan gunakan pembagian float.
4. Cegah perubahan `conversion_factor` pada `product_units` yang sudah direferensikan transaksi; tawarkan pembuatan versi satuan baru.
5. Eager-load `product_units` dan `barcodes` pada index; hindari N+1 lewat akses relasi di loop.
6. Index pada `products.sku`, `barcodes.barcode`, dan `products.business_id`.
7. Gunakan soft delete untuk produk berhistori, hard delete hanya bila tidak direferensikan.

#### 5. Jebakan Implementasi

- Menyimpan barcode sebagai integer sehingga nol di depan hilang.
- Mengizinkan lebih dari satu satuan dasar per produk.
- Mengubah conversion_factor satuan yang sudah dipakai transaksi — dilarang retroaktif, buat versi baru.
- Hard delete produk berhistori sehingga ledger kehilangan referensi.

#### 6. Open Questions

Tidak ada OQ yang teridentifikasi.

#### 7. Task Checklist

- [ ] TSK-0009 &mdash; Tambahkan index dan constraint untuk tabel Master Data — Product, Unit & Barcode
- [ ] TSK-0010 &mdash; Implementasikan domain model & service Master Data — Product, Unit & Barcode
- [ ] TSK-0011 &mdash; Implementasikan route, controller & FormRequest Master Data — Product, Unit & Barcode
- [ ] TSK-0012 &mdash; Implementasikan authorization, permission & location scope Master Data — Product, Unit & Barcode
- [ ] TSK-0013 &mdash; Implementasikan error handling & domain error Master Data — Product, Unit & Barcode
- [ ] TSK-0014 &mdash; Tulis feature test Master Data — Product, Unit & Barcode
- [ ] TSK-0015 &mdash; Tulis boundary, concurrency & idempotency test Master Data — Product, Unit & Barcode
- [ ] TSK-0016 &mdash; Code review & Definition of Done Master Data — Product, Unit & Barcode

---

### [FT-03] Master Data — Partner, Reference & Archive

**Domain:** Master Data  
**Phase:** PH-1 Master & Pricing  
**Milestone:** MILESTONE 1.1: Catalog Master  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-MD-006, FR-MD-007, FR-MD-008  
**Owner:** TBD

#### 1. Deskripsi Singkat

Master pemasok, pelanggan, golongan pelanggan, kebijakan kredit, akun kas-bank, kategori biaya, dan metode pembayaran. Dipakai Admin dan Finance. Hasil: seluruh referensi transaksi terdefinisi dan tidak ada input bebas.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| GET | `/suppliers` | `SupplierController@index` | Inertia page | `suppliers.view` | USULAN |
| POST | `/suppliers` | `SupplierController@store` | Redirect | `suppliers.create` | USULAN |
| GET | `/customers` | `CustomerController@index` | Inertia page | `customers.view` | USULAN |
| POST | `/customers` | `CustomerController@store` | Redirect | `customers.create` | USULAN |
| GET | `/settings/references` | `ReferenceController@edit` | Inertia page | `settings.manage` | USULAN |
| PUT | `/settings/references` | `ReferenceController@update` | Redirect | `settings.manage` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `accounts` | Data fitur FT-03 | Read / Insert / Update / Reference |
| `credit_policies` | Data fitur FT-03 | Read / Insert / Update |
| `customer_groups` | Data fitur FT-03 | Read / Insert / Update |
| `customers` | Data fitur FT-03 | Read / Insert / Update / Reference |
| `expense_categories` | Data fitur FT-03 | Read / Insert / Update / Reference |
| `payment_methods` | Data fitur FT-03 | Read / Insert / Update / Reference |
| `suppliers` | Data fitur FT-03 | Read / Insert / Update / Reference |

#### 4. Rekomendasi Teknis

1. Deduplikasi nomor invoice pemasok per `supplier_id`, bukan global.
2. Sediakan pelanggan walk-in sistem dengan `is_walk_in = true` yang tidak membuat piutang.
3. Akun kas/bank yang sudah punya `cash_movements` tidak boleh dihapus.
4. Validasi `credit_policies` dipakai pada pengecekan limit di FT-12.
5. Cache daftar referensi (kategori biaya, metode bayar) dengan invalidasi saat update.
6. Referensi disimpan sebagai foreign key; input bebas hanya untuk catatan.

#### 5. Jebakan Implementasi

- Nomor invoice pemasok dicek unik global padahal lingkupnya per pemasok.
- Pelanggan walk-in tidak tersedia sehingga kasir memaksa membuat pelanggan baru.
- Mengizinkan penghapusan akun kas yang sudah punya mutasi.

#### 6. Open Questions

Tidak ada OQ yang teridentifikasi.

#### 7. Task Checklist

- [ ] TSK-0017 &mdash; Tambahkan index dan constraint untuk tabel Master Data — Partner, Reference & Archive
- [ ] TSK-0018 &mdash; Implementasikan domain model & service Master Data — Partner, Reference & Archive
- [ ] TSK-0019 &mdash; Implementasikan route, controller & FormRequest Master Data — Partner, Reference & Archive
- [ ] TSK-0020 &mdash; Implementasikan authorization, permission & location scope Master Data — Partner, Reference & Archive
- [ ] TSK-0021 &mdash; Implementasikan error handling & domain error Master Data — Partner, Reference & Archive
- [ ] TSK-0022 &mdash; Tulis feature test Master Data — Partner, Reference & Archive
- [ ] TSK-0023 &mdash; Tulis boundary, concurrency & idempotency test Master Data — Partner, Reference & Archive
- [ ] TSK-0024 &mdash; Code review & Definition of Done Master Data — Partner, Reference & Archive

---

### [FT-04] Pricing — Tier, Diskon & Harga Efektif

**Domain:** Product & Pricing  
**Phase:** PH-1 Master & Pricing  
**Milestone:** MILESTONE 1.2: Pricing Engine  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-MD-004, FR-PRC-001, FR-PRC-002, FR-PRC-003, FR-PRC-004, FR-PRC-005, FR-PRC-006, FR-PRC-007, FR-PRC-008, FR-PRC-009, FR-PRC-010, FR-PRC-011  
**Owner:** TBD

#### 1. Deskripsi Singkat

Penentuan harga efektif bertingkat per golongan pelanggan dan satuan, validasi diskon, serta snapshot harga. Dipakai Kasir dan Admin. Hasil: satu sumber kebenaran harga yang tidak bisa diakali di klien.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| GET | `/pricing/price-lists` | `PriceListController@index` | Inertia page | `pricing.view` | USULAN |
| POST | `/pricing/price-lists` | `PriceListController@store` | Redirect | `pricing.manage` | USULAN |
| POST | `/pricing/price-lists/{list}/tiers` | `PriceTierController@store` | Redirect | `pricing.manage` | USULAN |
| POST | `/api/sales/preview` | `SalePreviewController@store` | JSON | `pos.use` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `customer_groups` | Data fitur FT-04 | Read / Insert / Update |
| `customers` | Data fitur FT-04 | Read / Insert / Update / Reference |
| `price_histories` | Data fitur FT-04 | Read / Insert / Update |
| `price_lists` | Data fitur FT-04 | Read / Insert / Update |
| `price_tiers` | Data fitur FT-04 | Read / Insert / Update |
| `product_units` | Data fitur FT-04 | Read / Insert / Update |

#### 4. Rekomendasi Teknis

1. Harga efektif dihitung di satu service dan dipakai ulang oleh preview dan posting; dilarang dua implementasi.
2. Tier dipilih berdasarkan batas minimum tertinggi yang terpenuhi dalam satu daftar harga dan satuan yang sama.
3. Jangan mencampur DUS dan PCS untuk mencapai tier.
4. Validasi ulang harga saat posting; jika berubah, tolak dengan `PRICE_CHANGED` dan minta review.
5. Simpan `price_history` setiap perubahan harga beserta `changed_by` dan `changed_at`.
6. Cegah ambang tier duplikat dengan unique constraint per daftar harga dan periode.

#### 5. Jebakan Implementasi

- Menghitung tier dari gabungan DUS dan PCS — dilarang, masing-masing satuan punya daftar harga sendiri.
- Memvalidasi harga hanya di frontend sehingga klien bisa mengirim harga sembarang.
- Tidak memvalidasi ulang harga saat posting sehingga PRICE_CHANGED tidak pernah terjadi.
- Diskon baris dan invoice dijumlahkan bersamaan tanpa urutan jelas.

#### 6. Open Questions

| OQ ID | Pertanyaan | Dampak | Status |
|---|---|---|---|
| OQ-05 | Lihat Bagian 6 | Implementasi FT-04 tidak dapat diverifikasi penuh | Terbuka |

#### 7. Task Checklist

- [ ] TSK-0025 &mdash; Tambahkan index dan constraint untuk tabel Pricing — Tier, Diskon & Harga Efektif
- [ ] TSK-0026 &mdash; Implementasikan domain model & service Pricing — Tier, Diskon & Harga Efektif
- [ ] TSK-0027 &mdash; Implementasikan route, controller & FormRequest Pricing — Tier, Diskon & Harga Efektif
- [ ] TSK-0028 &mdash; Implementasikan authorization, permission & location scope Pricing — Tier, Diskon & Harga Efektif
- [ ] TSK-0029 &mdash; Implementasikan error handling & domain error Pricing — Tier, Diskon & Harga Efektif
- [ ] TSK-0030 &mdash; Tulis feature test Pricing — Tier, Diskon & Harga Efektif
- [ ] TSK-0031 &mdash; Tulis boundary, concurrency & idempotency test Pricing — Tier, Diskon & Harga Efektif
- [ ] TSK-0032 &mdash; Code review & Definition of Done Pricing — Tier, Diskon & Harga Efektif

---

### [FT-05] Purchasing — Purchase Document & Goods Receipt

**Domain:** Purchasing  
**Phase:** PH-2 Goods Inbound  
**Milestone:** MILESTONE 2.1: Goods Inbound  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-PUR-001, FR-PUR-002, FR-PUR-003, FR-PUR-004, FR-PUR-008, FR-PUR-010, FR-PUR-007  
**Owner:** TBD

#### 1. Deskripsi Singkat

Dokumen pembelian dan posting penerimaan barang yang menambah stok serta nilai persediaan. Dipakai Admin dan Gudang. Hasil: stok masuk tervalidasi dengan biaya perolehan terkunci.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| GET | `/purchasing/documents` | `PurchaseDocumentController@index` | Inertia page | `purchasing.view` | USULAN |
| POST | `/purchasing/documents` | `PurchaseDocumentController@store` | Redirect | `purchasing.create` | USULAN |
| POST | `/purchasing/goods-receipts` | `GoodsReceiptController@store` | Redirect | `receiving.create` | USULAN |
| POST | `/purchasing/goods-receipts/{receipt}/post` | `GoodsReceiptController@post` | Redirect + Idempotency-Key | `receiving.post` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `document_sequences` | Data fitur FT-05 | Read / Insert / Update |
| `goods_receipt_items` | Data fitur FT-05 | Read / Insert / Update |
| `goods_receipts` | Data fitur FT-05 | Read / Insert / Update |
| `purchase_documents` | Data fitur FT-05 | Read / Insert / Update |
| `purchase_items` | Data fitur FT-05 | Read / Insert / Update |
| `suppliers` | Data fitur FT-05 | Read / Insert / Update / Reference |

#### 4. Rekomendasi Teknis

1. Ambil nomor dokumen dari `document_sequences` dengan row lock.
2. Posting penerimaan menulis `goods_receipts`, `goods_receipt_items`, `stock_movements`, `inventory_balances`, dan `cost_events` dalam satu transaksi.
3. Pisahkan kuantitas layak jual dan karantina pada baris penerimaan.
4. Alokasikan ongkir proporsional terhadap nilai beli bersih baris; sisa pembulatan ke satu baris deterministik.
5. Tolak biaya perolehan nol kecuali `is_free_goods = true` dengan alasan.
6. Eager-load `purchase_items` dan `suppliers` pada daftar.

#### 5. Jebakan Implementasi

- Memakai nomor dokumen dari MAX(id)+1 — race condition, gunakan document_sequences dengan row lock.
- Menambah stok pada saat invoice pemasok diposting sehingga stok dobel.
- Lupa memisahkan barang rusak dari layak jual saat penerimaan.
- Ongkir dialokasikan rata, bukan proporsional nilai bersih baris.

#### 6. Open Questions

| OQ ID | Pertanyaan | Dampak | Status |
|---|---|---|---|
| OQ-02 | Lihat Bagian 6 | Implementasi FT-05 tidak dapat diverifikasi penuh | Terbuka |

#### 7. Task Checklist

- [ ] TSK-0033 &mdash; Tambahkan index dan constraint untuk tabel Purchasing — Purchase Document & Goods Receipt
- [ ] TSK-0034 &mdash; Implementasikan domain model & service Purchasing — Purchase Document & Goods Receipt
- [ ] TSK-0035 &mdash; Implementasikan route, controller & FormRequest Purchasing — Purchase Document & Goods Receipt
- [ ] TSK-0036 &mdash; Implementasikan authorization, permission & location scope Purchasing — Purchase Document & Goods Receipt
- [ ] TSK-0037 &mdash; Implementasikan error handling & domain error Purchasing — Purchase Document & Goods Receipt
- [ ] TSK-0038 &mdash; Tulis feature test Purchasing — Purchase Document & Goods Receipt
- [ ] TSK-0039 &mdash; Tulis boundary, concurrency & idempotency test Purchasing — Purchase Document & Goods Receipt
- [ ] TSK-0040 &mdash; Code review & Definition of Done Purchasing — Purchase Document & Goods Receipt

---

### [FT-06] Supplier Invoice & Payables

**Domain:** Payables  
**Phase:** PH-2 Goods Inbound  
**Milestone:** MILESTONE 2.2: Payables  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-PUR-005, FR-PUR-006, FR-PUR-009, FR-PUR-011, FR-PUR-012, FR-AP-001, FR-AP-002, FR-AP-003, FR-AP-004  
**Owner:** TBD

#### 1. Deskripsi Singkat

Pencatatan invoice pemasok yang terhubung ke penerimaan, reklasifikasi kewajiban menjadi utang, dan pembayaran utang. Dipakai Finance. Hasil: utang akurat tanpa menggandakan stok atau beban.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| POST | `/payables/supplier-invoices` | `SupplierInvoiceController@store` | Redirect | `payables.create` | USULAN |
| POST | `/payables/supplier-invoices/{invoice}/post` | `SupplierInvoiceController@post` | Redirect + Idempotency-Key | `payables.post` | USULAN |
| GET | `/payables/supplier-invoices` | `SupplierInvoiceController@index` | Inertia page | `payables.view` | USULAN |
| POST | `/payables/payments` | `PayablePaymentController@store` | Redirect + Idempotency-Key | `payables.pay` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `payment_allocations` | Data fitur FT-06 | Read / Insert / Update |
| `payments` | Data fitur FT-06 | Read / Insert / Update |
| `supplier_credits` | Data fitur FT-06 | Read / Insert / Update |
| `supplier_invoice_items` | Data fitur FT-06 | Read / Insert / Update |
| `supplier_invoice_receipt_items` | Data fitur FT-06 | Read / Insert / Update |
| `supplier_invoices` | Data fitur FT-06 | Read / Insert / Update |
| `suppliers` | Data fitur FT-06 | Read / Insert / Update / Reference |

#### 4. Rekomendasi Teknis

1. Posting invoice tidak menambah stok; ia hanya menulis `supplier_invoices`, item, dan reklasifikasi kewajiban.
2. Tautkan invoice ke penerimaan lewat `supplier_invoice_receipt_items` dengan validasi qty dan nilai kumulatif.
3. Pembayaran utang mengurangi `payments` dan utang hanya bila berstatus verified. **Kepemilikan siklus hidup `payments` ada di FT-11**; FT-06 membuat dan memverifikasi baris pembayaran lewat mekanisme FT-11, bukan implementasi paralel.
4. Koreksi valuasi setelah barang terjual memerlukan `receipt_traces`; tanpa itu, kasus ini blocker (OQ-02).
5. Cegah duplikasi invoice dengan unique pada `supplier_id` + `supplier_invoice_number`.

#### 5. Jebakan Implementasi

- Invoice posting menambah stok lagi — stok hanya bertambah di penerimaan.
- Kewajiban barang diterima belum ditagih tidak direklasifikasi sehingga utang dobel.
- Pembayaran supplier pending ikut mengurangi utang.
- Koreksi valuasi setelah barang terjual dibebankan seluruhnya ke stok tersisa.

#### 6. Open Questions

| OQ ID | Pertanyaan | Dampak | Status |
|---|---|---|---|
| OQ-02 | Lihat Bagian 6 | Implementasi FT-06 tidak dapat diverifikasi penuh | Terbuka |

#### 7. Task Checklist

- [ ] TSK-0041 &mdash; Tambahkan index dan constraint untuk tabel Supplier Invoice & Payables
- [ ] TSK-0042 &mdash; Implementasikan domain model & service Supplier Invoice & Payables
- [ ] TSK-0043 &mdash; Implementasikan route, controller & FormRequest Supplier Invoice & Payables
- [ ] TSK-0044 &mdash; Implementasikan authorization, permission & location scope Supplier Invoice & Payables
- [ ] TSK-0045 &mdash; Implementasikan error handling & domain error Supplier Invoice & Payables
- [ ] TSK-0046 &mdash; Tulis feature test Supplier Invoice & Payables
- [ ] TSK-0047 &mdash; Tulis boundary, concurrency & idempotency test Supplier Invoice & Payables
- [ ] TSK-0048 &mdash; Code review & Definition of Done Supplier Invoice & Payables

---

### [FT-07] Inventory — Stock Ledger & Balance

**Domain:** Inventory  
**Phase:** PH-3 Inventory & Valuation  
**Milestone:** MILESTONE 3.1: Stock Core  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-INV-001, FR-INV-002, FR-INV-003, FR-INV-004, FR-INV-005, FR-INV-006, FR-INV-007, FR-COST-007  
**Owner:** TBD

#### 1. Deskripsi Singkat

Ledger mutasi stok append-only, tabel saldo ringkasan, pemisahan layak jual dan karantina, serta kartu stok. Dipakai semua role operasional. Hasil: setiap angka stok dapat ditelusuri ke dokumen sumber.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| GET | `/inventory/balances` | `InventoryBalanceController@index` | Inertia page | `inventory.view` | USULAN |
| GET | `/inventory/ledger` | `StockLedgerController@index` | Inertia page | `inventory.view` | USULAN |
| GET | `/api/inventory/balances` | `InventoryBalanceController@api` | JSON | `inventory.view` | USULAN |
| POST | `/inventory/opening-stock` | `OpeningStockController@store` | Redirect + Idempotency-Key | `inventory.opening` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `inventory_balances` | Data fitur FT-07 | Read / Insert / Update |
| `locations` | Data fitur FT-07 | Read / Insert / Update / Reference |
| `products` | Data fitur FT-07 | Read / Insert / Update / Reference |
| `stock_movements` | Data fitur FT-07 | Append-only |

#### 4. Rekomendasi Teknis

1. `stock_movements` append-only; larang UPDATE dan DELETE di level aplikasi maupun database bila memungkinkan.
2. Tulis ledger dan balance dalam transaksi yang sama, selalu.
3. Stok tersedia = `sellable_quantity` dikurangi reservasi aktif; P0 reservasi nol.
4. Kunci baris `inventory_balances` dengan urutan konsisten sebelum mutasi.
5. Sediakan perintah rekonsiliasi yang membandingkan agregasi ledger dengan balance dan memberi alert saat selisih.
6. Index pada `(business_id, location_id, product_id)` dan `posted_at`.

#### 5. Jebakan Implementasi

- Menulis balance tanpa menulis ledger pada transaksi yang sama sehingga rekonsiliasi gagal.
- Mengizinkan UPDATE pada stock_movements — ledger wajib append-only, koreksi lewat reversal.
- Menghitung stok tersedia dari balance saja tanpa memeriksa ledger saat checkout.
- Menggabungkan karantina ke stok tersedia sehingga barang rusak bisa terjual.

#### 6. Open Questions

Tidak ada OQ yang teridentifikasi.

#### 7. Task Checklist

- [ ] TSK-0049 &mdash; Tambahkan index dan constraint untuk tabel Inventory — Stock Ledger & Balance
- [ ] TSK-0050 &mdash; Implementasikan domain model & service Inventory — Stock Ledger & Balance
- [ ] TSK-0051 &mdash; Implementasikan route, controller & FormRequest Inventory — Stock Ledger & Balance
- [ ] TSK-0052 &mdash; Implementasikan authorization, permission & location scope Inventory — Stock Ledger & Balance
- [ ] TSK-0053 &mdash; Implementasikan error handling & domain error Inventory — Stock Ledger & Balance
- [ ] TSK-0054 &mdash; Tulis feature test Inventory — Stock Ledger & Balance
- [ ] TSK-0055 &mdash; Tulis boundary, concurrency & idempotency test Inventory — Stock Ledger & Balance
- [ ] TSK-0056 &mdash; Code review & Definition of Done Inventory — Stock Ledger & Balance

---

### [FT-08] Costing — Moving Weighted Average

**Domain:** Inventory  
**Phase:** PH-3 Inventory & Valuation  
**Milestone:** MILESTONE 3.2: Valuation  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-COST-001, FR-COST-002, FR-COST-003, FR-COST-004, FR-COST-005, FR-COST-006, FR-COST-011, FR-COST-012, FR-COST-013, FR-COST-014  
**Owner:** TBD

#### 1. Deskripsi Singkat

Perhitungan HPP perpetual moving weighted average per SKU per lokasi dengan snapshot per transaksi. Dipakai sistem pada setiap posting. Hasil: HPP transaksi tidak berubah oleh pembelian berikutnya.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| GET | `/inventory/valuation` | `InventoryValuationController@index` | Inertia page | `inventory.cost.view` | USULAN |
| GET | `/inventory/cost-events` | `CostEventController@index` | Inertia page | `inventory.cost.view` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `cost_events` | Data fitur FT-08 | Read / Insert / Update |
| `inventory_balances` | Data fitur FT-08 | Read / Insert / Update |
| `products` | Data fitur FT-08 | Read / Insert / Update / Reference |
| `receipt_traces` | Data fitur FT-08 | Read / Insert / Update |
| `stock_movements` | Data fitur FT-08 | Append-only |

#### 4. Rekomendasi Teknis

1. Hitung HPP saat posting, bukan saat laporan.
2. Gunakan `numeric(24,8)` untuk biaya per unit dan `numeric(20,4)` untuk nilai; konversi ke tipe decimal PHP di boundary.
3. HPP baru = (nilai lama + nilai masuk) / (qty lama + qty masuk), dihitung sebagai rasio decimal.
4. Tutup residu nilai ketika qty menjadi nol lewat aturan pembulatan terdokumentasi.
5. Simpan `cost_events` sebelum-sesudah untuk audit dan reproduksi.
6. HPP dipisah per SKU per lokasi, jangan digabung.

#### 5. Jebakan Implementasi

- Menghitung HPP saat laporan dijalankan, bukan saat posting — snapshot hilang.
- Menggunakan float/double untuk nilai uang sehingga selisih pembulatan menumpuk.
- Mengabaikan residu nilai saat qty menjadi nol sehingga tersisa nilai tanpa kuantitas.
- Menggabungkan HPP antar lokasi.
- Rata-rata dihitung ulang setelah retur tanpa memakai nilai snapshot asal.

#### 6. Open Questions

| OQ ID | Pertanyaan | Dampak | Status |
|---|---|---|---|
| OQ-02 | Lihat Bagian 6 | Implementasi FT-08 tidak dapat diverifikasi penuh | Terbuka |

#### 7. Task Checklist

- [ ] TSK-0057 &mdash; Tambahkan index dan constraint untuk tabel Costing — Moving Weighted Average
- [ ] TSK-0058 &mdash; Implementasikan domain model & service Costing — Moving Weighted Average
- [ ] TSK-0059 &mdash; Implementasikan route, controller & FormRequest Costing — Moving Weighted Average
- [ ] TSK-0060 &mdash; Implementasikan authorization, permission & location scope Costing — Moving Weighted Average
- [ ] TSK-0061 &mdash; Implementasikan error handling & domain error Costing — Moving Weighted Average
- [ ] TSK-0062 &mdash; Tulis feature test Costing — Moving Weighted Average
- [ ] TSK-0063 &mdash; Tulis boundary, concurrency & idempotency test Costing — Moving Weighted Average
- [ ] TSK-0064 &mdash; Code review & Definition of Done Costing — Moving Weighted Average

---

### [FT-09] Cashier Shift & Reconciliation

**Domain:** Cash Management  
**Phase:** PH-4 Point of Sale  
**Milestone:** MILESTONE 4.1: Shift Control  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-SHF-001, FR-SHF-002, FR-SHF-003, FR-SHF-004, FR-SHF-005, FR-SHF-006, FR-SHF-007, FR-SHF-008, FR-SHF-009, FR-SHF-010, FR-SHF-011  
**Owner:** TBD

#### 1. Deskripsi Singkat

Buka dan tutup shift kasir dengan modal kas, pencatatan kas laci, dan rekonsiliasi selisih. Dipakai Kasir dan Supervisor. Hasil: setiap rupiah di laci dapat dipertanggungjawabkan per shift.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| POST | `/shifts/open` | `CashierShiftController@open` | Redirect + Idempotency-Key | `shift.open` | USULAN |
| POST | `/shifts/{shift}/close` | `CashierShiftController@close` | Redirect + Idempotency-Key | `shift.close` | USULAN |
| POST | `/shifts/{shift}/cash-movements` | `CashMovementController@store` | Redirect | `shift.cash` | USULAN |
| GET | `/shifts` | `CashierShiftController@index` | Inertia page | `shift.view` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `cash_movements` | Data fitur FT-09 | Read / Insert / Update |
| `cashier_shifts` | Data fitur FT-09 | Read / Insert / Update |
| `locations` | Data fitur FT-09 | Read / Insert / Update / Reference |
| `shift_reconciliations` | Data fitur FT-09 | Read / Insert / Update |
| `terminals` | Data fitur FT-09 | Read / Insert / Update / Reference |

#### 4. Rekomendasi Teknis

1. Satu shift open per terminal ditegakkan dengan partial unique index (lihat T-07).
2. Rumus kas seharusnya memakai penerimaan tunai bruto pelanggan; kembalian dikurangi satu kali.
3. Pembayaran nontunai tidak menambah kas fisik laci.
4. Selisih wajib beralasan dan ber-approval sesuai ambang (OQ-05).
5. Penutupan shift dalam satu transaksi bersama rekonsiliasi; status `closing` lalu `closed`.
6. Shift tertinggal dapat ditutup supervisor dengan alasan dan audit.

#### 5. Jebakan Implementasi

- Mengizinkan dua shift open pada terminal yang sama — butuh partial unique index.
- Menghitung kembalian dua kali pada rumus kas seharusnya.
- Menghapus selisih atau mengubahnya otomatis menjadi biaya.
- Pembayaran nontunai ikut menambah kas fisik laci.

#### 6. Open Questions

| OQ ID | Pertanyaan | Dampak | Status |
|---|---|---|---|
| OQ-05 | Lihat Bagian 6 | Implementasi FT-09 tidak dapat diverifikasi penuh | Terbuka |

#### 7. Task Checklist

- [ ] TSK-0065 &mdash; Tambahkan index dan constraint untuk tabel Cashier Shift & Reconciliation
- [ ] TSK-0066 &mdash; Implementasikan domain model & service Cashier Shift & Reconciliation
- [ ] TSK-0067 &mdash; Implementasikan route, controller & FormRequest Cashier Shift & Reconciliation
- [ ] TSK-0068 &mdash; Implementasikan authorization, permission & location scope Cashier Shift & Reconciliation
- [ ] TSK-0069 &mdash; Implementasikan error handling & domain error Cashier Shift & Reconciliation
- [ ] TSK-0070 &mdash; Tulis feature test Cashier Shift & Reconciliation
- [ ] TSK-0071 &mdash; Tulis boundary, concurrency & idempotency test Cashier Shift & Reconciliation
- [ ] TSK-0072 &mdash; Code review & Definition of Done Cashier Shift & Reconciliation

---

### [FT-10] POS Checkout & Split Payment

**Domain:** Point of Sale  
**Phase:** PH-4 Point of Sale  
**Milestone:** MILESTONE 4.2: Checkout  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-POS-001, FR-POS-002, FR-POS-003, FR-POS-004, FR-POS-005, FR-POS-006, FR-POS-007, FR-POS-009, FR-POS-010, FR-POS-013, FR-POS-014, FR-POS-015, FR-PAY-006, FR-SAL-001, FR-SAL-004  
**Owner:** TBD

#### 1. Deskripsi Singkat

Keranjang POS, checkout atomik dengan idempotency, pembayaran campuran tunai dan nontunai manual, serta hold transaksi. Dipakai Kasir. Hasil: satu checkout menghasilkan tepat satu transaksi dan satu rangkaian mutasi.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| GET | `/pos` | `PosController@index` | Inertia page | `pos.use` | USULAN |
| POST | `/pos/hold` | `HeldCartController@store` | Redirect | `pos.use` | USULAN |
| POST | `/api/sales/preview` | `SalePreviewController@store` | JSON | `pos.use` | USULAN |
| POST | `/api/sales` | `SaleController@store` | JSON + Idempotency-Key | `pos.use` | USULAN |
| GET | `/api/operations/{requestId}` | `OperationController@show` | JSON | `pos.use` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `document_sequences` | Data fitur FT-10 | Read / Insert / Update |
| `held_cart_items` | Data fitur FT-10 | Read / Insert / Update |
| `held_carts` | Data fitur FT-10 | Read / Insert / Update |
| `idempotency_records` | Data fitur FT-10 | Read / Insert / Update |
| `inventory_balances` | Data fitur FT-10 | Read / Insert / Update |
| `payment_allocations` | Data fitur FT-10 | Read / Insert / Update |
| `payments` | Data fitur FT-10 | Read / Insert / Update |
| `sale_items` | Data fitur FT-10 | Read / Insert / Update |
| `sales` | Data fitur FT-10 | Read / Insert / Update |
| `stock_movements` | Data fitur FT-10 | Append-only |

#### 4. Rekomendasi Teknis

1. Backend menghitung ulang seluruh harga dan total; dilarang memakai nilai kiriman klien.
2. Wajibkan `Idempotency-Key`; klaim key di dalam transaksi lewat unique constraint.
3. Split payment menghasilkan beberapa baris `payments` dengan alokasi per baris; total alokasi harus sama dengan `grand_total`.
4. Pembayaran tunai langsung `verified` oleh kasir; transfer dan QRIS manual `pending_verification`.
5. Simpan `sales.paid_total` sebagai total pembayaran recorded, `credit_total` sebagai nominal pending/tempo yang menjadi piutang, dan `change_amount` terpisah.
6. **Batas ke FT-11.** FT-10 hanya *membuat* baris `payments` beserta alokasi awalnya. Transisi status verifikasi, penolakan, pembalikan, dan pencatatan `payment_verification` adalah milik FT-11. FT-10 tidak boleh memverifikasi transfer/QRIS.
7. Jangan bersihkan keranjang sebelum hasil posting diketahui; sediakan endpoint pemeriksaan berbasis `request_id`.
8. Kunci `inventory_balances` baris terkait dalam urutan `product_id` naik untuk mencegah deadlock.

#### 5. Jebakan Implementasi

- Klien mengirim total harga — backend wajib menghitung ulang.
- Tidak memakai Idempotency-Key sehingga klik ganda membuat dua penjualan.
- Menganggap pembayaran recorded sama dengan verified sehingga pending ikut mengurangi piutang.
- Mencampur 'tempo' sebagai payment method — tempo adalah settlement type penjualan kredit.
- Menghapus keranjang setelah timeout padahal hasil posting belum diketahui.

#### 6. Open Questions

| OQ ID | Pertanyaan | Dampak | Status |
|---|---|---|---|
| OQ-05 | Lihat Bagian 6 | Implementasi FT-10 tidak dapat diverifikasi penuh | Terbuka |

#### 7. Task Checklist

- [ ] TSK-0073 &mdash; Tambahkan index dan constraint untuk tabel POS Checkout & Split Payment
- [ ] TSK-0074 &mdash; Implementasikan domain model & service POS Checkout & Split Payment
- [ ] TSK-0075 &mdash; Implementasikan route, controller & FormRequest POS Checkout & Split Payment
- [ ] TSK-0076 &mdash; Implementasikan authorization, permission & location scope POS Checkout & Split Payment
- [ ] TSK-0077 &mdash; Implementasikan error handling & domain error POS Checkout & Split Payment
- [ ] TSK-0078 &mdash; Tulis feature test POS Checkout & Split Payment
- [ ] TSK-0079 &mdash; Tulis boundary, concurrency & idempotency test POS Checkout & Split Payment
- [ ] TSK-0080 &mdash; Code review & Definition of Done POS Checkout & Split Payment

---

### [FT-11] Payment Recording & Verification

**Domain:** Financial Recording (sub-domain: Payment)  
**Phase:** PH-4 Point of Sale  
**Milestone:** MILESTONE 4.3: Payment Verification  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-PAY-001, FR-PAY-002, FR-PAY-003, FR-PAY-004, FR-PAY-005, FR-PAY-007, FR-PAY-008, FR-PAY-009, FR-PAY-010, FR-PAY-011, FR-PAY-012, FR-PAY-013, FR-CASH-003, FR-AUD-006  
**Owner:** TBD

#### 1. Deskripsi Singkat

Pencatatan pembayaran manual dengan status verifikasi. **Payment adalah kapabilitas Financial Recording, bukan sistem bisnis independen dan bukan payment gateway.** Fitur ini merekam uang yang diterima atau dibayar dan menghubungkannya ke transaksi sumbernya; ia tidak memproses, memindahkan, atau menyinkronkan uang.

Dipakai Finance sebagai verifikator, dan Kasir hanya untuk tunai yang ia terima langsung di laci. Hasil: hanya pembayaran `verified` yang diakui sebagai kas/bank masuk atau keluar dan boleh dialokasikan sebagai pelunasan.

**Batas tanggung jawab.** FT-11 memegang siklus hidup `payments` (record → verify/reject → reverse) beserta `payment_allocations`. FT-11 **tidak** memegang perhitungan saldo piutang atau utang, dan **tidak** menulis `cash_movements`. Keduanya dikonsumsi dari hilir: piutang/utang dihitung FT-12 dan FT-06 dari alokasi terverifikasi, sedangkan `cash_movements` ditulis FT-09 dan FT-15.

**Invariabel.** Pembayaran `pending_verification` atau `rejected` tidak mengurangi piutang, tidak menambah kas/bank terverifikasi, dan tidak dianggap lunas (KD-04, KD-06). Tempo adalah *settlement type* penjualan kredit, bukan metode pembayaran; nilai tempo tidak pernah menjadi baris `payments` melainkan `sales.credit_total` dan piutang (lihat T-18).

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| POST | `/payments` | `PaymentController@store` | Redirect + Idempotency-Key | `payments.create` | USULAN |
| POST | `/payments/{payment}/verify` | `PaymentVerificationController@store` | Redirect | `payments.verify` | USULAN |
| POST | `/payments/{payment}/reject` | `PaymentVerificationController@reject` | Redirect | `payments.verify` | USULAN |
| POST | `/payments/{payment}/reverse` | `PaymentController@reverse` | Redirect | `payments.reverse` | USULAN |
| POST | `/payments/{payment}/attachments` | `PaymentAttachmentController@store` | Redirect | `payments.attach` | USULAN |
| GET | `/payments/pending` | `PaymentController@pending` | Inertia page | `payments.verify` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `accounts` | Akun kas/bank tujuan pencatatan pembayaran | Read / Reference |
| `audit_events` | Jejak audit transisi status verifikasi | Append-only |
| `expenses` | Target alokasi pembayaran biaya | Read / Reference |
| `payment_allocations` | Alokasi pembayaran ke dokumen sumber | Read / Insert / Update |
| `payment_methods` | Metode pembayaran dan flag `requires_verification` | Read / Reference |
| `payment_verification` | Riwayat transisi status verifikasi, immutable | Insert / Read (append-only) |
| `payments` | Dokumen pembayaran: record → verify/reject → reverse | Read / Insert / Update |
| `refund_liabilities` | Target alokasi refund | Read / Reference |
| `sales` | Transaksi sumber penjualan dan piutang | Read / Reference |
| `supplier_invoices` | Transaksi sumber utang pemasok | Read / Reference |

**Catatan operasi.** FT-11 menulis `payments`, `payment_allocations`, `payment_verification`, dan `audit_events`. Tabel target alokasi (`sales`, `supplier_invoices`, `expenses`, `refund_liabilities`) hanya **dibaca** untuk validasi sisa tagihan; statusnya diperbarui oleh fitur pemiliknya setelah alokasi terverifikasi tersedia. FT-11 tidak menulis `cash_movements` maupun saldo piutang/utang.

`payment_verification` adalah entitas yang didefinisikan PRD §12.1 dan §12.3 serta CHANGELOG v1.2, namun **belum ada pada ERD PDF**. Sampai ERD diperbarui, struktur kolomnya diturunkan dari PRD: referensi ke `payments`, status asal dan status tujuan, aktor, waktu, dan alasan. Perbedaan ini dicatat sebagai T-21.

#### 4. Rekomendasi Teknis

1. `payments.status` bertipe enum `payment_status`, bukan varchar.
2. Verifikasi hanya menambah kas dan mengurangi piutang bila status menjadi `verified`.
3. Verifikasi menulis `payment_verification` dan `audit_events` untuk setiap transisi status; `verified_at` dan `verified_by` pada `payments` adalah nilai ringkas, bukan satu-satunya jejak.
4. Cegah alokasi ganda: verifikasi bersifat idempotent terhadap `payment_allocations` yang ada.
5. Kasir tidak boleh memverifikasi transfer/QRIS; hanya tunai yang ia terima langsung.
6. Lampiran bukti bersifat opsional; jangan blokir verifikasi tanpa lampiran.
7. Tidak ada route webhook, callback, atau sinkronisasi pembayaran.
8. **Referensi transaksi sumber.** ERD `payments` tidak memiliki `source_type`/`source_id`; hubungan ke transaksi sumber **hanya** melalui `payment_allocations`. Karena itu setiap `payments` wajib memiliki minimal satu alokasi sebelum boleh diverifikasi, dan `payment_allocations` dijaga CHECK tepat-satu-target (lihat T-08). Pembayaran tanpa alokasi bukan pelunasan dan tidak boleh dihitung sebagai pengurang piutang/utang.
9. **Arah pembayaran.** `payments.direction` (`payment_direction`) menentukan apakah pembayaran menambah atau mengurangi kas. Rekaman masuk dan keluar memakai tabel dan mekanisme verifikasi yang sama.
10. **Idempotency.** Verifikasi, penolakan, dan pembalikan bersifat idempotent: mengulang aksi pada status yang sama tidak menambah alokasi, tidak menggandakan `cash_movements`, dan tidak menulis transisi `payment_verification` duplikat.
11. **Reversal.** Pembatalan pembayaran `verified` memakai dokumen pembalik (`reversal_of_id`, `reversed_at`) dan membuka kembali sisa piutang/utang; baris asal tidak dihapus maupun diedit nilainya.
12. **Nama atribut.** PRD §12.3 memakai `recorded_at`/`recorded_by`; ERD memakai `paid_at`/`created_by`. Gunakan nama ERD sebagai acuan implementasi (lihat T-22).

#### 5. Jebakan Implementasi

- Menghitung pembayaran pending sebagai penerimaan kas.
- Mengizinkan kasir memverifikasi transfer/QRIS miliknya sendiri.
- Alokasi ganda ke invoice yang sama saat verifikasi diulang.
- Verifikasi tanpa record jejak audit transisi status.
- Menambahkan endpoint webhook/callback — dilarang oleh FR-PAY-010.
- Memperlakukan Payment sebagai sistem terpisah dengan basis data atau saldo sendiri, sehingga kas tercatat dua kali di luar `cash_movements`.
- Menulis `cash_movements` dari FT-11 — kepemilikan ada di FT-09 dan FT-15.
- Menghitung piutang/utang di dalam FT-11 — FT-11 hanya menyediakan alokasi terverifikasi untuk dikonsumsi FT-12 dan FT-06.
- Menyimpan nilai tempo sebagai baris `payments` sehingga piutang dianggap lunas (T-18).
- Memverifikasi pembayaran tanpa alokasi, lalu menghitungnya sebagai pelunasan.
- Mengedit atau menghapus baris pembayaran `verified` saat koreksi, bukan membuat dokumen pembalik.

#### 6. Open Questions

| OQ ID | Pertanyaan | Dampak | Status |
|---|---|---|---|
| OQ-10 | Lihat Bagian 6 | Implementasi FT-11 tidak dapat diverifikasi penuh | Terbuka |
| OQ-16 | Batas pasti kepemilikan `payment_verification`: tabel baru, atau cukup `audit_events` saja? PRD mendefinisikan entitas terpisah, ERD belum memuatnya. | Menentukan desain tabel pada TSK-0081 | Terbuka — Owner Decision Required |

#### 6b. Ketergantungan Antarfitur

| Arah | Fitur | Sifat ketergantungan |
|---|---|---|
| Prasyarat | FT-01 | Permission dan sesi untuk aksi verifikasi |
| Prasyarat | FT-03 | Master `accounts` dan `payment_methods` |
| Prasyarat | FT-16 | Mekanisme `audit_events` dan approval |
| Sumber data | FT-06 | `supplier_invoices` sebagai target alokasi utang |
| Sumber data | FT-10 | Baris `payments` hasil split payment checkout beserta alokasi awal |
| Sumber data | FT-12 | `sales` dan piutang sebagai target alokasi |
| Konsumen | FT-06 | Mengurangi utang pemasok dari alokasi terverifikasi |
| Konsumen | FT-12 | Menghitung sisa dan aging piutang dari alokasi terverifikasi |
| Konsumen | FT-09, FT-15 | Menulis `cash_movements` yang mereferensikan `payments` |
| Konsumen | FT-17, FT-18 | KPI Pembayaran Menunggu Verifikasi dan laporan |

**Arah panah berarti:** FT-11 menyediakan `payments` dan alokasi terverifikasi; fitur konsumen menghitung saldo dan menulis pergerakan kas. FT-11 tidak boleh bergantung balik pada FT-12 atau FT-15 untuk menentukan status verifikasi.

#### 7. Task Checklist

- [ ] TSK-0081 &mdash; Tambahkan index dan constraint untuk tabel Payment Recording & Verification
- [ ] TSK-0082 &mdash; Implementasikan domain model & service Payment Recording & Verification
- [ ] TSK-0083 &mdash; Implementasikan route, controller & FormRequest Payment Recording & Verification
- [ ] TSK-0084 &mdash; Implementasikan authorization, permission & location scope Payment Recording & Verification
- [ ] TSK-0085 &mdash; Implementasikan error handling & domain error Payment Recording & Verification
- [ ] TSK-0086 &mdash; Tulis feature test Payment Recording & Verification
- [ ] TSK-0087 &mdash; Tulis boundary, concurrency & idempotency test Payment Recording & Verification
- [ ] TSK-0088 &mdash; Code review & Definition of Done Payment Recording & Verification

---

### [FT-12] Sales — Credit, Receivables & Aging

**Domain:** Receivables  
**Phase:** PH-5 Finance  
**Milestone:** MILESTONE 5.1: Receivables  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-SAL-005, FR-SAL-006, FR-SAL-007, FR-SAL-008, FR-AR-001, FR-AR-002, FR-AR-003, FR-AR-004, FR-AR-005, FR-PAY-005, FR-CASH-004  
**Owner:** TBD

#### 1. Deskripsi Singkat

Penjualan kredit/tempo, pengecekan limit exposure, alokasi pembayaran terverifikasi, aging, dan write off. Dipakai Finance. Hasil: piutang per pelanggan akurat dan tidak terpengaruh pembayaran pending.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| GET | `/receivables` | `ReceivableController@index` | Inertia page | `receivables.view` | USULAN |
| GET | `/receivables/aging` | `ReceivableAgingController@index` | Inertia page | `receivables.view` | USULAN |
| POST | `/receivables/{customer}/write-off` | `ReceivableWriteOffController@store` | Redirect + Idempotency-Key | `receivables.writeoff` | USULAN |
| GET | `/api/receivables/{customer}/exposure` | `ReceivableController@exposure` | JSON | `receivables.view` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `credit_policies` | Data fitur FT-12 | Read / Insert / Update |
| `customer_credits` | Data fitur FT-12 | Read / Insert / Update |
| `customers` | Data fitur FT-12 | Read / Insert / Update / Reference |
| `payment_allocations` | Data fitur FT-12 | Read / Insert / Update |
| `payments` | Data fitur FT-12 | Read / Insert / Update |
| `refund_liabilities` | Data fitur FT-12 | Read / Insert / Update |
| `sales` | Data fitur FT-12 | Read / Insert / Update |

#### 4. Rekomendasi Teknis

1. Piutang = saldo awal + tagihan kredit − alokasi pembayaran verified − kredit retur.
2. Cek exposure kredit dengan lock pada baris `customers` sebelum posting penjualan kredit.
3. Aging dihitung pada tanggal laporan, bukan tanggal hari ini.
4. Kelebihan bayar hanya boleh menjadi `customer_credits` dengan dokumen, bukan piutang negatif.
5. Write off memerlukan approval dan menulis beban.
6. Cache saldo piutang boleh, tetapi checkout selalu memvalidasi ke tabel transaksi.

#### 5. Jebakan Implementasi

- Piutang dikurangi nominal pending sehingga terlihat lebih kecil dari kenyataan.
- Cek limit kredit tanpa lock sehingga dua transaksi serentak menembus limit.
- Aging dihitung ulang dari saldo terkini saat ini bukan per tanggal laporan.
- Kelebihan bayar menjadi piutang negatif tanpa dokumen saldo kredit.

#### 6. Open Questions

| OQ ID | Pertanyaan | Dampak | Status |
|---|---|---|---|
| OQ-05 | Lihat Bagian 6 | Implementasi FT-12 tidak dapat diverifikasi penuh | Terbuka |

#### 7. Task Checklist

- [ ] TSK-0089 &mdash; Tambahkan index dan constraint untuk tabel Sales — Credit, Receivables & Aging
- [ ] TSK-0090 &mdash; Implementasikan domain model & service Sales — Credit, Receivables & Aging
- [ ] TSK-0091 &mdash; Implementasikan route, controller & FormRequest Sales — Credit, Receivables & Aging
- [ ] TSK-0092 &mdash; Implementasikan authorization, permission & location scope Sales — Credit, Receivables & Aging
- [ ] TSK-0093 &mdash; Implementasikan error handling & domain error Sales — Credit, Receivables & Aging
- [ ] TSK-0094 &mdash; Tulis feature test Sales — Credit, Receivables & Aging
- [ ] TSK-0095 &mdash; Tulis boundary, concurrency & idempotency test Sales — Credit, Receivables & Aging
- [ ] TSK-0096 &mdash; Code review & Definition of Done Sales — Credit, Receivables & Aging

---

### [FT-13] Sales Return, Void & Refund

**Domain:** Returns  
**Phase:** PH-5 Finance  
**Milestone:** MILESTONE 5.2: Returns  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-RET-001, FR-RET-002, FR-RET-003, FR-RET-004, FR-RET-005, FR-RET-006, FR-RET-007, FR-RET-008, FR-RET-009, FR-RET-010, FR-RET-011, FR-RET-012, FR-RET-013, FR-COST-008, FR-COST-009, FR-COST-010, FR-PAY-013  
**Owner:** TBD

#### 1. Deskripsi Singkat

Retur jual dan beli, void transaksi, penukaran barang, serta refund. Dipakai Kasir, Gudang, dan Finance. Hasil: koreksi selalu tertaut ke dokumen asal tanpa menghapus histori.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| POST | `/sales/{sale}/returns` | `SaleReturnController@store` | Redirect + Idempotency-Key | `returns.create` | USULAN |
| POST | `/sales/{sale}/void` | `SaleVoidController@store` | Redirect + Idempotency-Key | `sales.void` | USULAN |
| POST | `/purchasing/{purchase}/returns` | `PurchaseReturnController@store` | Redirect + Idempotency-Key | `purchase.return` | USULAN |
| POST | `/refunds` | `RefundController@store` | Redirect + Idempotency-Key | `refunds.create` | USULAN |
| GET | `/returns` | `ReturnController@index` | Inertia page | `returns.view` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `customer_credit_allocations` | Data fitur FT-13 | Read / Insert / Update |
| `customer_credits` | Data fitur FT-13 | Read / Insert / Update |
| `purchase_return_items` | Data fitur FT-13 | Read / Insert / Update |
| `purchase_returns` | Data fitur FT-13 | Read / Insert / Update |
| `refund_liabilities` | Data fitur FT-13 | Read / Insert / Update |
| `sale_items` | Data fitur FT-13 | Read / Insert / Update |
| `sale_return_items` | Data fitur FT-13 | Read / Insert / Update |
| `sale_returns` | Data fitur FT-13 | Read / Insert / Update |
| `sales` | Data fitur FT-13 | Read / Insert / Update |
| `stock_movements` | Data fitur FT-13 | Append-only |
| `supplier_credit_allocations` | Data fitur FT-13 | Read / Insert / Update |
| `supplier_credits` | Data fitur FT-13 | Read / Insert / Update |

#### 4. Rekomendasi Teknis

1. Retur memakai snapshot harga dan HPP dari `sale_items` asal.
2. Retur rusak menambah `quarantine_quantity`, bukan `sellable_quantity`.
3. Retur terakhir mengambil sisa nilai agar total retur penuh sama dengan transaksi asal.
4. Void membuat dokumen pembalik; jangan menghapus baris asli.
5. Refund tidak boleh melebihi hak pelanggan setelah retur sebelumnya.
6. Transaksi periode closed ditolak; koreksi lewat periode berjalan.

#### 5. Jebakan Implementasi

- Retur memakai harga atau HPP master terbaru, bukan snapshot transaksi asal.
- Menambah stok tersedia untuk barang retur rusak.
- Void menghapus baris asli alih-alih membuat dokumen pembalik.
- Pembulatan retur terakhir tidak mengambil sisa sehingga total retur berbeda dari nilai asal.
- Refund melebihi hak pelanggan setelah memperhitungkan retur sebelumnya.

#### 6. Open Questions

Tidak ada OQ yang teridentifikasi.

#### 7. Task Checklist

- [ ] TSK-0097 &mdash; Tambahkan index dan constraint untuk tabel Sales Return, Void & Refund
- [ ] TSK-0098 &mdash; Implementasikan domain model & service Sales Return, Void & Refund
- [ ] TSK-0099 &mdash; Implementasikan route, controller & FormRequest Sales Return, Void & Refund
- [ ] TSK-0100 &mdash; Implementasikan authorization, permission & location scope Sales Return, Void & Refund
- [ ] TSK-0101 &mdash; Implementasikan error handling & domain error Sales Return, Void & Refund
- [ ] TSK-0102 &mdash; Tulis feature test Sales Return, Void & Refund
- [ ] TSK-0103 &mdash; Tulis boundary, concurrency & idempotency test Sales Return, Void & Refund
- [ ] TSK-0104 &mdash; Code review & Definition of Done Sales Return, Void & Refund

---

### [FT-14] Stocktake & Adjustment

**Domain:** Stocktake  
**Phase:** PH-3 Inventory & Valuation  
**Milestone:** MILESTONE 3.3: Stock Count  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-INV-008, FR-INV-009, FR-INV-010, FR-INV-011, FR-INV-012, FR-INV-013, FR-INV-014, FR-INV-015, FR-INV-016  
**Owner:** TBD

#### 1. Deskripsi Singkat

Sesi opname dengan penguncian lokasi, blind count, posting adjustment ber-approval, serta transfer antarlokasi P1. Dipakai Gudang dan Owner. Hasil: selisih fisik tercatat dengan alasan dan jejak audit.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| POST | `/stocktakes` | `StocktakeController@store` | Redirect | `stocktake.create` | USULAN |
| POST | `/stocktakes/{stocktake}/count` | `StocktakeCountController@store` | Redirect | `stocktake.count` | USULAN |
| POST | `/stocktakes/{stocktake}/post` | `StocktakeController@post` | Redirect + Idempotency-Key | `stocktake.post` | USULAN |
| POST | `/stocktakes/{stocktake}/cancel` | `StocktakeController@cancel` | Redirect | `stocktake.cancel` | USULAN |
| POST | `/inventory/transfers` | `StockTransferController@store` | Redirect + Idempotency-Key | `transfer.create` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `adjustment_items` | Data fitur FT-14 | Read / Insert / Update |
| `adjustments` | Data fitur FT-14 | Read / Insert / Update |
| `locations` | Data fitur FT-14 | Read / Insert / Update / Reference |
| `stock_movements` | Data fitur FT-14 | Append-only |
| `stock_transfer_items` | Data fitur FT-14 | Read / Insert / Update |
| `stock_transfers` | Data fitur FT-14 | Read / Insert / Update |
| `stocktake_items` | Data fitur FT-14 | Read / Insert / Update |
| `stocktakes` | Data fitur FT-14 | Read / Insert / Update |

#### 4. Rekomendasi Teknis

1. Kunci lokasi dicatat pada `locations.is_locked`, `locked_at`, dan `lock_reason`.
2. Selama locked, tolak seluruh mutasi lokasi termasuk checkout, penerimaan, dan transfer.
3. Status lock tampil di POS sebelum kasir bekerja.
4. Adjustment plus wajib nilai perolehan; adjustment minus memakai HPP berjalan.
5. Pembatalan sesi melepas lock tanpa mutasi.
6. Blind count menyembunyikan `system_quantity_snapshot` dari respon Gudang.

#### 5. Jebakan Implementasi

- Lokasi tetap menerima mutasi selama opname sehingga hasil hitung langsung basi.
- Status lock tidak terlihat di POS sehingga kasir gagal checkout tanpa penjelasan.
- Adjustment plus tanpa nilai perolehan sehingga rata-rata HPP rusak.
- Transfer menghapus stok asal dan menambah tujuan sekaligus pada satu posting.
- Membatalkan opname tanpa melepas lock.

#### 6. Open Questions

Tidak ada OQ yang teridentifikasi.

#### 7. Task Checklist

- [ ] TSK-0105 &mdash; Tambahkan index dan constraint untuk tabel Stocktake & Adjustment
- [ ] TSK-0106 &mdash; Implementasikan domain model & service Stocktake & Adjustment
- [ ] TSK-0107 &mdash; Implementasikan route, controller & FormRequest Stocktake & Adjustment
- [ ] TSK-0108 &mdash; Implementasikan authorization, permission & location scope Stocktake & Adjustment
- [ ] TSK-0109 &mdash; Implementasikan error handling & domain error Stocktake & Adjustment
- [ ] TSK-0110 &mdash; Tulis feature test Stocktake & Adjustment
- [ ] TSK-0111 &mdash; Tulis boundary, concurrency & idempotency test Stocktake & Adjustment
- [ ] TSK-0112 &mdash; Code review & Definition of Done Stocktake & Adjustment

---

### [FT-15] Expense & Cash Movement

**Domain:** Cash Management  
**Phase:** PH-5 Finance  
**Milestone:** MILESTONE 5.3: Operating Cost  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-EXP-001, FR-EXP-002, FR-EXP-003, FR-EXP-004, FR-EXP-005, FR-CASH-001, FR-CASH-002  
**Owner:** TBD

#### 1. Deskripsi Singkat

Pengakuan dan pembayaran biaya operasional, kategori kas nonoperasional, serta transfer antar akun internal. Dipakai Finance. Hasil: beban diakui sekali dan arus kas bersih tidak terdistorsi transfer internal.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| GET | `/expenses` | `ExpenseController@index` | Inertia page | `expenses.view` | USULAN |
| POST | `/expenses` | `ExpenseController@store` | Redirect | `expenses.create` | USULAN |
| POST | `/expenses/{expense}/pay` | `ExpensePaymentController@store` | Redirect + Idempotency-Key | `expenses.pay` | USULAN |
| POST | `/cash/transfers` | `CashTransferController@store` | Redirect + Idempotency-Key | `cash.transfer` | USULAN |
| GET | `/cash/accounts` | `CashAccountController@index` | Inertia page | `cash.view` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `accounts` | Data fitur FT-15 | Read / Insert / Update / Reference |
| `cash_movements` | Data fitur FT-15 | Read / Insert / Update |
| `expense_categories` | Data fitur FT-15 | Read / Insert / Update / Reference |
| `expenses` | Data fitur FT-15 | Read / Insert / Update |

#### 4. Rekomendasi Teknis

1. Pembelian barang dagang tidak boleh masuk kategori biaya operasional.
2. Transfer antar akun memposting dua sisi berpasangan dan dieliminasi dari total arus kas usaha.
3. Pengakuan biaya belum dibayar membentuk kewajiban; pembayaran tidak mengakui beban kedua.
4. Kategori kas nonoperasional (modal, pengambilan pribadi, pokok pinjaman) terpisah dari laba operasional.
5. Biaya disimpan dengan `recognition_date` dan tanggal pembayaran terpisah.
6. **Batas ke FT-11.** FT-15 menulis `cash_movements` dan mereferensikan `payments` lewat `cash_movements.payment_id`. FT-15 tidak membuat maupun memverifikasi `payments`; ia hanya mencatat pergerakan kas yang timbul dari pembayaran yang sudah `verified`.
7. Pergerakan kas nonpenjualan yang bukan pembayaran (setoran modal, pengambilan pribadi, transfer internal) tetap dicatat FT-15 tanpa baris `payments`.

#### 5. Jebakan Implementasi

- Pembelian barang dagang dicatat sebagai biaya operasional.
- Transfer internal ikut dihitung sebagai kas masuk dan keluar usaha.
- Pembayaran biaya yang sudah diakui menciptakan beban kedua.
- Pengambilan pribadi pemilik masuk laba operasional.

#### 6. Open Questions

Tidak ada OQ yang teridentifikasi.

#### 7. Task Checklist

- [ ] TSK-0113 &mdash; Tambahkan index dan constraint untuk tabel Expense & Cash Movement
- [ ] TSK-0114 &mdash; Implementasikan domain model & service Expense & Cash Movement
- [ ] TSK-0115 &mdash; Implementasikan route, controller & FormRequest Expense & Cash Movement
- [ ] TSK-0116 &mdash; Implementasikan authorization, permission & location scope Expense & Cash Movement
- [ ] TSK-0117 &mdash; Implementasikan error handling & domain error Expense & Cash Movement
- [ ] TSK-0118 &mdash; Tulis feature test Expense & Cash Movement
- [ ] TSK-0119 &mdash; Tulis boundary, concurrency & idempotency test Expense & Cash Movement
- [ ] TSK-0120 &mdash; Code review & Definition of Done Expense & Cash Movement

---

### [FT-16] Approval & Audit Trail

**Domain:** Audit  
**Phase:** PH-0 Platform Foundation  
**Milestone:** MILESTONE 0.2: Governance  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-AUD-001, FR-AUD-002, FR-AUD-003, FR-AUD-004, FR-AUD-005, FR-AUD-006  
**Owner:** TBD

#### 1. Deskripsi Singkat

Dokumen approval ber-alasan yang terikat isi dokumen, serta audit trail append-only untuk aksi sensitif. Dipakai Owner dan seluruh role pada aksi berisiko. Hasil: tidak ada aksi sensitif tanpa jejak.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| GET | `/approvals` | `ApprovalController@index` | Inertia page | `approvals.view` | USULAN |
| POST | `/approvals/{approval}/decide` | `ApprovalController@decide` | Redirect | `approvals.decide` | USULAN |
| GET | `/audit` | `AuditEventController@index` | Inertia page | `audit.view` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `approvals` | Data fitur FT-16 | Read / Insert / Update |
| `attachment_links` | Data fitur FT-16 | Read / Insert / Update |
| `attachments` | Data fitur FT-16 | Read / Insert / Update |
| `audit_events` | Data fitur FT-16 | Append-only |

#### 4. Rekomendasi Teknis

1. Approval menyimpan `subject_hash` dari isi dokumen; perubahan isi membatalkan approval.
2. `audit_events` append-only, tidak ada operasi update atau delete.
3. Jangan pernah menulis password, hash, atau token ke audit atau log.
4. Tulis approval dan audit pada transaksi yang sama dengan posting.
5. `subject_id` polimorfik tanpa FK: validasi keberadaan subjek di service layer (lihat T-06).
6. Catat kasus pembuat = penyetuju beserta alasannya.

#### 5. Jebakan Implementasi

- Approval hanya menyimpan ID tanpa hash isi sehingga perubahan dokumen tidak membatalkan approval.
- Audit bisa diubah pengguna operasional.
- Menyimpan password atau token di audit atau log.
- Approval dan audit ditulis di luar transaksi posting sehingga bisa hilang saat rollback.

#### 6. Open Questions

| OQ ID | Pertanyaan | Dampak | Status |
|---|---|---|---|
| OQ-15 | Lihat Bagian 6 | Implementasi FT-16 tidak dapat diverifikasi penuh | Terbuka |

#### 7. Task Checklist

- [ ] TSK-0121 &mdash; Tambahkan index dan constraint untuk tabel Approval & Audit Trail
- [ ] TSK-0122 &mdash; Implementasikan domain model & service Approval & Audit Trail
- [ ] TSK-0123 &mdash; Implementasikan route, controller & FormRequest Approval & Audit Trail
- [ ] TSK-0124 &mdash; Implementasikan authorization, permission & location scope Approval & Audit Trail
- [ ] TSK-0125 &mdash; Implementasikan error handling & domain error Approval & Audit Trail
- [ ] TSK-0126 &mdash; Tulis feature test Approval & Audit Trail
- [ ] TSK-0127 &mdash; Tulis boundary, concurrency & idempotency test Approval & Audit Trail
- [ ] TSK-0128 &mdash; Code review & Definition of Done Approval & Audit Trail

---

### [FT-17] Dashboard & KPI

**Domain:** Reporting  
**Phase:** PH-6 Reporting  
**Milestone:** MILESTONE 6.1: Dashboard  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-RPT-001, FR-RPT-002, FR-RPT-003, FR-RPT-004, FR-RPT-005, FR-RPT-006, FR-RPT-007  
**Owner:** TBD

#### 1. Deskripsi Singkat

Dashboard KPI dengan filter periode, lokasi, pelanggan, kategori, kasir, dan metode, termasuk kartu Pembayaran Menunggu Verifikasi. Dipakai Owner dan Admin. Hasil: pemilik melihat penjualan, laba, piutang, dan kas sebagai angka terpisah.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| GET | `/dashboard` | `DashboardController@index` | Inertia page | `dashboard.view` | USULAN |
| GET | `/api/dashboard/summary` | `DashboardApiController@summary` | JSON | `dashboard.view` | USULAN |
| GET | `/api/dashboard/drilldown` | `DashboardApiController@drilldown` | JSON | `dashboard.view` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `cash_movements` | Data fitur FT-17 | Read / Insert / Update |
| `expenses` | Data fitur FT-17 | Read / Insert / Update |
| `inventory_balances` | Data fitur FT-17 | Read / Insert / Update |
| `payment_allocations` | Data fitur FT-17 | Read / Insert / Update |
| `payments` | Data fitur FT-17 | Read / Insert / Update |
| `sales` | Data fitur FT-17 | Read / Insert / Update |
| `stock_movements` | Data fitur FT-17 | Append-only |

#### 4. Rekomendasi Teknis

1. Satu label tidak boleh mencampur omzet, laba, dan kas. Sediakan kartu Penjualan Neto, Laba Operasional, Arus Kas Bersih, dan Pembayaran Menunggu Verifikasi.
2. Basis tanggal tiap kartu harus eksplisit: tanggal posting, tanggal pengakuan, atau tanggal pembayaran terverifikasi.
3. Batas hari memakai Asia/Jakarta dengan rentang awal inklusif dan akhir eksklusif.
4. Setiap kartu dapat di-drill-down ke daftar dengan filter identik.
5. Cache dashboard boleh, tetapi tampilkan waktu pembaruan; checkout tidak memakai cache ini.
6. Hindari aggregation berulang: materialisasi ringkasan harian bila volume menuntut.

#### 5. Jebakan Implementasi

- Satu label ambigu 'pemasukan bersih' yang mencampur omzet, laba, dan kas.
- Arus kas memakai tanggal transaksi alih-alih tanggal pembayaran terverifikasi.
- Batas hari memakai UTC sehingga transaksi 00:00 WIB masuk tanggal yang salah.
- Kartu dashboard tidak dapat di-drill-down sehingga angkanya tidak bisa diverifikasi.

#### 6. Open Questions

| OQ ID | Pertanyaan | Dampak | Status |
|---|---|---|---|
| OQ-01 | Lihat Bagian 6 | Implementasi FT-17 tidak dapat diverifikasi penuh | Terbuka |

#### 7. Task Checklist

- [ ] TSK-0129 &mdash; Tambahkan index dan constraint untuk tabel Dashboard & KPI
- [ ] TSK-0130 &mdash; Implementasikan domain model & service Dashboard & KPI
- [ ] TSK-0131 &mdash; Implementasikan route, controller & FormRequest Dashboard & KPI
- [ ] TSK-0132 &mdash; Implementasikan authorization, permission & location scope Dashboard & KPI
- [ ] TSK-0133 &mdash; Implementasikan error handling & domain error Dashboard & KPI
- [ ] TSK-0134 &mdash; Tulis feature test Dashboard & KPI
- [ ] TSK-0135 &mdash; Tulis boundary, concurrency & idempotency test Dashboard & KPI
- [ ] TSK-0136 &mdash; Code review & Definition of Done Dashboard & KPI

---

### [FT-18] Reports & Export

**Domain:** Reporting  
**Phase:** PH-6 Reporting  
**Milestone:** MILESTONE 6.2: Reports  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-RPT-008, FR-RPT-009, FR-RPT-010, FR-RPT-011  
**Owner:** TBD

#### 1. Deskripsi Singkat

Dua belas laporan operasional dan ekspor XLSX, CSV, PDF yang menghormati permission dan berjalan asinkron untuk volume besar. Dipakai Owner, Finance, dan Gudang. Hasil: angka laporan cocok dengan dashboard dan ledger.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| GET | `/reports/{reportType}` | `ReportController@show` | Inertia page | `reports.view` | USULAN |
| POST | `/exports` | `ExportJobController@store` | Redirect | `reports.export` | USULAN |
| GET | `/exports/{export}` | `ExportJobController@show` | JSON | `reports.export` | USULAN |
| GET | `/exports/{export}/download` | `ExportJobController@download` | File | `reports.export` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `attachments` | Data fitur FT-18 | Read / Insert / Update |
| `expenses` | Data fitur FT-18 | Read / Insert / Update |
| `export_jobs` | Data fitur FT-18 | Read / Insert / Update |
| `payments` | Data fitur FT-18 | Read / Insert / Update |
| `sales` | Data fitur FT-18 | Read / Insert / Update |
| `stock_movements` | Data fitur FT-18 | Append-only |

#### 4. Rekomendasi Teknis

1. Ekspor menjalankan ulang query dengan filter yang sama seperti dashboard agar angkanya cocok.
2. Terapkan filter permission pada kolom, bukan hanya pada baris.
3. Amankan nilai berawalan `=`, `+`, `-`, `@` saat ekspor spreadsheet.
4. Jalankan ekspor besar lewat queue; hasil terbatas pemohon dan berkedaluwarsa.
5. Sertakan metadata: judul, periode, filter, basis tanggal, waktu pembuatan, identitas pengguna.
6. Gunakan streaming untuk file besar agar memori terkendali.

#### 5. Jebakan Implementasi

- Ekspor memuat kolom HPP untuk pengguna tanpa izin.
- Nilai berawalan '=' diekspor mentah sehingga menjadi formula injeksi di spreadsheet.
- Ekspor besar dijalankan sinkron sehingga request timeout.
- File ekspor dapat diunduh pengguna lain atau tidak kedaluwarsa.

#### 6. Open Questions

Tidak ada OQ yang teridentifikasi.

#### 7. Task Checklist

- [ ] TSK-0137 &mdash; Tambahkan index dan constraint untuk tabel Reports & Export
- [ ] TSK-0138 &mdash; Implementasikan domain model & service Reports & Export
- [ ] TSK-0139 &mdash; Implementasikan route, controller & FormRequest Reports & Export
- [ ] TSK-0140 &mdash; Implementasikan authorization, permission & location scope Reports & Export
- [ ] TSK-0141 &mdash; Implementasikan error handling & domain error Reports & Export
- [ ] TSK-0142 &mdash; Tulis feature test Reports & Export
- [ ] TSK-0143 &mdash; Tulis boundary, concurrency & idempotency test Reports & Export
- [ ] TSK-0144 &mdash; Code review & Definition of Done Reports & Export

---

### [FT-19] Master Data Import

**Domain:** Import & Export  
**Phase:** PH-1 Master & Pricing  
**Milestone:** MILESTONE 1.3: Import  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-IMP-001, FR-IMP-002, FR-IMP-003  
**Owner:** TBD

#### 1. Deskripsi Singkat

Impor master data via CSV dengan template, preview, validasi per baris, deteksi duplikat, dan posting atomik. Dipakai Admin. Hasil: data master masuk tanpa batch parsial.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| GET | `/imports` | `ImportBatchController@index` | Inertia page | `imports.view` | USULAN |
| POST | `/imports` | `ImportBatchController@store` | Redirect | `imports.create` | USULAN |
| POST | `/imports/{batch}/post` | `ImportBatchController@post` | Redirect + Idempotency-Key | `imports.post` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `barcodes` | Data fitur FT-19 | Read / Insert / Update |
| `customers` | Data fitur FT-19 | Read / Insert / Update / Reference |
| `import_batch_rows` | Data fitur FT-19 | Read / Insert / Update |
| `import_batches` | Data fitur FT-19 | Read / Insert / Update |
| `product_units` | Data fitur FT-19 | Read / Insert / Update |
| `products` | Data fitur FT-19 | Read / Insert / Update / Reference |
| `suppliers` | Data fitur FT-19 | Read / Insert / Update / Reference |

#### 4. Rekomendasi Teknis

1. Preview dan posting memakai validator yang sama.
2. Posting bersifat atomik: satu baris invalid membatalkan seluruh batch.
3. Deteksi duplikat terhadap data yang sudah ada dan terhadap baris lain dalam file.
4. Baca file sebagai UTF-8 dan tangani BOM.
5. Simpan `raw_data` dan `validation_errors` per baris untuk audit.

#### 5. Jebakan Implementasi

- Sebagian baris terposting padahal ada baris invalid.
- Preview dan posting memakai validasi berbeda sehingga baris lolos preview gagal saat posting.
- File dibaca dengan encoding salah sehingga karakter Indonesia rusak.

#### 6. Open Questions

Tidak ada OQ yang teridentifikasi.

#### 7. Task Checklist

- [ ] TSK-0145 &mdash; Tambahkan index dan constraint untuk tabel Master Data Import
- [ ] TSK-0146 &mdash; Implementasikan domain model & service Master Data Import
- [ ] TSK-0147 &mdash; Implementasikan route, controller & FormRequest Master Data Import
- [ ] TSK-0148 &mdash; Implementasikan authorization, permission & location scope Master Data Import
- [ ] TSK-0149 &mdash; Implementasikan error handling & domain error Master Data Import
- [ ] TSK-0150 &mdash; Tulis feature test Master Data Import
- [ ] TSK-0151 &mdash; Tulis boundary, concurrency & idempotency test Master Data Import
- [ ] TSK-0152 &mdash; Code review & Definition of Done Master Data Import

---

### [FT-20] Integrity Kernel — Atomicity, Idempotency, Locking, Numbering

**Domain:** Platform  
**Phase:** PH-0 Platform Foundation  
**Milestone:** MILESTONE 0.3: Transaction Kernel  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-INT-001, FR-INT-002, FR-INT-003, FR-INT-004, FR-INT-005, FR-INT-006, FR-INT-007, FR-INT-008, FR-INT-009, FR-INT-010, FR-INT-011, FR-INT-012, FR-SAL-002, FR-SAL-003, FR-SAL-004  
**Owner:** TBD

#### 1. Deskripsi Singkat

Kernel lintas fitur: transaksi database atomic, idempotency record, protokol lock berurutan, penomoran dokumen aman concurrency, penjagaan periode tertutup, dan transactional outbox. Dipakai seluruh operasi posting.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| NASA | `—` | `Service layer, bukan route` | — | `—` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `audit_events` | Data fitur FT-20 | Append-only |
| `business_periods` | Data fitur FT-20 | Read / Insert / Update |
| `document_sequences` | Data fitur FT-20 | Read / Insert / Update |
| `idempotency_records` | Data fitur FT-20 | Read / Insert / Update |

#### 4. Rekomendasi Teknis

1. Buat satu abstraksi transaksi posting yang dipakai seluruh service.
2. Klaim `idempotency_records` dengan unique constraint di dalam transaksi.
3. Dokumentasikan urutan lock: periode, shift, lokasi opname, customer, inventory row.
4. Retry deadlock terbatas dengan key yang sama.
5. Redis bukan penjaga tunggal konsistensi; database tetap otoritatif.
6. Outbox ditulis dalam transaksi dan dikirim worker setelah commit.

#### 5. Jebakan Implementasi

- Idempotency key diperiksa sebelum transaksi sehingga dua request serentak sama-sama lolos.
- Penomoran dokumen dengan MAX()+1 tanpa lock.
- Lock ordering berbeda antar service sehingga deadlock.
- Menjadikan Redis lock sebagai satu-satunya penjaga konsistensi uang dan stok.
- Posting ke periode closed tetap diterima.

#### 6. Open Questions

Tidak ada OQ yang teridentifikasi.

#### 7. Task Checklist

- [ ] TSK-0153 &mdash; Tambahkan index dan constraint untuk tabel Integrity Kernel — Atomicity, Idempotency, Locking, Numbering
- [ ] TSK-0154 &mdash; Implementasikan domain model & service Integrity Kernel — Atomicity, Idempotency, Locking, Numbering
- [ ] TSK-0155 &mdash; Implementasikan route, controller & FormRequest Integrity Kernel — Atomicity, Idempotency, Locking, Numbering
- [ ] TSK-0156 &mdash; Implementasikan authorization, permission & location scope Integrity Kernel — Atomicity, Idempotency, Locking, Numbering
- [ ] TSK-0157 &mdash; Implementasikan error handling & domain error Integrity Kernel — Atomicity, Idempotency, Locking, Numbering
- [ ] TSK-0158 &mdash; Tulis feature test Integrity Kernel — Atomicity, Idempotency, Locking, Numbering
- [ ] TSK-0159 &mdash; Tulis boundary, concurrency & idempotency test Integrity Kernel — Atomicity, Idempotency, Locking, Numbering
- [ ] TSK-0160 &mdash; Code review & Definition of Done Integrity Kernel — Atomicity, Idempotency, Locking, Numbering
- [ ] TSK-0169 &mdash; Sediakan trait/base service transaksi database (atomic posting)
- [ ] TSK-0170 &mdash; Implementasikan idempotency record & unique constraint
- [ ] TSK-0171 &mdash; Implementasikan protokol lock ordering terdokumentasi
- [ ] TSK-0172 &mdash; Implementasikan document_sequences dengan row lock
- [ ] TSK-0173 &mdash; Implementasikan guard periode tertutup
- [ ] TSK-0174 &mdash; Implementasikan transactional outbox + Redis queue worker

---

### [FT-21] Security Hardening & Operations

**Domain:** Platform  
**Phase:** PH-7 Hardening & Go Live  
**Milestone:** MILESTONE 7.1: Hardening  
**Prioritas:** P0  
**Status:** To Do  
**PRD Reference:** FR-SEC-004, FR-SEC-006, FR-SEC-007, FR-SEC-008, FR-OPS-001, FR-OPS-002, FR-OPS-003, FR-OPS-004, FR-OPS-005, FR-OPS-006, FR-POS-008, FR-POS-011, FR-POS-012  
**Owner:** TBD

#### 1. Deskripsi Singkat

Hardening akses HPP, isolasi cache, keamanan lampiran, backup dan uji restore, alert, log terstruktur, serta dukungan perangkat POS desktop-first. Dipakai DevOps dan seluruh role. Hasil: sistem layak operasional produksi.

#### 2. Ekspektasi API

| Method | Route/Endpoint | Controller Action | Response | Permission | Status |
|---|---|---|---|---|---|
| GET | `/attachments/{attachment}` | `AttachmentController@show` | File | `attachments.view` | USULAN |
| GET | `/health/live` | `HealthController@live` | JSON | `public` | USULAN |
| GET | `/health/ready` | `HealthController@ready` | JSON | `public` | USULAN |

Nama route, controller, dan permission adalah **USULAN**. Tidak ada endpoint yang sudah tersedia.

#### 3. Tabel Database

| Tabel | Fungsi dalam fitur | Operasi |
|---|---|---|
| `attachment_links` | Data fitur FT-21 | Read / Insert / Update |
| `attachments` | Data fitur FT-21 | Read / Insert / Update |
| `audit_events` | Data fitur FT-21 | Append-only |
| `export_jobs` | Data fitur FT-21 | Read / Insert / Update |

#### 4. Rekomendasi Teknis

1. HPP disaring di layer resource; jangan mengirim field ke payload lalu menyembunyikannya di UI.
2. Lampiran disimpan di disk privat dengan nama acak dan unduh lewat signed URL berbatas waktu.
3. Backup harian tidak memenuhi RPO 1 jam; gunakan WAL/incremental sesuai target.
4. Uji restore wajib menghasilkan bukti durasi dan data yang pulih.
5. Layout desktop-first; jangan klaim dukungan tablet tanpa acceptance criteria.
6. Health check memisahkan liveness dan readiness tanpa membocorkan detail internal.

#### 5. Jebakan Implementasi

- HPP ikut terkirim pada payload halaman produk untuk role Kasir.
- Lampiran disimpan pada direktori yang dapat mengeksekusi file.
- Backup harian diklaim memenuhi RPO 1 jam.
- Uji restore tidak pernah dijalankan sehingga backup tidak terbukti dapat dipakai.
- Mengklaim dukungan tablet tanpa acceptance criteria terukur.

#### 6. Open Questions

| OQ ID | Pertanyaan | Dampak | Status |
|---|---|---|---|
| OQ-03 | Lihat Bagian 6 | Implementasi FT-21 tidak dapat diverifikasi penuh | Terbuka |
| OQ-04 | Lihat Bagian 6 | Implementasi FT-21 tidak dapat diverifikasi penuh | Terbuka |

#### 7. Task Checklist

- [ ] TSK-0161 &mdash; Tambahkan index dan constraint untuk tabel Security Hardening & Operations
- [ ] TSK-0162 &mdash; Implementasikan domain model & service Security Hardening & Operations
- [ ] TSK-0163 &mdash; Implementasikan route, controller & FormRequest Security Hardening & Operations
- [ ] TSK-0164 &mdash; Implementasikan authorization, permission & location scope Security Hardening & Operations
- [ ] TSK-0165 &mdash; Implementasikan error handling & domain error Security Hardening & Operations
- [ ] TSK-0166 &mdash; Tulis feature test Security Hardening & Operations
- [ ] TSK-0167 &mdash; Tulis boundary, concurrency & idempotency test Security Hardening & Operations
- [ ] TSK-0168 &mdash; Code review & Definition of Done Security Hardening & Operations
- [ ] TSK-0175 &mdash; Siapkan bootstrap Laravel, Inertia, Tailwind, shadcn/ui & TypeScript strict
- [ ] TSK-0176 &mdash; Siapkan Docker compose (app, web, queue, PostgreSQL, Redis)
- [ ] TSK-0177 &mdash; Konfigurasi storage S3-compatible privat & validasi lampiran
- [ ] TSK-0178 &mdash; Implementasikan structured logging & health check
- [ ] TSK-0179 &mdash; Siapkan backup terjadwal & prosedur uji restore
- [ ] TSK-0180 &mdash; Konfigurasi pipeline CI: lint, static analysis, typecheck, test
- [ ] TSK-0181 &mdash; Verifikasi isolasi cache antar pengguna

---

## Bagian 4 &mdash; Task Breakdown

Seluruh 181 task berstatus **To Do**. Penerima dan tenggat dikosongkan karena belum ada sumber yang menetapkannya. Kolom Dependencies menunjuk Task ID lain; tidak ada dependency melingkar.

Struktur: Phase &rarr; Milestone &rarr; Feature &rarr; Task.

### MILESTONE 0.1: Platform Foundation

**Phase:** PH-0

#### FT-01 &mdash; Identity, Session & RBAC

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0001 | Tambahkan index dan constraint untuk tabel Identity, Session & RBAC | To Do | Tinggi | Fitur | &mdash; |
| TSK-0002 | Implementasikan domain model & service Identity, Session & RBAC | To Do | Tinggi | Fitur | TSK-0001 |
| TSK-0003 | Implementasikan route, controller & FormRequest Identity, Session & RBAC | To Do | Tinggi | Fitur | TSK-0002 |
| TSK-0004 | Implementasikan authorization, permission & location scope Identity, Session & RBAC | To Do | Tinggi | Security | TSK-0003 |
| TSK-0005 | Implementasikan error handling & domain error Identity, Session & RBAC | To Do | Tinggi | Fitur | TSK-0003 |
| TSK-0006 | Tulis feature test Identity, Session & RBAC | To Do | Tinggi | Testing | TSK-0004 |
| TSK-0007 | Tulis boundary, concurrency & idempotency test Identity, Session & RBAC | To Do | Tinggi | Testing | TSK-0006 |
| TSK-0008 | Code review & Definition of Done Identity, Session & RBAC | To Do | Tinggi | Testing | TSK-0007 |

---

### MILESTONE 0.2: Governance

**Phase:** PH-0

#### FT-16 &mdash; Approval & Audit Trail

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0121 | Tambahkan index dan constraint untuk tabel Approval & Audit Trail | To Do | Tinggi | Fitur | &mdash; |
| TSK-0122 | Implementasikan domain model & service Approval & Audit Trail | To Do | Tinggi | Fitur | TSK-0121 |
| TSK-0123 | Implementasikan route, controller & FormRequest Approval & Audit Trail | To Do | Tinggi | Fitur | TSK-0122 |
| TSK-0124 | Implementasikan authorization, permission & location scope Approval & Audit Trail | To Do | Tinggi | Security | TSK-0123 |
| TSK-0125 | Implementasikan error handling & domain error Approval & Audit Trail | To Do | Tinggi | Fitur | TSK-0123 |
| TSK-0126 | Tulis feature test Approval & Audit Trail | To Do | Tinggi | Testing | TSK-0124 |
| TSK-0127 | Tulis boundary, concurrency & idempotency test Approval & Audit Trail | To Do | Tinggi | Testing | TSK-0126 |
| TSK-0128 | Code review & Definition of Done Approval & Audit Trail | To Do | Tinggi | Testing | TSK-0127 |

---

### MILESTONE 0.3: Transaction Kernel

**Phase:** PH-0

#### FT-20 &mdash; Integrity Kernel — Atomicity, Idempotency, Locking, Numbering

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0153 | Tambahkan index dan constraint untuk tabel Integrity Kernel — Atomicity, Idempotency, Locking, Numbering | To Do | Tinggi | Fitur | &mdash; |
| TSK-0154 | Implementasikan domain model & service Integrity Kernel — Atomicity, Idempotency, Locking, Numbering | To Do | Tinggi | Fitur | TSK-0153 |
| TSK-0155 | Implementasikan route, controller & FormRequest Integrity Kernel — Atomicity, Idempotency, Locking, Numbering | To Do | Tinggi | Fitur | TSK-0154 |
| TSK-0156 | Implementasikan authorization, permission & location scope Integrity Kernel — Atomicity, Idempotency, Locking, Numbering | To Do | Tinggi | Security | TSK-0155 |
| TSK-0157 | Implementasikan error handling & domain error Integrity Kernel — Atomicity, Idempotency, Locking, Numbering | To Do | Tinggi | Fitur | TSK-0155 |
| TSK-0158 | Tulis feature test Integrity Kernel — Atomicity, Idempotency, Locking, Numbering | To Do | Tinggi | Testing | TSK-0156 |
| TSK-0159 | Tulis boundary, concurrency & idempotency test Integrity Kernel — Atomicity, Idempotency, Locking, Numbering | To Do | Tinggi | Testing | TSK-0158 |
| TSK-0160 | Code review & Definition of Done Integrity Kernel — Atomicity, Idempotency, Locking, Numbering | To Do | Tinggi | Testing | TSK-0159 |
| TSK-0169 | Sediakan trait/base service transaksi database (atomic posting) | To Do | Tinggi | Fitur | &mdash; |
| TSK-0170 | Implementasikan idempotency record & unique constraint | To Do | Tinggi | Fitur | &mdash; |
| TSK-0171 | Implementasikan protokol lock ordering terdokumentasi | To Do | Tinggi | Fitur | &mdash; |
| TSK-0172 | Implementasikan document_sequences dengan row lock | To Do | Tinggi | Fitur | &mdash; |
| TSK-0173 | Implementasikan guard periode tertutup | To Do | Tinggi | Fitur | &mdash; |
| TSK-0174 | Implementasikan transactional outbox + Redis queue worker | To Do | Sedang | DevOps/Infra | &mdash; |

---

### MILESTONE 1.1: Catalog Master

**Phase:** PH-1

#### FT-02 &mdash; Master Data — Product, Unit & Barcode

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0009 | Tambahkan index dan constraint untuk tabel Master Data — Product, Unit & Barcode | To Do | Tinggi | Fitur | &mdash; |
| TSK-0010 | Implementasikan domain model & service Master Data — Product, Unit & Barcode | To Do | Tinggi | Fitur | TSK-0009 |
| TSK-0011 | Implementasikan route, controller & FormRequest Master Data — Product, Unit & Barcode | To Do | Tinggi | Fitur | TSK-0010 |
| TSK-0012 | Implementasikan authorization, permission & location scope Master Data — Product, Unit & Barcode | To Do | Tinggi | Security | TSK-0011 |
| TSK-0013 | Implementasikan error handling & domain error Master Data — Product, Unit & Barcode | To Do | Tinggi | Fitur | TSK-0011 |
| TSK-0014 | Tulis feature test Master Data — Product, Unit & Barcode | To Do | Tinggi | Testing | TSK-0012 |
| TSK-0015 | Tulis boundary, concurrency & idempotency test Master Data — Product, Unit & Barcode | To Do | Tinggi | Testing | TSK-0014 |
| TSK-0016 | Code review & Definition of Done Master Data — Product, Unit & Barcode | To Do | Tinggi | Testing | TSK-0015 |

#### FT-03 &mdash; Master Data — Partner, Reference & Archive

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0017 | Tambahkan index dan constraint untuk tabel Master Data — Partner, Reference & Archive | To Do | Tinggi | Fitur | &mdash; |
| TSK-0018 | Implementasikan domain model & service Master Data — Partner, Reference & Archive | To Do | Tinggi | Fitur | TSK-0017 |
| TSK-0019 | Implementasikan route, controller & FormRequest Master Data — Partner, Reference & Archive | To Do | Tinggi | Fitur | TSK-0018 |
| TSK-0020 | Implementasikan authorization, permission & location scope Master Data — Partner, Reference & Archive | To Do | Tinggi | Security | TSK-0019 |
| TSK-0021 | Implementasikan error handling & domain error Master Data — Partner, Reference & Archive | To Do | Tinggi | Fitur | TSK-0019 |
| TSK-0022 | Tulis feature test Master Data — Partner, Reference & Archive | To Do | Tinggi | Testing | TSK-0020 |
| TSK-0023 | Tulis boundary, concurrency & idempotency test Master Data — Partner, Reference & Archive | To Do | Tinggi | Testing | TSK-0022 |
| TSK-0024 | Code review & Definition of Done Master Data — Partner, Reference & Archive | To Do | Tinggi | Testing | TSK-0023 |

---

### MILESTONE 1.2: Pricing Engine

**Phase:** PH-1

#### FT-04 &mdash; Pricing — Tier, Diskon & Harga Efektif

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0025 | Tambahkan index dan constraint untuk tabel Pricing — Tier, Diskon & Harga Efektif | To Do | Tinggi | Fitur | &mdash; |
| TSK-0026 | Implementasikan domain model & service Pricing — Tier, Diskon & Harga Efektif | To Do | Tinggi | Fitur | TSK-0025 |
| TSK-0027 | Implementasikan route, controller & FormRequest Pricing — Tier, Diskon & Harga Efektif | To Do | Tinggi | Fitur | TSK-0026 |
| TSK-0028 | Implementasikan authorization, permission & location scope Pricing — Tier, Diskon & Harga Efektif | To Do | Tinggi | Security | TSK-0027 |
| TSK-0029 | Implementasikan error handling & domain error Pricing — Tier, Diskon & Harga Efektif | To Do | Tinggi | Fitur | TSK-0027 |
| TSK-0030 | Tulis feature test Pricing — Tier, Diskon & Harga Efektif | To Do | Tinggi | Testing | TSK-0028 |
| TSK-0031 | Tulis boundary, concurrency & idempotency test Pricing — Tier, Diskon & Harga Efektif | To Do | Tinggi | Testing | TSK-0030 |
| TSK-0032 | Code review & Definition of Done Pricing — Tier, Diskon & Harga Efektif | To Do | Tinggi | Testing | TSK-0031 |

---

### MILESTONE 1.3: Import

**Phase:** PH-1

#### FT-19 &mdash; Master Data Import

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0145 | Tambahkan index dan constraint untuk tabel Master Data Import | To Do | Tinggi | Fitur | &mdash; |
| TSK-0146 | Implementasikan domain model & service Master Data Import | To Do | Tinggi | Fitur | TSK-0145 |
| TSK-0147 | Implementasikan route, controller & FormRequest Master Data Import | To Do | Tinggi | Fitur | TSK-0146 |
| TSK-0148 | Implementasikan authorization, permission & location scope Master Data Import | To Do | Tinggi | Security | TSK-0147 |
| TSK-0149 | Implementasikan error handling & domain error Master Data Import | To Do | Tinggi | Fitur | TSK-0147 |
| TSK-0150 | Tulis feature test Master Data Import | To Do | Tinggi | Testing | TSK-0148 |
| TSK-0151 | Tulis boundary, concurrency & idempotency test Master Data Import | To Do | Tinggi | Testing | TSK-0150 |
| TSK-0152 | Code review & Definition of Done Master Data Import | To Do | Tinggi | Testing | TSK-0151 |

---

### MILESTONE 2.1: Goods Inbound

**Phase:** PH-2

#### FT-05 &mdash; Purchasing — Purchase Document & Goods Receipt

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0033 | Tambahkan index dan constraint untuk tabel Purchasing — Purchase Document & Goods Receipt | To Do | Tinggi | Fitur | &mdash; |
| TSK-0034 | Implementasikan domain model & service Purchasing — Purchase Document & Goods Receipt | To Do | Tinggi | Fitur | TSK-0033 |
| TSK-0035 | Implementasikan route, controller & FormRequest Purchasing — Purchase Document & Goods Receipt | To Do | Tinggi | Fitur | TSK-0034 |
| TSK-0036 | Implementasikan authorization, permission & location scope Purchasing — Purchase Document & Goods Receipt | To Do | Tinggi | Security | TSK-0035 |
| TSK-0037 | Implementasikan error handling & domain error Purchasing — Purchase Document & Goods Receipt | To Do | Tinggi | Fitur | TSK-0035 |
| TSK-0038 | Tulis feature test Purchasing — Purchase Document & Goods Receipt | To Do | Tinggi | Testing | TSK-0036 |
| TSK-0039 | Tulis boundary, concurrency & idempotency test Purchasing — Purchase Document & Goods Receipt | To Do | Tinggi | Testing | TSK-0038 |
| TSK-0040 | Code review & Definition of Done Purchasing — Purchase Document & Goods Receipt | To Do | Tinggi | Testing | TSK-0039 |

---

### MILESTONE 2.2: Payables

**Phase:** PH-2

#### FT-06 &mdash; Supplier Invoice & Payables

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0041 | Tambahkan index dan constraint untuk tabel Supplier Invoice & Payables | To Do | Tinggi | Fitur | &mdash; |
| TSK-0042 | Implementasikan domain model & service Supplier Invoice & Payables | To Do | Tinggi | Fitur | TSK-0041 |
| TSK-0043 | Implementasikan route, controller & FormRequest Supplier Invoice & Payables | To Do | Tinggi | Fitur | TSK-0042 |
| TSK-0044 | Implementasikan authorization, permission & location scope Supplier Invoice & Payables | To Do | Tinggi | Security | TSK-0043 |
| TSK-0045 | Implementasikan error handling & domain error Supplier Invoice & Payables | To Do | Tinggi | Fitur | TSK-0043 |
| TSK-0046 | Tulis feature test Supplier Invoice & Payables | To Do | Tinggi | Testing | TSK-0044 |
| TSK-0047 | Tulis boundary, concurrency & idempotency test Supplier Invoice & Payables | To Do | Tinggi | Testing | TSK-0046 |
| TSK-0048 | Code review & Definition of Done Supplier Invoice & Payables | To Do | Tinggi | Testing | TSK-0047 |

---

### MILESTONE 3.1: Stock Core

**Phase:** PH-3

#### FT-07 &mdash; Inventory — Stock Ledger & Balance

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0049 | Tambahkan index dan constraint untuk tabel Inventory — Stock Ledger & Balance | To Do | Tinggi | Fitur | &mdash; |
| TSK-0050 | Implementasikan domain model & service Inventory — Stock Ledger & Balance | To Do | Tinggi | Fitur | TSK-0049 |
| TSK-0051 | Implementasikan route, controller & FormRequest Inventory — Stock Ledger & Balance | To Do | Tinggi | Fitur | TSK-0050 |
| TSK-0052 | Implementasikan authorization, permission & location scope Inventory — Stock Ledger & Balance | To Do | Tinggi | Security | TSK-0051 |
| TSK-0053 | Implementasikan error handling & domain error Inventory — Stock Ledger & Balance | To Do | Tinggi | Fitur | TSK-0051 |
| TSK-0054 | Tulis feature test Inventory — Stock Ledger & Balance | To Do | Tinggi | Testing | TSK-0052 |
| TSK-0055 | Tulis boundary, concurrency & idempotency test Inventory — Stock Ledger & Balance | To Do | Tinggi | Testing | TSK-0054 |
| TSK-0056 | Code review & Definition of Done Inventory — Stock Ledger & Balance | To Do | Tinggi | Testing | TSK-0055 |

---

### MILESTONE 3.2: Valuation

**Phase:** PH-3

#### FT-08 &mdash; Costing — Moving Weighted Average

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0057 | Tambahkan index dan constraint untuk tabel Costing — Moving Weighted Average | To Do | Tinggi | Fitur | &mdash; |
| TSK-0058 | Implementasikan domain model & service Costing — Moving Weighted Average | To Do | Tinggi | Fitur | TSK-0057 |
| TSK-0059 | Implementasikan route, controller & FormRequest Costing — Moving Weighted Average | To Do | Tinggi | Fitur | TSK-0058 |
| TSK-0060 | Implementasikan authorization, permission & location scope Costing — Moving Weighted Average | To Do | Tinggi | Security | TSK-0059 |
| TSK-0061 | Implementasikan error handling & domain error Costing — Moving Weighted Average | To Do | Tinggi | Fitur | TSK-0059 |
| TSK-0062 | Tulis feature test Costing — Moving Weighted Average | To Do | Tinggi | Testing | TSK-0060 |
| TSK-0063 | Tulis boundary, concurrency & idempotency test Costing — Moving Weighted Average | To Do | Tinggi | Testing | TSK-0062 |
| TSK-0064 | Code review & Definition of Done Costing — Moving Weighted Average | To Do | Tinggi | Testing | TSK-0063 |

---

### MILESTONE 3.3: Stock Count

**Phase:** PH-3

#### FT-14 &mdash; Stocktake & Adjustment

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0105 | Tambahkan index dan constraint untuk tabel Stocktake & Adjustment | To Do | Tinggi | Fitur | &mdash; |
| TSK-0106 | Implementasikan domain model & service Stocktake & Adjustment | To Do | Tinggi | Fitur | TSK-0105 |
| TSK-0107 | Implementasikan route, controller & FormRequest Stocktake & Adjustment | To Do | Tinggi | Fitur | TSK-0106 |
| TSK-0108 | Implementasikan authorization, permission & location scope Stocktake & Adjustment | To Do | Tinggi | Security | TSK-0107 |
| TSK-0109 | Implementasikan error handling & domain error Stocktake & Adjustment | To Do | Tinggi | Fitur | TSK-0107 |
| TSK-0110 | Tulis feature test Stocktake & Adjustment | To Do | Tinggi | Testing | TSK-0108 |
| TSK-0111 | Tulis boundary, concurrency & idempotency test Stocktake & Adjustment | To Do | Tinggi | Testing | TSK-0110 |
| TSK-0112 | Code review & Definition of Done Stocktake & Adjustment | To Do | Tinggi | Testing | TSK-0111 |

---

### MILESTONE 4.1: Shift Control

**Phase:** PH-4

#### FT-09 &mdash; Cashier Shift & Reconciliation

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0065 | Tambahkan index dan constraint untuk tabel Cashier Shift & Reconciliation | To Do | Tinggi | Fitur | &mdash; |
| TSK-0066 | Implementasikan domain model & service Cashier Shift & Reconciliation | To Do | Tinggi | Fitur | TSK-0065 |
| TSK-0067 | Implementasikan route, controller & FormRequest Cashier Shift & Reconciliation | To Do | Tinggi | Fitur | TSK-0066 |
| TSK-0068 | Implementasikan authorization, permission & location scope Cashier Shift & Reconciliation | To Do | Tinggi | Security | TSK-0067 |
| TSK-0069 | Implementasikan error handling & domain error Cashier Shift & Reconciliation | To Do | Tinggi | Fitur | TSK-0067 |
| TSK-0070 | Tulis feature test Cashier Shift & Reconciliation | To Do | Tinggi | Testing | TSK-0068 |
| TSK-0071 | Tulis boundary, concurrency & idempotency test Cashier Shift & Reconciliation | To Do | Tinggi | Testing | TSK-0070 |
| TSK-0072 | Code review & Definition of Done Cashier Shift & Reconciliation | To Do | Tinggi | Testing | TSK-0071 |

---

### MILESTONE 4.2: Checkout

**Phase:** PH-4

#### FT-10 &mdash; POS Checkout & Split Payment

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0073 | Tambahkan index dan constraint untuk tabel POS Checkout & Split Payment | To Do | Tinggi | Fitur | &mdash; |
| TSK-0074 | Implementasikan domain model & service POS Checkout & Split Payment | To Do | Tinggi | Fitur | TSK-0073 |
| TSK-0075 | Implementasikan route, controller & FormRequest POS Checkout & Split Payment | To Do | Tinggi | Fitur | TSK-0074 |
| TSK-0076 | Implementasikan authorization, permission & location scope POS Checkout & Split Payment | To Do | Tinggi | Security | TSK-0075 |
| TSK-0077 | Implementasikan error handling & domain error POS Checkout & Split Payment | To Do | Tinggi | Fitur | TSK-0075 |
| TSK-0078 | Tulis feature test POS Checkout & Split Payment | To Do | Tinggi | Testing | TSK-0076 |
| TSK-0079 | Tulis boundary, concurrency & idempotency test POS Checkout & Split Payment | To Do | Tinggi | Testing | TSK-0078 |
| TSK-0080 | Code review & Definition of Done POS Checkout & Split Payment | To Do | Tinggi | Testing | TSK-0079 |

---

### MILESTONE 4.3: Payment Verification

**Phase:** PH-4

#### FT-11 &mdash; Payment Recording & Verification

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0081 | Tambahkan index dan constraint untuk tabel Payment Recording & Verification | To Do | Tinggi | Fitur | &mdash; |
| TSK-0082 | Implementasikan domain model & service Payment Recording & Verification | To Do | Tinggi | Fitur | TSK-0081 |
| TSK-0083 | Implementasikan route, controller & FormRequest Payment Recording & Verification | To Do | Tinggi | Fitur | TSK-0082 |
| TSK-0084 | Implementasikan authorization, permission & location scope Payment Recording & Verification | To Do | Tinggi | Security | TSK-0083 |
| TSK-0085 | Implementasikan error handling & domain error Payment Recording & Verification | To Do | Tinggi | Fitur | TSK-0083 |
| TSK-0086 | Tulis feature test Payment Recording & Verification | To Do | Tinggi | Testing | TSK-0084 |
| TSK-0087 | Tulis boundary, concurrency & idempotency test Payment Recording & Verification | To Do | Tinggi | Testing | TSK-0086 |
| TSK-0088 | Code review & Definition of Done Payment Recording & Verification | To Do | Tinggi | Testing | TSK-0087 |

---

### MILESTONE 5.1: Receivables

**Phase:** PH-5

#### FT-12 &mdash; Sales — Credit, Receivables & Aging

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0089 | Tambahkan index dan constraint untuk tabel Sales — Credit, Receivables & Aging | To Do | Tinggi | Fitur | &mdash; |
| TSK-0090 | Implementasikan domain model & service Sales — Credit, Receivables & Aging | To Do | Tinggi | Fitur | TSK-0089 |
| TSK-0091 | Implementasikan route, controller & FormRequest Sales — Credit, Receivables & Aging | To Do | Tinggi | Fitur | TSK-0090 |
| TSK-0092 | Implementasikan authorization, permission & location scope Sales — Credit, Receivables & Aging | To Do | Tinggi | Security | TSK-0091 |
| TSK-0093 | Implementasikan error handling & domain error Sales — Credit, Receivables & Aging | To Do | Tinggi | Fitur | TSK-0091 |
| TSK-0094 | Tulis feature test Sales — Credit, Receivables & Aging | To Do | Tinggi | Testing | TSK-0092 |
| TSK-0095 | Tulis boundary, concurrency & idempotency test Sales — Credit, Receivables & Aging | To Do | Tinggi | Testing | TSK-0094 |
| TSK-0096 | Code review & Definition of Done Sales — Credit, Receivables & Aging | To Do | Tinggi | Testing | TSK-0095 |

---

### MILESTONE 5.2: Returns

**Phase:** PH-5

#### FT-13 &mdash; Sales Return, Void & Refund

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0097 | Tambahkan index dan constraint untuk tabel Sales Return, Void & Refund | To Do | Tinggi | Fitur | &mdash; |
| TSK-0098 | Implementasikan domain model & service Sales Return, Void & Refund | To Do | Tinggi | Fitur | TSK-0097 |
| TSK-0099 | Implementasikan route, controller & FormRequest Sales Return, Void & Refund | To Do | Tinggi | Fitur | TSK-0098 |
| TSK-0100 | Implementasikan authorization, permission & location scope Sales Return, Void & Refund | To Do | Tinggi | Security | TSK-0099 |
| TSK-0101 | Implementasikan error handling & domain error Sales Return, Void & Refund | To Do | Tinggi | Fitur | TSK-0099 |
| TSK-0102 | Tulis feature test Sales Return, Void & Refund | To Do | Tinggi | Testing | TSK-0100 |
| TSK-0103 | Tulis boundary, concurrency & idempotency test Sales Return, Void & Refund | To Do | Tinggi | Testing | TSK-0102 |
| TSK-0104 | Code review & Definition of Done Sales Return, Void & Refund | To Do | Tinggi | Testing | TSK-0103 |

---

### MILESTONE 5.3: Operating Cost

**Phase:** PH-5

#### FT-15 &mdash; Expense & Cash Movement

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0113 | Tambahkan index dan constraint untuk tabel Expense & Cash Movement | To Do | Tinggi | Fitur | &mdash; |
| TSK-0114 | Implementasikan domain model & service Expense & Cash Movement | To Do | Tinggi | Fitur | TSK-0113 |
| TSK-0115 | Implementasikan route, controller & FormRequest Expense & Cash Movement | To Do | Tinggi | Fitur | TSK-0114 |
| TSK-0116 | Implementasikan authorization, permission & location scope Expense & Cash Movement | To Do | Tinggi | Security | TSK-0115 |
| TSK-0117 | Implementasikan error handling & domain error Expense & Cash Movement | To Do | Tinggi | Fitur | TSK-0115 |
| TSK-0118 | Tulis feature test Expense & Cash Movement | To Do | Tinggi | Testing | TSK-0116 |
| TSK-0119 | Tulis boundary, concurrency & idempotency test Expense & Cash Movement | To Do | Tinggi | Testing | TSK-0118 |
| TSK-0120 | Code review & Definition of Done Expense & Cash Movement | To Do | Tinggi | Testing | TSK-0119 |

---

### MILESTONE 6.1: Dashboard

**Phase:** PH-6

#### FT-17 &mdash; Dashboard & KPI

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0129 | Tambahkan index dan constraint untuk tabel Dashboard & KPI | To Do | Tinggi | Fitur | &mdash; |
| TSK-0130 | Implementasikan domain model & service Dashboard & KPI | To Do | Tinggi | Fitur | TSK-0129 |
| TSK-0131 | Implementasikan route, controller & FormRequest Dashboard & KPI | To Do | Tinggi | Fitur | TSK-0130 |
| TSK-0132 | Implementasikan authorization, permission & location scope Dashboard & KPI | To Do | Tinggi | Security | TSK-0131 |
| TSK-0133 | Implementasikan error handling & domain error Dashboard & KPI | To Do | Tinggi | Fitur | TSK-0131 |
| TSK-0134 | Tulis feature test Dashboard & KPI | To Do | Tinggi | Testing | TSK-0132 |
| TSK-0135 | Tulis boundary, concurrency & idempotency test Dashboard & KPI | To Do | Tinggi | Testing | TSK-0134 |
| TSK-0136 | Code review & Definition of Done Dashboard & KPI | To Do | Tinggi | Testing | TSK-0135 |

---

### MILESTONE 6.2: Reports

**Phase:** PH-6

#### FT-18 &mdash; Reports & Export

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0137 | Tambahkan index dan constraint untuk tabel Reports & Export | To Do | Tinggi | Fitur | &mdash; |
| TSK-0138 | Implementasikan domain model & service Reports & Export | To Do | Tinggi | Fitur | TSK-0137 |
| TSK-0139 | Implementasikan route, controller & FormRequest Reports & Export | To Do | Tinggi | Fitur | TSK-0138 |
| TSK-0140 | Implementasikan authorization, permission & location scope Reports & Export | To Do | Tinggi | Security | TSK-0139 |
| TSK-0141 | Implementasikan error handling & domain error Reports & Export | To Do | Tinggi | Fitur | TSK-0139 |
| TSK-0142 | Tulis feature test Reports & Export | To Do | Tinggi | Testing | TSK-0140 |
| TSK-0143 | Tulis boundary, concurrency & idempotency test Reports & Export | To Do | Tinggi | Testing | TSK-0142 |
| TSK-0144 | Code review & Definition of Done Reports & Export | To Do | Tinggi | Testing | TSK-0143 |

---

### MILESTONE 7.1: Hardening

**Phase:** PH-7

#### FT-21 &mdash; Security Hardening & Operations

| Task ID | Nama Tugas | Status | Prioritas | Jenis | Dependencies |
|---|---|---|---|---|---|
| TSK-0161 | Tambahkan index dan constraint untuk tabel Security Hardening & Operations | To Do | Tinggi | Fitur | &mdash; |
| TSK-0162 | Implementasikan domain model & service Security Hardening & Operations | To Do | Tinggi | Fitur | TSK-0161 |
| TSK-0163 | Implementasikan route, controller & FormRequest Security Hardening & Operations | To Do | Tinggi | Fitur | TSK-0162 |
| TSK-0164 | Implementasikan authorization, permission & location scope Security Hardening & Operations | To Do | Tinggi | Security | TSK-0163 |
| TSK-0165 | Implementasikan error handling & domain error Security Hardening & Operations | To Do | Tinggi | Fitur | TSK-0163 |
| TSK-0166 | Tulis feature test Security Hardening & Operations | To Do | Tinggi | Testing | TSK-0164 |
| TSK-0167 | Tulis boundary, concurrency & idempotency test Security Hardening & Operations | To Do | Tinggi | Testing | TSK-0166 |
| TSK-0168 | Code review & Definition of Done Security Hardening & Operations | To Do | Tinggi | Testing | TSK-0167 |
| TSK-0175 | Siapkan bootstrap Laravel, Inertia, Tailwind, shadcn/ui & TypeScript strict | To Do | Tinggi | DevOps/Infra | &mdash; |
| TSK-0176 | Siapkan Docker compose (app, web, queue, PostgreSQL, Redis) | To Do | Tinggi | DevOps/Infra | &mdash; |
| TSK-0177 | Konfigurasi storage S3-compatible privat & validasi lampiran | To Do | Tinggi | Security | &mdash; |
| TSK-0178 | Implementasikan structured logging & health check | To Do | Sedang | DevOps/Infra | &mdash; |
| TSK-0179 | Siapkan backup terjadwal & prosedur uji restore | To Do | Tinggi | DevOps/Infra | &mdash; |
| TSK-0180 | Konfigurasi pipeline CI: lint, static analysis, typecheck, test | To Do | Sedang | DevOps/Infra | &mdash; |
| TSK-0181 | Verifikasi isolasi cache antar pengguna | To Do | Sedang | Security | &mdash; |

---

## Bagian 5 &mdash; Temuan Inkonsistensi

Klasifikasi: **Conflict** (aturan saling bertentangan), **Missing** (informasi belum tersedia), **Design Risk** (berpotensi menimbulkan masalah), **Recommendation** (perbaikan disarankan), **Owner Decision Required** (butuh keputusan pemilik produk).

Temuan di bawah diperoleh dari pembacaan PRD v1.2 dan ERD. PRD dan ERD **tidak diubah** oleh buku ini.

| ID | Temuan | Sumber | Dampak | Rekomendasi | Status |
|---|---|---|---|---|---|
| T-01 | PRD menyatakan pembayaran tunai `pending_verification` sampai diverifikasi (FR-PAY-002), tetapi keputusan Project Owner menyatakan tunai yang sudah diterima kasir boleh langsung `verified` oleh kasir. | PRD v1.2 FR-PAY-002 vs Keputusan Owner A | Kasir dapat diblokir menutup shift karena pembayaran tunai dianggap pending. | Terapkan keputusan Owner: tunai langsung `verified` oleh kasir, dengan `verified_by` = kasir dan `verified_at` = waktu terima. PRD perlu revisi pada FR-PAY-002 agar konsisten. | **Owner Decision Required** |
| T-02 | PRD menandai OQ-10 (kewajiban lampiran bukti) dan OQ-11 (tunai oleh kasir) sebagai terbuka, tetapi Owner sudah memutuskan keduanya. | PRD v1.2 §18 OQ-10, OQ-11 | Developer ragu apakah lampiran wajib. | Lampiran bersifat opsional; verifikasi tidak bergantung pada lampiran. PRD perlu menutup OQ-10 dan OQ-11. | **Owner Decision Required** |
| T-03 | Skema `payments.status` bertipe `payment_status`, sedangkan dokumen review menyebut pasangan `verified` vs `confirmed`. | ERD `payments.status`; review | Ambigu nilai enum yang harus diimplementasikan. | Gunakan nilai `pending_verification`, `verified`, `rejected` konsisten dengan PRD FR-PAY-002. Pastikan enum PostgreSQL memuat ketiganya. | **Missing** |
| T-04 | Split payment: PRD FR-POS-005 menyatakan alokasi pembayaran + kredit yang disetujui = total tagihan, sedangkan pembayaran pending tidak boleh mengurangi piutang. Semantik `paid_total` + `credit_total` belum eksplisit terhadap nominal pending. | PRD FR-POS-005, FR-PAY-003, FR-PAY-006; ERD `sales.paid_total`, `sales.credit_total` | Risiko piutang tercatat terlalu kecil karena nominal pending ikut dihitung sebagai pelunasan. | Definisikan: `paid_total` = seluruh pembayaran **recorded**; piutang = `grand_total` &minus; alokasi pembayaran **verified**. Nominal pending tetap menjadi piutang sampai diverifikasi. Dokumentasikan pada PRD dan SAD. | **Conflict** |
| T-05 | `held_carts.status` dan `refund_liabilities.status` bertipe `varchar` tanpa enum, berbeda dengan tabel lain yang memakai enum. | ERD `held_carts.status`, `refund_liabilities.status` | Nilai status tidak terbatas; rawan nilai liar dan sulit divalidasi. | Ganti menjadi enum tipe (`hold_status`, `refund_liability_status`) atau tambahkan CHECK constraint dengan daftar nilai tertutup. | **Recommendation** |
| T-06 | `approvals.subject_id` dan `attachment_links.entity_id` polimorfik tanpa foreign key. | ERD `approvals`, `attachment_links` | Subjek approval atau lampiran dapat menunjuk baris yang tidak ada. | Validasi keberadaan subjek di service layer dalam transaksi yang sama; tambahkan index pada `(entity_type, entity_id)`; pertimbangkan CHECK pada daftar `entity_type` yang diizinkan. | **Design Risk** |
| T-07 | Belum ada partial unique index yang menjamin satu shift open per terminal. | ERD `cashier_shifts`; PRD FR-SHF-001 | Dua shift dapat terbuka pada terminal yang sama. | Tambahkan `CREATE UNIQUE INDEX ... ON cashier_shifts (terminal_id) WHERE status = 'open'`. Wajib dibuat pada migration. | **Design Risk** |
| T-08 | `payment_allocations` dapat menunjuk `sale_id`, `supplier_invoice_id`, `expense_id`, dan `refund_liability_id` sekaligus; belum ada CHECK tepat-satu-target. | ERD `payment_allocations`; PRD FR-PAY-005 | Satu pembayaran dapat teralokasi ke beberapa jenis dokumen sekaligus sehingga piutang dan utang salah. | Tambahkan CHECK `num_nonnulls(sale_id, supplier_invoice_id, expense_id, refund_liability_id) = 1`. | **Design Risk** |
| T-09 | Aturan tepat satu satuan dasar per produk belum memiliki constraint. | ERD `product_units.is_base_unit`; PRD FR-MD-002 | Produk dapat memiliki nol atau lebih dari satu satuan dasar sehingga konversi gagal. | Tambahkan partial unique index pada `(product_id)` WHERE `is_base_unit = true`, plus CHECK faktor dasar = 1. | **Design Risk** |
| T-10 | `sellable_quantity + quarantine_quantity = base_quantity` pada `inventory_balances` belum dijaga constraint. | ERD `inventory_balances`; PRD FR-INV-004 | Total stok dapat berbeda dari jumlah komponennya. | Tambahkan CHECK ketiga kolom konsisten; jaga di service pada setiap mutasi. | **Design Risk** |
| T-11 | `stock_movements` dan `audit_events` secara konsep append-only, tetapi belum ada proteksi di level database. | ERD; PRD FR-INV-002, FR-AUD-002 | Histori dapat diubah atau dihapus, merusak audit. | Tanam revoke UPDATE/DELETE untuk role aplikasi, atau trigger penolakan; dokumentasikan pada SAD. | **Design Risk** |
| T-12 | PRD menyebut 189 FR pada changelog v1.2, namun changelog versi sebelumnya pada dokumen yang sama pernah menyebut angka berbeda. | PRD v1.2 §22 Changelog | Developer dan QA memakai angka acuan berbeda. | Gunakan 189 FR sebagai angka acuan tunggal; verifikasi ulang setiap kali PRD direvisi. | **Recommendation** |
| T-13 | Keputusan Owner menyatakan baseline P0 hanya barang kemasan, sedangkan PRD masih mencantumkan batch, kedaluwarsa, dan barang timbang sebagai P1 tanpa penegasan baseline. | Keputusan Owner E vs PRD §5.2 S-23, S-24 | Scope P0 dapat melebar tanpa disadari. | Tegaskan P0 hanya barang kemasan; biarkan S-23/S-24 di P1 tanpa mengubah prioritas. Catat pada PRD. | **Owner Decision Required** |
| T-14 | PRD FR-OPS-005 menyebut "responsif tablet" tanpa breakpoint atau acceptance criteria, sedangkan Owner memutuskan desktop-first dengan tablet bukan perangkat utama. | PRD FR-OPS-005, NFR-COMP-001 vs Keputusan Owner F | Klaim dukungan tablet tidak dapat diverifikasi. | Ubah menjadi desktop-first dengan lebar target minimum terukur; hapus klaim jaminan tablet. Tablet cukup *usable*, tanpa acceptance criteria utama. | **Owner Decision Required** |
| T-15 | Permission code belum didefinisikan secara eksplisit di PRD; PRD hanya memuat matriks aksi per role. | PRD §6.2 matriks otorisasi | Setiap developer dapat menulis nama permission berbeda. | Tetapkan daftar permission kanonik (`domain.action`) pada SAD; seluruh permission pada buku ini berlabel USULAN sampai daftar itu disetujui. | **Missing** |
| T-16 | PRD §12.1 menyebut `inventory_balance` (tunggal), ERD memakai `inventory_balances` (jamak). | PRD §12.1 vs ERD | Developer dapat membuat nama tabel berbeda. | Gunakan nama ERD `inventory_balances` sebagai acuan implementasi. | **Recommendation** |
| T-17 | PRD §18 menyebut tabel konseptual `cashier_shift` dan `approval` (tunggal), ERD memakai `cashier_shifts` dan `approvals`. | PRD §18 vs ERD | Nama tabel pada dokumentasi dan implementasi tidak seragam. | Gunakan nama ERD; perlakukan tabel PRD sebagai konseptual saja. | **Recommendation** |
| T-18 | Tempo masih tercantum sebagai nilai metode pembayaran pada `payments.method` pada rancangan konseptual PRD §12.3, padahal keputusan Owner memisahkan settlement type dari payment method. | PRD §12.3 vs Keputusan Owner B | Penjualan kredit dapat tercatat sebagai "sudah dibayar dengan tempo", merusak piutang. | `payments` hanya untuk pembayaran yang benar-benar diterima (tunai, transfer, QRIS). Tempo dicatat sebagai `sales.credit_total` + piutang, bukan baris pembayaran. | **Conflict** |
| T-19 | `sales.credit_total` dan `sales.paid_total` bertipe `numeric(20,0)` tanpa constraint hubungan dengan `grand_total`. | ERD `sales` | Total dapat tidak seimbang tanpa terdeteksi. | Tambahkan CHECK `paid_total + credit_total = grand_total` dan `grand_total = subtotal - diskon + biaya + pajak` sesuai definisi. | **Design Risk** |
| T-20 | Belum ada keputusan library decimal PHP (OQ-07), sedangkan seluruh perhitungan HPP bergantung padanya. | PRD OQ-07 | Pemilihan library dapat mengubah perilaku pembulatan. | Putuskan pada ADR sebelum FT-08 dimulai; sampai itu, FT-08 task implementasi berstatus Blocked. | **Owner Decision Required** |
| T-21 | PRD §12.1 dan §12.3 serta CHANGELOG v1.2 mendefinisikan entitas `payment_verification` sebagai entitas baru, tetapi ERD PDF tidak memuat tabel tersebut dan FT-11 semula tidak mencantumkannya pada tabel database. | PRD §12.1, §12.3, §22 vs ERD PDF | Riwayat transisi verifikasi tidak punya tempat penyimpanan yang disepakati; audit verifikasi berpotensi hilang. | FT-11 kini mencantumkan `payment_verification` sebagai tabel append-only dengan kolom diturunkan dari PRD. ERD perlu diperbarui agar konsisten. Keputusan struktur kolom final adalah Owner Decision. | **Missing** |
| T-22 | PRD §12.3 menamai atribut waktu/pembuat pembayaran sebagai `recorded_at` dan `recorded_by`, sedangkan ERD memakai `paid_at` dan `created_by`. | PRD §12.3 vs ERD `payments` | Dua nama untuk konsep yang sama; implementasi dapat membuat kolom duplikat. | Gunakan nama ERD `paid_at` dan `created_by` sebagai acuan implementasi; perlakukan nama PRD sebagai konseptual. Perbaikan nama pada PRD dicatat sebagai usulan, tidak diubah pada fase ini. | **Recommendation** |

---

## Bagian 6 &mdash; Keputusan Terbuka

### Keputusan Owner yang sudah dikonfirmasi

Keputusan berikut diberikan eksplisit oleh Project Owner dan **dipakai** oleh buku ini. Bukan OQ terbuka.

| ID | Keputusan | Sumber |
|---|---|---|
| KD-01 | Pembayaran tunai yang sudah diterima kasir boleh langsung berstatus `verified` oleh kasir, dengan `verified_by` dan `verified_at` tercatat | Owner A |
| KD-02 | Transfer bank dan QRIS dilakukan di luar aplikasi; pembayaran yang belum diverifikasi berstatus `pending_verification` | Owner B |
| KD-03 | Transaksi boleh diposting walaupun transfer/QRIS masih `pending_verification` | Owner B |
| KD-04 | Nominal pending tidak mengurangi piutang, tidak menambah kas/bank terverifikasi, dan tidak dianggap lunas | Owner B |
| KD-05 | Hanya pembayaran `verified` yang dapat dialokasikan sebagai pelunasan piutang dan dicatat sebagai penerimaan keuangan | Owner B |
| KD-06 | Pembayaran `rejected` tidak mengurangi piutang | Owner B |
| KD-07 | Bukti transfer/QRIS bersifat opsional; lampiran tidak wajib untuk mencatat maupun memverifikasi | Owner D |
| KD-08 | Baseline P0 hanya barang kemasan; batch, kedaluwarsa, dan barang timbang tetap P1 tanpa mengubah prioritas | Owner E |
| KD-09 | Aplikasi desktop-first; tablet bukan perangkat operasional utama | Owner F |

### OQ terbuka

| OQ ID | Pertanyaan | Fitur Terdampak | Pemutus | Status |
|---|---|---|---|---|
| OQ-01 | Baseline operasional aktual (jumlah SKU, transaksi per hari, pengguna, terminal, lokasi) belum diukur | FT-17, seluruh uji performa | Project Owner | Terbuka |
| OQ-02 | Pembagian dampak koreksi valuasi ketika barang sudah terjual dan invoice berbeda biaya | FT-05, FT-06, FT-08 | Project Owner + Finance | Terbuka &mdash; Blocker |
| OQ-03 | SLA ketersediaan belum disepakati | FT-21 | Project Owner | Terbuka |
| OQ-04 | Kebutuhan distributed tracing (OpenTelemetry) belum terbukti | FT-21 | Tech Lead | Terbuka |
| OQ-05 | Ambang diskon, ambang approval, dan ambang selisih kas per role | FT-04, FT-09, FT-10, FT-12 | Project Owner | Terbuka &mdash; Blocker |
| OQ-06 | Tarif dan komponen pajak yang menjadi bagian biaya perolehan | FT-05, FT-08 | Finance | Terbuka &mdash; Blocker |
| OQ-07 | Library decimal PHP yang dipilih | FT-08 | Tech Lead | Terbuka |
| OQ-08 | Algoritma hash password dan parameter | FT-01 | Tech Lead | Terbuka |
| OQ-09 | Driver queue dan mekanisme outbox | FT-20 | Tech Lead | Terbuka |
| OQ-12 | Kebijakan retensi dan akses data pribadi pelanggan | FT-01, FT-16 | Project Owner | Terbuka |
| OQ-13 | Jenis barang baseline &mdash; sebagian tertutup KD-08; sisa: konfirmasi produk P1 | FT-02 | Project Owner | Sebagian tertutup |
| OQ-14 | Jumlah toko, gudang, dan kasir yang dilayani | FT-07, FT-09 | Project Owner | Terbuka |
| OQ-15 | Batas nilai dan isi dokumen yang memerlukan approval berjenjang | FT-16 | Project Owner | Terbuka &mdash; Blocker |
| OQ-16 | Kepemilikan `payment_verification`: tabel terpisah atau cukup `audit_events`? PRD mendefinisikannya, ERD belum memuatnya | FT-11 | Project Owner + Tech Lead | Terbuka &mdash; Owner Decision Required |

### OQ yang ditutup oleh keputusan Owner

| OQ | Keputusan | Menjadi |
|---|---|---|
| OQ-10 | Bukti transfer/QRIS opsional | KD-07 |
| OQ-11 | Tunai boleh langsung `verified` oleh kasir | KD-01 |
| OQ-13 | Baseline P0 barang kemasan | KD-08 (sebagian; sisa konfirmasi P1) |

**Status PRD.** Sebagian penutupan ini sudah tercermin pada PRD v1.2, sebagian belum:

| Aspek | Status pada PRD v1.2 | Bukti |
|---|---|---|
| FR-PAY-002 (tunai langsung `verified` oleh kasir) | **Sudah** — kolom Status `Approved (Owner)` | PRD §7.9 |
| FR-PAY-011, FR-PAY-012 (QRIS/transfer manual) | **Sudah** — kolom Status `Approved (Owner)` | PRD §7.9 |
| FR-PAY-010 (tanpa gateway/webhook) | **Sudah** — kolom Status `Approved (Owner)` | PRD §7.9 |
| Tabel OQ-10 dan OQ-11 di §18 | **Belum** — masih `Open`, padahal keputusan sudah ada | PRD §18 |
| Kewajiban lampiran bukti pada FR-PAY-001 | **Belum** — belum ditegaskan opsional | PRD §7.9 vs KD-07 |

Sisa perbedaan ini dicatat sebagai T-01, T-02, dan T-13. Buku ini memakai keputusan Owner (KD-01, KD-07) sebagai acuan operasional sampai PRD direvisi.

---

## Bagian 7 &mdash; Pemetaan Requirement & Tabel

### 7.1 Functional Requirement &rarr; Fitur

| Fitur | Nama | Jumlah FR | FR |
|---|---|---|---|
| FT-01 | Identity, Session & RBAC | 6 | FR-SEC-001, FR-SEC-002, FR-SEC-003, FR-SEC-005, FR-SEC-009, FR-SEC-010 |
| FT-02 | Master Data — Product, Unit & Barcode | 6 | FR-MD-001, FR-MD-002, FR-MD-003, FR-MD-005, FR-MD-009, FR-MD-010 |
| FT-03 | Master Data — Partner, Reference & Archive | 3 | FR-MD-006, FR-MD-007, FR-MD-008 |
| FT-04 | Pricing — Tier, Diskon & Harga Efektif | 12 | FR-MD-004, FR-PRC-001, FR-PRC-002, FR-PRC-003, FR-PRC-004, FR-PRC-005, FR-PRC-006, FR-PRC-007, FR-PRC-008, FR-PRC-009, FR-PRC-010, FR-PRC-011 |
| FT-05 | Purchasing — Purchase Document & Goods Receipt | 7 | FR-PUR-001, FR-PUR-002, FR-PUR-003, FR-PUR-004, FR-PUR-008, FR-PUR-010, FR-PUR-007 |
| FT-06 | Supplier Invoice & Payables | 9 | FR-PUR-005, FR-PUR-006, FR-PUR-009, FR-PUR-011, FR-PUR-012, FR-AP-001, FR-AP-002, FR-AP-003, FR-AP-004 |
| FT-07 | Inventory — Stock Ledger & Balance | 8 | FR-INV-001, FR-INV-002, FR-INV-003, FR-INV-004, FR-INV-005, FR-INV-006, FR-INV-007, FR-COST-007 |
| FT-08 | Costing — Moving Weighted Average | 10 | FR-COST-001, FR-COST-002, FR-COST-003, FR-COST-004, FR-COST-005, FR-COST-006, FR-COST-011, FR-COST-012, FR-COST-013, FR-COST-014 |
| FT-09 | Cashier Shift & Reconciliation | 11 | FR-SHF-001, FR-SHF-002, FR-SHF-003, FR-SHF-004, FR-SHF-005, FR-SHF-006, FR-SHF-007, FR-SHF-008, FR-SHF-009, FR-SHF-010, FR-SHF-011 |
| FT-10 | POS Checkout & Split Payment | 15 | FR-POS-001, FR-POS-002, FR-POS-003, FR-POS-004, FR-POS-005, FR-POS-006, FR-POS-007, FR-POS-009, FR-POS-010, FR-POS-013, FR-POS-014, FR-POS-015, FR-PAY-006, FR-SAL-001, FR-SAL-004 |
| FT-11 | Payment Recording & Verification | 14 | FR-PAY-001, FR-PAY-002, FR-PAY-003, FR-PAY-004, FR-PAY-005, FR-PAY-007, FR-PAY-008, FR-PAY-009, FR-PAY-010, FR-PAY-011, FR-PAY-012, FR-PAY-013, FR-CASH-003, FR-AUD-006 |
| FT-12 | Sales — Credit, Receivables & Aging | 11 | FR-SAL-005, FR-SAL-006, FR-SAL-007, FR-SAL-008, FR-AR-001, FR-AR-002, FR-AR-003, FR-AR-004, FR-AR-005, FR-PAY-005, FR-CASH-004 |
| FT-13 | Sales Return, Void & Refund | 17 | FR-RET-001, FR-RET-002, FR-RET-003, FR-RET-004, FR-RET-005, FR-RET-006, FR-RET-007, FR-RET-008, FR-RET-009, FR-RET-010, FR-RET-011, FR-RET-012, FR-RET-013, FR-COST-008, FR-COST-009, FR-COST-010, FR-PAY-013 |
| FT-14 | Stocktake & Adjustment | 9 | FR-INV-008, FR-INV-009, FR-INV-010, FR-INV-011, FR-INV-012, FR-INV-013, FR-INV-014, FR-INV-015, FR-INV-016 |
| FT-15 | Expense & Cash Movement | 7 | FR-EXP-001, FR-EXP-002, FR-EXP-003, FR-EXP-004, FR-EXP-005, FR-CASH-001, FR-CASH-002 |
| FT-16 | Approval & Audit Trail | 6 | FR-AUD-001, FR-AUD-002, FR-AUD-003, FR-AUD-004, FR-AUD-005, FR-AUD-006 |
| FT-17 | Dashboard & KPI | 7 | FR-RPT-001, FR-RPT-002, FR-RPT-003, FR-RPT-004, FR-RPT-005, FR-RPT-006, FR-RPT-007 |
| FT-18 | Reports & Export | 4 | FR-RPT-008, FR-RPT-009, FR-RPT-010, FR-RPT-011 |
| FT-19 | Master Data Import | 3 | FR-IMP-001, FR-IMP-002, FR-IMP-003 |
| FT-20 | Integrity Kernel — Atomicity, Idempotency, Locking, Numbering | 15 | FR-INT-001, FR-INT-002, FR-INT-003, FR-INT-004, FR-INT-005, FR-INT-006, FR-INT-007, FR-INT-008, FR-INT-009, FR-INT-010, FR-INT-011, FR-INT-012, FR-SAL-002, FR-SAL-003, FR-SAL-004 |
| FT-21 | Security Hardening & Operations | 13 | FR-SEC-004, FR-SEC-006, FR-SEC-007, FR-SEC-008, FR-OPS-001, FR-OPS-002, FR-OPS-003, FR-OPS-004, FR-OPS-005, FR-OPS-006, FR-POS-008, FR-POS-011, FR-POS-012 |

Total FR terpetakan: **189 / 189**. Tidak ada FR tanpa fitur.

### 7.2 Tabel ERD &rarr; Fitur

| Tabel | Fitur yang memakai |
|---|---|
| `accounts` | FT-03, FT-11, FT-15 |
| `adjustment_items` | FT-14 |
| `adjustments` | FT-14 |
| `approvals` | FT-16 |
| `attachment_links` | FT-16, FT-21 |
| `attachments` | FT-16, FT-18, FT-21 |
| `audit_events` | FT-11, FT-16, FT-20, FT-21 |
| `barcodes` | FT-02, FT-19 |
| `business_periods` | FT-20 |
| `businesses` | FT-01 |
| `cash_movements` | FT-09, FT-15, FT-17 |
| `cashier_shifts` | FT-09 |
| `categories` | FT-02 |
| `cost_events` | FT-08 |
| `credit_policies` | FT-03, FT-12 |
| `customer_credit_allocations` | FT-13 |
| `customer_credits` | FT-12, FT-13 |
| `customer_groups` | FT-03, FT-04 |
| `customers` | FT-03, FT-04, FT-12, FT-19 |
| `document_sequences` | FT-05, FT-10, FT-20 |
| `expense_categories` | FT-03, FT-15 |
| `expenses` | FT-15, FT-17, FT-18 |
| `export_jobs` | FT-18, FT-21 |
| `goods_receipt_items` | FT-05 |
| `goods_receipts` | FT-05 |
| `held_cart_items` | FT-10 |
| `held_carts` | FT-10 |
| `idempotency_records` | FT-10, FT-20 |
| `import_batch_rows` | FT-19 |
| `import_batches` | FT-19 |
| `inventory_balances` | FT-07, FT-08, FT-10, FT-17 |
| `locations` | FT-01, FT-07, FT-09, FT-14 |
| `payment_allocations` | FT-06, FT-10, FT-11, FT-12, FT-17 |
| `payment_methods` | FT-03, FT-11 |
| `payment_verification` | FT-11 (didefinisikan PRD §12.1/§12.3; **belum ada pada ERD PDF** — lihat T-21) |
| `payments` | FT-06, FT-10, FT-11, FT-12, FT-17, FT-18 |
| `permissions` | FT-01 |
| `price_histories` | FT-04 |
| `price_lists` | FT-04 |
| `price_tiers` | FT-04 |
| `product_units` | FT-02, FT-04, FT-19 |
| `products` | FT-02, FT-07, FT-08, FT-19 |
| `purchase_documents` | FT-05 |
| `purchase_items` | FT-05 |
| `purchase_return_items` | FT-13 |
| `purchase_returns` | FT-13 |
| `receipt_traces` | FT-08 |
| `refund_liabilities` | FT-12, FT-13 |
| `role_permissions` | FT-01 |
| `roles` | FT-01 |
| `sale_items` | FT-10, FT-13 |
| `sale_return_items` | FT-13 |
| `sale_returns` | FT-13 |
| `sales` | FT-10, FT-12, FT-13, FT-17, FT-18 |
| `shift_reconciliations` | FT-09 |
| `stock_movements` | FT-07, FT-08, FT-10, FT-13, FT-14, FT-17, FT-18 |
| `stock_transfer_items` | FT-14 |
| `stock_transfers` | FT-14 |
| `stocktake_items` | FT-14 |
| `stocktakes` | FT-14 |
| `supplier_credit_allocations` | FT-13 |
| `supplier_credits` | FT-06, FT-13 |
| `supplier_invoice_items` | FT-06 |
| `supplier_invoice_receipt_items` | FT-06 |
| `supplier_invoices` | FT-06 |
| `suppliers` | FT-03, FT-05, FT-06, FT-19 |
| `terminals` | FT-01, FT-09 |
| `units` | FT-02 |
| `user_location_access` | FT-01 |
| `user_roles` | FT-01 |
| `users` | FT-01 |

Total tabel ERD terpetakan: **70 / 70**. Tabel belum dipakai: **tidak ada**.

### 7.3 Ringkasan Angka

| Item | Nilai |
|---|---|
| Phase (usulan) | 8 |
| Milestone | 20 |
| Fitur | 21 |
| Task | 181 |
| FR terpetakan | 189 / 189 |
| Tabel ERD terpetakan | 70 / 70 |
| Temuan inkonsistensi | 20 |
| OQ terbuka | 13 |
| Keputusan Owner terkonfirmasi | 9 |
