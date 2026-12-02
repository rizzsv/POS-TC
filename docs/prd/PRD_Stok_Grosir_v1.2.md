# PRD — Sistem Manajemen Stok dan Kasir Grosir

## 0. Document Control

| Field | Value |
|---|---|
| Document title | PRD Sistem Manajemen Stok dan Kasir Grosir |
| Product name | Sistem Manajemen Stok dan Kasir Grosir |
| Document ID | PRD-STOK |
| Version | 1.2 |
| Status | **Draft — menunggu persetujuan Project Owner** |
| Owner | **TBD** |
| Author | TBD |
| Reviewer | **TBD** |
| Created | 2 Desember 2026 (v1.1 lineage) |
| Last updated | 2 Desember 2026 |
| Revision date | 2 Desember 2026 |
| Target release | TBD |
| Supersedes | PRD v1.1 (`PRD_Stok_Grosir_v1.1.md`, arsip historis, tidak diubah) |
| Change basis | Keputusan eksplisit Project Owner: stack Laravel PHP + React + Inertia + PostgreSQL; pembayaran manual-only |

**Statement of authority.** Dokumen ini adalah *draft revisi*. Versi 1.2 berstatus Draft dan **belum disetujui**. Dokumen tidak boleh diperlakukan sebagai baseline implementasi sampai Project Owner memberikan persetujuan eksplisit. Status pada tabel ini tidak berubah tanpa persetujuan tertulis Project Owner.

**Revision basis.** Versi 1.2 disusun karena dua keputusan eksplisit Project Owner yang bertentangan dengan isi PRD v1.1:

1. **Stack final** — Backend Laravel PHP, frontend React + TypeScript + Inertia.js, database PostgreSQL, Redis, Laravel Modular Monolith. Menggantikan Next.js + Go.
2. **Pembayaran manual-only** — Sistem tidak memiliki payment gateway, payment processing, webhook, callback, maupun integrasi pembayaran otomatis dalam bentuk apa pun.

Kedua keputusan tersebut memiliki otoritas di atas isi PRD v1.1 yang bertentangan. Seluruh bagian PRD v1.1 yang terpengaruh telah direvisi. Bagian yang tidak terpengaruh dipertahankan substansinya.

---

## 1. Table of Contents

- [2. Executive Summary](#2-executive-summary)
- [3. Problem Statement](#3-problem-statement)
- [4. Objectives dan Measurable Outcomes](#4-objectives-dan-measurable-outcomes)
- [5. Scope dan Out of Scope](#5-scope-dan-out-of-scope)
- [6. User Roles dan Use Cases](#6-user-roles-dan-use-cases)
- [7. Functional Requirements](#7-functional-requirements)
- [8. Acceptance Criteria](#8-acceptance-criteria)
- [9. Non-Functional Requirements](#9-non-functional-requirements)
- [10. Business Rules](#10-business-rules)
- [11. Business Process dan Workflow](#11-business-process-dan-workflow)
- [12. Data dan Domain Concepts](#12-data-dan-domain-concepts)
- [13. Technical Constraints dan Technology Decisions](#13-technical-constraints-dan-technology-decisions)
- [14. Security dan Authorization Requirements](#14-security-dan-authorization-requirements)
- [15. Reporting Requirements](#15-reporting-requirements)
- [16. Integration Requirements](#16-integration-requirements)
- [17. UAT Scenarios](#17-uat-scenarios)
- [18. Open Questions](#18-open-questions)
- [19. Release Priorities](#19-release-priorities)
- [20. Requirement ID Mapping v1.1 → v1.2](#20-requirement-id-mapping-v11--v12)
- [21. Glossary](#21-glossary)
- [22. Changelog](#22-changelog)
- [23. Approval Record](#23-approval-record)

---

## 2. Executive Summary

Sistem Manajemen Stok dan Kasir Grosir adalah aplikasi web untuk usaha grosir yang mengelola pembelian, penerimaan barang, penjualan di titik kasir, persediaan multi-lokasi, HPP rata-rata bergerak, piutang, utang, kas, biaya, dan pelaporan keuangan dalam satu sumber data transaksional. Pengguna utamanya adalah Owner, Admin, petugas Gudang, Kasir, dan Finance pada satu badan usaha dengan satu atau beberapa lokasi penyimpanan.

Masalah yang diselesaikan: catatan stok yang terpisah dari fisik, HPP yang memakai harga beli terakhir sehingga laba salah, pembayaran pelanggan yang tercampur dengan omzet, harga grosir bertingkat yang tidak konsisten, dan retur atau pembatalan yang menghapus jejak transaksi. Sistem menutup celah tersebut dengan kartu stok sebagai sumber histori, snapshot HPP per transaksi, pemisahan tegas antara penjualan, piutang, penerimaan kas, dan arus kas, serta dokumen pembalik yang selalu tertaut ke dokumen asal.

Seluruh pembayaran dilakukan **di luar aplikasi** dan dicatat secara manual beserta status verifikasinya. Sistem tidak memproses, memindahkan, atau menyinkronkan uang.

---

## 3. Problem Statement

| Masalah operasional | Kondisi saat ini (Existing baseline) | Hasil yang harus disediakan sistem (Proposed) |
|---|---|---|
| Stok catatan berbeda dengan fisik | Tidak terukur pada dokumen sumber | Semua perubahan melalui kartu stok, opname, dan dokumen koreksi |
| Pembelian per dus dijual kembali per pcs | Tidak terukur | Konversi satuan konsisten pada pembelian, penjualan, harga, dan retur |
| Harga beli berubah tetapi laba memakai harga terakhir | Tidak terukur | HPP perpetual moving weighted average dengan snapshot transaksi |
| Pembayaran pelanggan bercampur dengan omzet | Tidak terukur | Penjualan, piutang, penerimaan pembayaran, dan arus kas terpisah |
| Harga grosir berbeda per volume dan pelanggan | Tidak terukur | Harga bertingkat, golongan pelanggan, dan batas diskon |
| Retur atau pembatalan menghapus jejak | Tidak terukur | Dokumen pembalik yang tetap tertaut ke transaksi asal |
| Barang menumpuk atau habis tanpa diketahui | Tidak terukur | Peringatan minimum stok, barang lambat bergerak, usulan pembelian |
| Pemilik sulit mengecek kasir | Tidak terukur | Shift, rekonsiliasi, akses terbatas, audit perubahan |

**Catatan kepatuhan dokumen.** Kolom "Existing baseline" pada PRD v1.1 hanya berisi pernyataan masalah tanpa angka. PRD v1.2 **tidak mengarang angka baseline**. Angka baseline operasional harus diukur pada Discovery (lihat OQ-01). Pengukuran yang belum dilakukan tidak boleh dinyatakan sebagai hasil.

---

## 4. Objectives dan Measurable Outcomes

### 4.1 Product objectives

| ID | Objective | Terkait |
|---|---|---|
| OBJ-01 | Menjamin setiap saldo stok dapat direkonsiliasi dengan ledger dan fisik | FR-INV-* |
| OBJ-02 | Menjamin HPP transaksi tidak berubah oleh pembelian berikutnya | FR-COST-* |
| OBJ-03 | Memisahkan omzet, piutang, penerimaan kas, dan arus kas | FR-FIN-*, FR-RPT-* |
| OBJ-04 | Mencegah transaksi ganda dan stok negatif pada operasi serentak | FR-INT-* |
| OBJ-05 | Menyediakan jejak audit atas aksi sensitif | FR-AUD-* |
| OBJ-06 | Mencatat seluruh pembayaran beserta status verifikasi manual | FR-PAY-* |

### 4.2 Measurable outcomes

| ID | Ukuran | Target | Metode pengukuran | Status |
|---|---|---|---|---|
| MO-01 | Selisih saldo SKU uji: stok awal + mutasi vs saldo akhir | 0 selisih, 0 selisih terhadap rekonsiliasi fisik | Rekonsiliasi otomatis pada dataset uji pilot | Proposed |
| MO-02 | Stok negatif pada uji transaksi serentak | 0 kejadian | Uji concurrency U07, U08 pada staging | Proposed |
| MO-03 | Checkout duplikat pada uji pengiriman ulang request | 0 kejadian | Uji idempotency U08, U09 | Proposed |
| MO-04 | Selisih nilai Dashboard vs detail vs ekspor dengan filter sama | 0 selisih di luar aturan pembulatan terdokumentasi | Uji rekonsiliasi U30 | Proposed |
| MO-05 | Median durasi checkout 10 baris | ≤ 60 detik (tidak termasuk waktu pelanggan membayar) | Pengukuran pada perangkat dan jaringan pilot | Proposed |
| MO-06 | Kelengkapan jejak transaksi | 100% transaksi posting tertelusuri ke pembuat, waktu, item, harga, HPP, pembayaran, mutasi | Query audit pada dataset uji | Proposed |
| MO-07 | Kebocoran nilai HPP ke role Kasir | 0 field HPP pada payload response | Uji U20, inspeksi payload | Proposed |

**Catatan kapasitas.** Angka kapasitas dan performa pada bagian 9 adalah *proposed assumptions*, bukan hasil pengujian. Tidak ada target di dokumen ini yang dinyatakan sudah tercapai.

---

## 5. Scope dan Out of Scope

### 5.1 In Scope

Baseline operasional: satu badan usaha, mata uang IDR, zona waktu bisnis Asia/Jakarta, beberapa pengguna dan terminal kasir online, barang milik sendiri, satu toko dengan satu atau beberapa lokasi penyimpanan. Data harus memiliki `location_id` sejak awal meskipun implementasi pertama memakai satu lokasi.

Jual beli barang kemasan menjadi baseline. Barang timbang dan penelusuran kedaluwarsa disiapkan sebagai opsi prioritas lanjutan.

### 5.2 Prioritas MoSCoW dan Release

| ID | Cakupan | MoSCoW | Release | Sumber |
|---|---|---|---|---|
| S-01 | Autentikasi, role, permission, pembatasan lokasi | Must | P0 | v1.1 §3, §4 |
| S-02 | Master data: produk, kategori, merek, satuan, barcode, harga, pemasok, pelanggan | Must | P0 | v1.1 §6 |
| S-03 | Multi-satuan dan konversi dengan snapshot faktor | Must | P0 | v1.1 §6 |
| S-04 | Harga grosir bertingkat dan golongan pelanggan | Must | P0 | v1.1 §7 |
| S-05 | POS: keranjang, barcode, pembayaran campuran, hold, struk | Must | P0 | v1.1 §9 |
| S-06 | Penjualan tunai dan tempo, piutang, alokasi pembayaran | Must | P0 | v1.1 §9, §10 |
| S-07 | Pembelian sederhana, penerimaan barang, invoice pemasok, pembayaran utang | Must | P0 | v1.1 §8 |
| S-08 | HPP perpetual moving weighted average dengan snapshot | Must | P0 | v1.1 §11 |
| S-09 | Persediaan: kartu stok, saldo, stok awal, karantina | Must | P0 | v1.1 §12 |
| S-10 | Retur penjualan, retur pembelian, void, dokumen pembalik | Must | P0 | v1.1 §13 |
| S-11 | Opname dengan penguncian lokasi | Must | P0 | v1.1 §12.1 |
| S-12 | Kas dan bank, biaya operasional, refund | Must | P0 | v1.1 §14 |
| S-13 | Shift kasir dan rekonsiliasi | Must | P0 | v1.1 §14.3 |
| S-14 | Dashboard dan laporan operasional | Must | P0 | v1.1 §15, §16 |
| S-15 | Impor master data CSV dengan preview dan validasi | Must | P0 | v1.1 §6 MD09 |
| S-16 | Audit trail dan approval | Must | P0 | v1.1 §4, §17 |
| S-17 | Idempotency dan posting atomik | Must | P0 | v1.1 §17, §20.6 |
| S-18 | Backup dan pemulihan teruji | Must | P0 | v1.1 §19.3 |
| S-19 | Purchase order formal dengan approval berjenjang | Should | P1 | v1.1 §8.2, §3 |
| S-20 | Transfer antarlokasi dengan status in transit | Should | P1 | v1.1 §12.2 |
| S-21 | Penjualan dengan pengiriman terpisah (sales order + delivery) | Should | P1 | v1.1 §3 |
| S-22 | Harga kontrak per pelanggan | Should | P1 | v1.1 §7.1 |
| S-23 | Batch dan tanggal kedaluwarsa | Should | P1 | v1.1 §3 |
| S-24 | Barang timbang dengan kuantitas desimal | Should | P1 | v1.1 §3 |
| S-25 | Uang muka pelanggan | Should | P1 | v1.1 §3 |
| S-26 | Rekonsiliasi bank dengan impor mutasi | Should | P1 | v1.1 §3 |
| S-27 | Cycle count dengan snapshot (alternatif opname lock) | Should | P1 | v1.1 §12.1 |
| S-28 | POS offline dengan sinkronisasi | Won't (P2) | — | v1.1 §3 P2 |
| S-29 | Marketplace integration | Won't (P2) | — | v1.1 §3 P2 |
| S-30 | Aplikasi native mobile | Won't (P2) | — | v1.1 §3 P2 |
| S-31 | Integrasi akuntansi dan perpajakan | Won't (P2) | — | v1.1 §3 P2 |
| S-32 | Multi perusahaan | Won't (P2) | — | v1.1 §3 P2 |
| S-33 | QRIS otomatis dan payment gateway | **Won't — Out of Scope permanen** | — | **Keputusan Owner** |

### 5.3 Out of Scope (tidak termasuk baseline)

Manufaktur, BOM, konsinyasi, serial number per unit, loyalty kompleks, payroll, general ledger lengkap, laporan pajak resmi, dan perhitungan laba bersih setelah seluruh pajak.

Rilis inti menggunakan POS yang menyerahkan barang saat checkout. Stok berkurang ketika transaksi diposting, termasuk penjualan tempo. Pemesanan yang dibayar sekarang tetapi dikirim kemudian memerlukan alur sales order dan delivery P1; alur tersebut **tidak boleh diakali** memakai transaksi POS yang belum menyerahkan barang.

### 5.4 Out of Scope permanen — Pembayaran Otomatis

Dikecualikan secara permanen berdasarkan keputusan Project Owner. Bukan P1, bukan P2.

- Payment gateway.
- Payment processing.
- Webhook pembayaran.
- Callback pembayaran.
- API credential payment provider.
- Sinkronisasi status pembayaran otomatis.
- Pemindahan uang melalui aplikasi.
- Integrasi QRIS otomatis.
- Integrasi transfer bank otomatis.

**QRIS manual tetap merupakan metode pembayaran yang sah** dan wajib tersedia di POS. Yang dikecualikan hanya integrasi otomatisnya.

---

## 6. User Roles dan Use Cases

### 6.1 Roles

| Role | Deskripsi | Catatan |
|---|---|---|
| Owner | Pemilik usaha. Otoritas tertinggi atas approval, harga, dan kebijakan | Minimal satu Owner aktif harus tersedia |
| Admin | Administrator operasional sesuai delegasi | Kewenangan dibatasi permission |
| Gudang | Petugas penerimaan, opname, dan mutasi fisik | Akses stok dan penerimaan |
| Kasir | Operator POS pada shift miliknya | Tidak menerima nilai HPP |
| Finance | Pengelola kas, bank, piutang, utang, biaya, dan laporan keuangan | Verifikator pembayaran manual |

Role dapat dikombinasikan melalui permission. Pembatasan lokasi, nominal, serta akses dokumen berlaku di backend dan ekspor. Menyembunyikan tombol bukan kontrol akses. Akun tidak boleh dipakai bersama.

### 6.2 Authorization matrix

| Aksi | Owner | Admin | Gudang | Kasir | Finance |
|---|---|---|---|---|---|
| User dan pengaturan | Kelola | Sesuai delegasi | Tidak | Tidak | Tidak |
| Produk, satuan, barcode | Kelola | Kelola | Lihat | Cari untuk POS | Lihat |
| Harga jual | Setujui | Kelola sesuai batas | Tidak | Lihat harga efektif | Lihat |
| Harga beli dan HPP | Lihat | Sesuai izin | Opsional | **Tidak** | Lihat |
| Pembelian dan penerimaan | Kelola | Buat pembelian | Terima barang | Tidak | Lihat |
| Opname dan adjustment | Setujui | Ajukan | Hitung dan ajukan | Tidak | Lihat nilai |
| Penjualan | Semua | Sesuai izin | Tidak | Buat di shift sendiri | Lihat |
| Diskon khusus, retur, void | Setujui | Sesuai limit | Inspeksi retur | Ajukan | Proses pembayaran balik |
| Piutang, utang, pembayaran | Kelola | Sesuai izin | Tidak | Terima pembayaran sesuai izin | Kelola |
| Verifikasi pembayaran nontunai | Kelola | Sesuai izin | Tidak | Tidak | Kelola |
| Laba, ekspor keuangan, audit | Semua | Sesuai izin | Stok saja | Shift sendiri | Keuangan |

Jika usaha kecil mengizinkan Owner menyetujui dokumennya sendiri, sistem tetap meminta alasan dan merekam bahwa pembuat serta penyetuju adalah orang yang sama. Approval sensitif mengacu pada nilai dan isi dokumen; perubahan sesudah approval membatalkan approval sebelumnya.

### 6.3 Use cases

| ID | User story |
|---|---|
| UC-01 | Sebagai **Kasir**, saya ingin memindai barcode dan menambah barang ke keranjang, supaya transaksi selesai tanpa mengetik manual. |
| UC-02 | Sebagai **Kasir**, saya ingin mencatat pembayaran campuran tunai dan transfer yang sudah dikonfirmasi, supaya pelanggan dapat membayar sebagian tunai dan sebagian transfer. |
| UC-03 | Sebagai **Finance**, saya ingin memverifikasi pembayaran transfer atau QRIS manual, supaya transaksi yang belum terverifikasi tidak dianggap lunas. |
| UC-04 | Sebagai **Gudang**, saya ingin menerima barang per satuan kemasan, supaya stok dasar bertambah sesuai faktor konversi. |
| UC-05 | Sebagai **Gudang**, saya ingin melakukan opname dengan lokasi terkunci, supaya tidak ada mutasi selama hitung fisik. |
| UC-06 | Sebagai **Finance**, saya ingin mengalokasikan pembayaran cicilan ke satu atau beberapa invoice, supaya sisa piutang akurat per invoice. |
| UC-07 | Sebagai **Owner**, saya ingin melihat penjualan neto, laba operasional, piutang, dan arus kas secara terpisah, supaya saya tidak menyamakan omzet dengan uang tersedia. |
| UC-08 | Sebagai **Admin**, saya ingin melihat kartu stok beserta dokumen sumbernya, supaya selisih stok dapat ditelusuri. |
| UC-09 | Sebagai **Owner**, saya ingin menyetujui adjustment dan write off dengan alasan tercatat, supaya tidak ada koreksi tanpa jejak. |
| UC-10 | Sebagai **Kasir**, saya ingin membuka dan menutup shift dengan modal kas, supaya kas laci dapat direkonsiliasi. |

---

## 7. Functional Requirements

**Konvensi.** Setiap requirement memiliki ID unik berformat `FR-<DOMAIN>-<NNN>`. Prioritas memakai MoSCoW dan selaras dengan release P0/P1/P2 pada bagian 5.2. Kolom *Source* merujuk ke bagian PRD v1.1. Acceptance criteria lengkap ada pada bagian 8. Requirement yang belum dapat diuji karena keputusan bisnis belum ada ditandai pada kolom Status.

Domain: `MD` Master Data, `PRC` Pricing, `PUR` Purchasing, `INV` Inventory, `COST` Costing, `POS` Point of Sale, `SAL` Sales, `RET` Returns, `PAY` Payment, `AR` Receivables, `AP` Payables, `CASH` Cash Management, `SHF` Shift, `EXP` Expense, `RPT` Reporting, `INT` Integrity, `SEC` Security, `AUD` Audit, `IMP` Import, `OPS` Operations.

### 7.1 Master Data (MD)

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-MD-001 | Sistem menyimpan identitas produk dengan SKU unik, nama, kategori, satuan dasar, dan status aktif/nonaktif; merek, foto, deskripsi, dan rak bersifat opsional | Must | P0 | v1.1 §6 MD01 | Approved-derivable |
| FR-MD-002 | Setiap SKU memiliki tepat satu satuan dasar dengan faktor konversi 1, dan nol atau lebih satuan tambahan dengan faktor bulat lebih besar dari 1 | Must | P0 | v1.1 §6 MD02 | Approved-derivable |
| FR-MD-003 | Sistem menyimpan barcode sebagai teks (bukan numerik) sehingga nol di depan tidak hilang, dan barcode unik lintas produk dan satuan | Must | P0 | v1.1 §6 MD03 | Approved-derivable |
| FR-MD-004 | Sistem menyimpan histori harga jual per satuan dan golongan pelanggan beserta waktu efektif dan pembuatnya | Must | P0 | v1.1 §6 MD04 | Approved-derivable |
| FR-MD-005 | Master produk menampilkan stok minimum, target, lokasi default, dan status boleh dijual; saldo stok tidak dapat diedit melalui master | Must | P0 | v1.1 §6 MD05 | Approved-derivable |
| FR-MD-006 | Sistem menyimpan data pemasok dengan kode, nama, kontak, alamat, termin default, dan status; nomor invoice pemasok dicegah duplikat dalam pemasok yang sama | Must | P0 | v1.1 §6 MD06 | Approved-derivable |
| FR-MD-007 | Sistem menyimpan data pelanggan dengan kode, nama, kontak, alamat, golongan, limit kredit, termin, dan status; tersedia pelanggan umum bawaan | Must | P0 | v1.1 §6 MD07 | Approved-derivable |
| FR-MD-008 | Sistem menyimpan referensi: kategori biaya, akun kas dan bank, metode pembayaran, alasan retur, alasan koreksi, terminal, dan lokasi | Must | P0 | v1.1 §6 MD08 | Approved-derivable |
| FR-MD-009 | Produk tanpa histori dapat dihapus jika tidak direferensikan; produk berhistori hanya dapat diarsipkan dan tetap tampil pada laporan historis | Must | P0 | v1.1 §6 MD10 | Approved-derivable |
| FR-MD-010 | Produk diarsipkan tidak dapat dijual baru, tetapi retur historis tetap diizinkan; barang retur produk arsip masuk karantina | Must | P0 | v1.1 §6 | Approved-derivable |

### 7.2 Pricing (PRC)

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-PRC-001 | Harga efektif ditentukan berurutan: harga aktif sesuai golongan pelanggan dan satuan; jika tidak ada, harga umum satuan tersebut | Must | P0 | v1.1 §7.1 | Approved-derivable |
| FR-PRC-002 | Dalam daftar harga terpilih, tier dengan batas minimum tertinggi yang terpenuhi menjadi harga efektif | Must | P0 | v1.1 §7.1 | Approved-derivable |
| FR-PRC-003 | Ambang tier dihitung dari total kuantitas SKU dan satuan yang sama dalam keranjang; pembelian DUS dan PCS tidak dicampur untuk mencapai tier | Must | P0 | v1.1 §7.1 | Approved-derivable |
| FR-PRC-004 | Tier tidak boleh memiliki ambang duplikat dalam daftar harga dan periode yang sama; periode aktif yang bertabrakan ditolak | Must | P0 | v1.1 §7.2 | Approved-derivable |
| FR-PRC-005 | Diskon baris dalam persen atau nominal dipilih salah satu; diskon invoice diterapkan setelah diskon baris | Must | P0 | v1.1 §7.2 | Approved-derivable |
| FR-PRC-006 | Diskon tidak boleh melampaui nilai barang; harga nol dan harga di bawah batas minimum mewajibkan permission khusus | Must | P0 | v1.1 §7.2 | Open — OQ-05 |
| FR-PRC-007 | Harga di bawah HPP memunculkan peringatan dan mewajibkan approval sesuai konfigurasi | Should | P0 | v1.1 §7.2 | Open — OQ-05 |
| FR-PRC-008 | Mengganti pelanggan menghitung ulang harga dan meminta konfirmasi sebelum menimpa override yang sudah disetujui | Must | P0 | v1.1 §7.2 | Approved-derivable |
| FR-PRC-009 | Harga divalidasi ulang saat posting; jika berbeda dari keranjang, checkout meminta review dan tidak mengubah harga secara diam-diam setelah pembayaran | Must | P0 | v1.1 §7.2 | Approved-derivable |
| FR-PRC-010 | Setelah posting, harga dan diskon bersifat tetap; koreksi memakai retur atau dokumen pembalik dengan transaksi pengganti | Must | P0 | v1.1 §7.2 | Approved-derivable |
| FR-PRC-011 | Harga kontrak per pelanggan memiliki prioritas lebih tinggi bila aktif | Should | P1 | v1.1 §7.1 | Approved-derivable |

### 7.3 Purchasing (PUR)

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-PUR-001 | Sistem membuat dokumen pembelian dengan nomor otomatis, pemasok, tanggal fisik, tanggal posting, referensi, item, qty, satuan, harga beli, diskon, ongkir, biaya perolehan, lampiran, dan catatan | Must | P0 | v1.1 §8.1 PB01 | Approved-derivable |
| FR-PUR-002 | Penerimaan dapat dilakukan sebagian; penerimaan kumulatif tidak boleh melebihi kuantitas order tanpa approval toleransi | Must | P0 | v1.1 §8.1 PB02 | Approved-derivable |
| FR-PUR-003 | Barang rusak dipisahkan dari barang layak jual; penerimaan yang ditolak tidak menambah stok tersedia | Must | P0 | v1.1 §8.1 PB03 | Approved-derivable |
| FR-PUR-004 | Penerimaan langsung wajib memiliki biaya perolehan yang disetujui; biaya nol hanya untuk barang gratis yang ditandai dan diberi alasan | Must | P0 | v1.1 §8.1 PB04 | Approved-derivable |
| FR-PUR-005 | Satu invoice pemasok dapat mencakup beberapa penerimaan; penerimaan dapat ditagih bertahap sampai jumlah dan nilai yang sah | Must | P0 | v1.1 §8.1 PB05 | Approved-derivable |
| FR-PUR-006 | Posting invoice pemasok tidak menambah stok; selisih harga atau biaya terhadap penerimaan ditangani sebagai koreksi valuasi terkendali | Must | P0 | v1.1 §8.1 PB06 | Approved-derivable |
| FR-PUR-007 | Sistem menampilkan qty dipesan, diterima, ditagih, diretur, dan saldo belum selesai per dokumen pembelian | Must | P0 | v1.1 §8.1 PB07 | Approved-derivable |
| FR-PUR-008 | Ongkir perolehan dialokasikan proporsional terhadap nilai beli bersih baris; biaya penjualan tidak dimasukkan sebagai biaya perolehan | Must | P0 | v1.1 §8.1 PB08 | Approved-derivable |
| FR-PUR-009 | Pembayaran parsial mengurangi utang dan akun kas atau bank; nomor referensi dan alokasi invoice wajib terlacak | Must | P0 | v1.1 §8.1 PB09 | Approved-derivable |
| FR-PUR-010 | Penerimaan sebelum invoice memakai nilai biaya disetujui sebagai nilai sementara dan menambah kewajiban barang diterima belum ditagih; saat invoice diposting, kewajiban direklasifikasi menjadi utang pemasok tanpa menggandakan beban atau persediaan | Must | P0 | v1.1 §8.2 | Approved-derivable |
| FR-PUR-011 | Jika barang sudah terjual dan invoice berbeda biaya, sistem memblokir perubahan biasa dan mewajibkan dokumen koreksi valuasi oleh Finance dengan approval Owner, yang memisahkan dampak ke persediaan tersisa dan penyesuaian HPP berdasarkan sisa kuantitas penerimaan yang ditelusuri | Must | P0 | v1.1 §8.2 | **Blocker — OQ-02** |
| FR-PUR-012 | Request pembelian, approval berjenjang, status order, dan pengukuran kinerja pemasok tersedia sebagai alur P1; alur penerimaan langsung tetap dapat dipakai dengan izin khusus | Should | P1 | v1.1 §8.2 | Approved-derivable |

### 7.4 Inventory (INV)

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-INV-001 | Setiap mutasi stok memiliki ID, SKU, lokasi, qty dasar bertanda, nilai bertanda, jenis mutasi, referensi sumber, waktu posting, tanggal fisik, pelaku, dan saldo setelah mutasi | Must | P0 | v1.1 §12 | Approved-derivable |
| FR-INV-002 | Stock ledger merupakan sumber histori seluruh mutasi persediaan; sumber mutasi mencakup stok awal, penerimaan, penjualan, retur, opname, dan adjustment | Must | P0 | v1.1 §12 | Approved-derivable |
| FR-INV-003 | Tablesaldo (`inventory_balance`) merupakan ringkasan saldo yang dijaga dalam transaksi database yang sama dengan penulisan ledger; saldo wajib dapat direkonsiliasi terhadap ledger dan bukan angka yang bebas diubah | Must | P0 | v1.1 §12, §18 | Approved-derivable |
| FR-INV-004 | Saldo fisik dipisahkan menjadi layak jual dan karantina; stok tersedia sama dengan stok layak jual dikurangi reservasi aktif, dan reservasi bernilai nol pada alur POS P0 | Must | P0 | v1.1 §12 | Approved-derivable |
| FR-INV-005 | Barang rusak, ditahan, atau di karantina tidak dapat dijual; nilai seluruh status persediaan tetap dapat ditelusuri sampai pelepasan atau write off | Must | P0 | v1.1 §12 | Approved-derivable |
| FR-INV-006 | Stok tidak boleh menjadi negatif pada operasi apa pun | Must | P0 | v1.1 §9.2 POS02 | Approved-derivable |
| FR-INV-007 | Kartu stok menampilkan saldo awal periode, seluruh masuk dan keluar, saldo akhir, dan tautan ke dokumen sumber | Must | P0 | v1.1 §12 | Approved-derivable |
| FR-INV-008 | Opname P0 mengunci lokasi selama hitung fisik dan posting; sistem menolak penerimaan, penjualan, dan mutasi terhadap lokasi terkunci | Must | P0 | v1.1 §12.1 | Approved-derivable |
| FR-INV-009 | Mode blind count dapat diaktifkan sehingga Gudang menghitung tanpa melihat saldo sistem, mengisi hasil, dan menjelaskan selisih | Must | P0 | v1.1 §12.1 | Approved-derivable |
| FR-INV-010 | Penguncian lokasi opname terlihat di POS sebelum kasir bekerja | Must | P0 | v1.1 §12.1 | Approved-derivable |
| FR-INV-011 | Pembatalan sesi opname sebelum posting melepaskan lock tanpa mutasi | Must | P0 | v1.1 §12.1 | Approved-derivable |
| FR-INV-012 | Adjustment plus atau minus wajib memiliki alasan dan approval; adjustment minus memakai HPP berjalan dan adjustment plus membutuhkan nilai perolehan yang disetujui serta memperbarui rata-rata | Must | P0 | v1.1 §12.1 | Approved-derivable |
| FR-INV-013 | Selisih opname bernilai dimasukkan ke laporan penyesuaian persediaan dan laba operasional sesuai kategori | Must | P0 | v1.1 §12.1 | Approved-derivable |
| FR-INV-014 | Transfer antarlokasi memiliki asal, tujuan, item, qty, pengirim, penerima, dan status in transit; pengiriman memindahkan nilai ke transit dan penerimaan mengeluarkan transit dengan nilai terbawa | Should | P1 | v1.1 §12.2 | Approved-derivable |
| FR-INV-015 | Perbedaan fisik pada transfer memerlukan dokumen selisih dan tidak boleh membuat stok tujuan bertambah dua kali | Should | P1 | v1.1 §12.2 | Approved-derivable |
| FR-INV-016 | Cycle count dengan snapshot dan rekonsiliasi mutasi tersedia sebagai alternatif bila bisnis tidak dapat menghentikan lokasi | Should | P1 | v1.1 §12.1 | Approved-derivable |

### 7.5 Costing (COST)

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-COST-001 | HPP menggunakan metode perpetual moving weighted average per SKU per lokasi dalam satuan dasar | Must | P0 | v1.1 §11.1 | Approved-derivable |
| FR-COST-002 | Nilai penerimaan sama dengan nilai barang setelah diskon ditambah biaya perolehan yang dialokasikan ditambah komponen pajak yang ditetapkan sebagai bagian biaya perolehan | Must | P0 | v1.1 §11.1 | Open — OQ-06 (tarif pajak) |
| FR-COST-003 | HPP rata-rata baru dihitung sebagai (nilai persediaan lama + nilai penerimaan) / (qty lama + qty diterima) | Must | P0 | v1.1 §11.1 | Approved-derivable |
| FR-COST-004 | HPP penjualan sama dengan qty dasar keluar dikali HPP rata-rata sesaat sebelum posting, dan disimpan sebagai snapshot pada transaksi | Must | P0 | v1.1 §11.1 | Approved-derivable |
| FR-COST-005 | Pembelian berikutnya tidak boleh mengubah HPP transaksi lama | Must | P0 | v1.1 §11.1 | Approved-derivable |
| FR-COST-006 | Saat stok menjadi nol, residu pembulatan nilai harus ditutup melalui aturan pembulatan terdokumentasi agar tidak tersisa nilai tanpa kuantitas | Must | P0 | v1.1 §11.1 | Approved-derivable |
| FR-COST-007 | Stok awal wajib memiliki qty dan nilai; stok positif tanpa biaya ditolak kecuali ditandai barang gratis dengan alasan sah | Must | P0 | v1.1 §11.3 | Approved-derivable |
| FR-COST-008 | Retur penjualan layak jual masuk kembali dengan HPP snapshot penjualan asal, dan rata-rata berjalan dihitung ulang dari nilai yang kembali | Must | P0 | v1.1 §11.3 | Approved-derivable |
| FR-COST-009 | Retur barang rusak tidak menambah stok tersedia; nilainya pindah ke persediaan karantina, lalu di-write off bila dimusnahkan | Must | P0 | v1.1 §11.3 | Approved-derivable |
| FR-COST-010 | Retur pemasok keluar dari persediaan pada HPP berjalan; kredit pemasok memakai nilai dokumen disetujui dan selisih dicatat sebagai selisih retur pembelian | Must | P0 | v1.1 §11.3 | Approved-derivable |
| FR-COST-011 | Kuantitas dan nilai resmi menggunakan decimal arithmetic tetap, bukan floating point, dengan presisi: qty 6 desimal, biaya per unit 8 desimal, nilai internal 4 desimal, nilai tagihan rupiah bulat | Must | P0 | v1.1 §11.3 | Approved-derivable |
| FR-COST-012 | Diskon invoice dan biaya alokasi dibagi proporsional; sisa pembulatan ditempatkan deterministik pada satu baris sehingga jumlah baris sama dengan header | Must | P0 | v1.1 §11.3 | Approved-derivable |
| FR-COST-013 | Tanggal fisik boleh dicatat mundur sebagai informasi; tanggal posting tidak boleh disisipkan ke urutan valuasi lampau pada P0, dan UI menjelaskan dampaknya | Must | P0 | v1.1 §11.3 | Approved-derivable |
| FR-COST-014 | Perubahan metode HPP di tengah periode atau penghitungan ulang histori bukan tindakan admin biasa dan memerlukan migrasi tervalidasi | Must | P0 | v1.1 §11.3 | Approved-derivable |

### 7.6 Point of Sale (POS)

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-POS-001 | Kasir dapat mencari produk berdasarkan SKU, nama, atau barcode; scan berulang menambah kuantitas satuan terkait | Must | P0 | v1.1 §9.2 POS01 | Approved-derivable |
| FR-POS-002 | Sistem memperingatkan kekurangan stok sebelum checkout dan menolak saat posting bila stok tidak cukup | Must | P0 | v1.1 §9.2 POS02 | Approved-derivable |
| FR-POS-003 | Keranjang dapat ditahan (hold) dan dilanjutkan oleh pengguna berizin; hold tidak mengurangi atau mereservasi stok | Must | P0 | v1.1 §9.2 POS03 | Approved-derivable |
| FR-POS-004 | Transaksi terhubung ke pelanggan; penjualan pelanggan umum tetap dapat berlangsung | Must | P0 | v1.1 §9.2 POS04 | Approved-derivable |
| FR-POS-005 | Jumlah alokasi seluruh baris pembayaran ditambah kredit yang disetujui sama dengan total tagihan | Must | P0 | v1.1 §9.2 POS05 | Approved-derivable |
| FR-POS-006 | Uang tunai yang diterima minimal sebesar alokasi tunai; kembalian hanya berasal dari uang tunai dan dicatat terpisah | Must | P0 | v1.1 §9.2 POS06 | Approved-derivable |
| FR-POS-007 | Pembayaran nontunai manual mewajibkan nomor referensi dan konfirmasi; pembayaran berstatus belum terverifikasi tidak dianggap lunas | Must | P0 | v1.1 §9.2 POS07 | **Diperketat oleh keputusan Owner** |
| FR-POS-008 | Sistem mendukung cetak struk termal 58 mm atau 80 mm sesuai perangkat pilot, nota A4, dan unduh PDF; reprint diberi tanda salinan | Must | P0 | v1.1 §9.2 POS08 | Approved-derivable |
| FR-POS-009 | Idempotency key memastikan satu checkout menghasilkan tepat satu transaksi, satu rangkaian mutasi stok, dan satu rangkaian pembayaran | Must | P0 | v1.1 §9.2 POS09 | Approved-derivable |
| FR-POS-010 | Jika hasil checkout tidak diketahui karena gangguan jaringan, sistem mencari berdasarkan request ID sebelum retry, dan keranjang tidak langsung dibersihkan | Must | P0 | v1.1 §9.2 POS10 | Approved-derivable |
| FR-POS-011 | Kegagalan printer tidak membatalkan penjualan yang sah; antrean cetak dapat dicoba kembali tanpa memposting ulang | Must | P0 | v1.1 §9.2 POS11 | Approved-derivable |
| FR-POS-012 | Histori penjualan dapat dicari berdasarkan nomor, tanggal, kasir, pelanggan, metode, status, SKU, dan lokasi | Must | P0 | v1.1 §9.2 POS12 | Approved-derivable |
| FR-POS-013 | Draft tidak memengaruhi keuangan; konfirmasi pembayaran manual menunjukkan siapa yang memverifikasi dan kapan | Must | P0 | v1.1 §9.2 | **Diperketat oleh keputusan Owner** |
| FR-POS-014 | Split payment didukung untuk pembayaran yang sudah dikonfirmasi | Must | P0 | v1.1 §9.1 langkah 6 | Approved-derivable |
| FR-POS-015 | POS P0 memerlukan koneksi; saat offline sistem menahan checkout dan menjelaskan bahwa transaksi belum diposting | Must | P0 | v1.1 §19.4 | Approved-derivable |

### 7.7 Sales (SAL)

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-SAL-001 | Posting penjualan menulis header, item, snapshot harga dan HPP, stock movement, pembayaran atau piutang, audit, dan penandaan request idempotent dalam satu transaksi database; jika satu bagian gagal, seluruhnya batal | Must | P0 | v1.1 §17 | Approved-derivable |
| FR-SAL-002 | Notifikasi dan pencetakan dilakukan setelah commit dan boleh diulang tanpa mengulang posting | Must | P0 | v1.1 §17 | Approved-derivable |
| FR-SAL-003 | Dokumen posted bersifat immutable; perubahan hanya melalui dokumen pembalik yang menciptakan entri lawan dan referensi ke dokumen asal | Must | P0 | v1.1 §17 | Approved-derivable |
| FR-SAL-004 | Nomor dokumen unik per jenis dan lingkup dengan penomoran atomik; nomor dokumen yang dibatalkan tetap terlacak dan tidak digunakan ulang | Must | P0 | v1.1 §17 | Approved-derivable |
| FR-SAL-005 | Status penjualan mencakup posted, partially returned, fully returned, dan reversed; status pembayaran dan status pemenuhan tidak digabung menjadi satu label | Must | P0 | v1.1 §17 | Approved-derivable |
| FR-SAL-006 | Penjualan tempo hanya untuk pelanggan terdaftar yang diizinkan kredit, dengan data jatuh tempo, limit, jumlah belum dibayar, dan status blokir | Must | P0 | v1.1 §10 | Approved-derivable |
| FR-SAL-007 | Sistem mengecek total exposure kredit pelanggan secara atomik termasuk transaksi serentak; kelebihan limit atau tunggakan yang melanggar kebijakan memerlukan approval | Must | P0 | v1.1 §10 | Approved-derivable |
| FR-SAL-008 | Penjualan dengan pengiriman terpisah (sales order dan delivery) tersedia pada P1 dan tidak menggantikan alur POS P0 | Should | P1 | v1.1 §3 | Approved-derivable |

### 7.8 Returns (RET)

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-RET-001 | Pembatalan draft tidak memiliki efek stok atau uang; jejak aktivitas dapat disimpan | Must | P0 | v1.1 §13 | Approved-derivable |
| FR-RET-002 | Void atas transaksi posted menggunakan dokumen pembalik dengan alasan dan approval, serta ditolak selama masih ada dependensi yang belum dibereskan | Must | P0 | v1.1 §13 | Approved-derivable |
| FR-RET-003 | Retur jual sebagian mereferensikan baris penjualan dan tidak boleh melebihi qty terjual dikurangi retur sebelumnya | Must | P0 | v1.1 §13 | Approved-derivable |
| FR-RET-004 | Retur jual layak jual menambah stok tersedia dengan HPP asal serta mengurangi penjualan dan HPP terkait | Must | P0 | v1.1 §13 | Approved-derivable |
| FR-RET-005 | Retur jual rusak masuk karantina dengan nilai asal; pemusnahan menghasilkan beban kerusakan yang terpisah | Must | P0 | v1.1 §13 | Approved-derivable |
| FR-RET-006 | Retur terhadap invoice yang masih terutang mengurangi piutang terkait; retur terhadap invoice yang sudah lunas membentuk kewajiban refund atau kredit pelanggan | Must | P0 | v1.1 §13 | Approved-derivable |
| FR-RET-007 | Retur beli mengurangi stok yang benar-benar dikembalikan; kredit pemasok mengurangi utang atau membentuk tagihan refund pemasok | Must | P0 | v1.1 §13 | Approved-derivable |
| FR-RET-008 | Barang tukar dicatat sebagai retur transaksi lama dan penjualan baru yang saling tertaut, dengan selisih pembayaran dihitung eksplisit | Must | P0 | v1.1 §13 | Approved-derivable |
| FR-RET-009 | Diskon dan komponen invoice pada retur dihitung dari alokasi transaksi asal, bukan harga master saat ini | Must | P0 | v1.1 §13 | Approved-derivable |
| FR-RET-010 | Pembulatan retur terakhir mengambil sisa nilai sehingga total retur penuh sama dengan transaksi asal | Must | P0 | v1.1 §13 | Approved-derivable |
| FR-RET-011 | Refund tidak boleh melebihi hak pelanggan setelah pembayaran, retur sebelumnya, dan saldo utang diperhitungkan | Must | P0 | v1.1 §13 | Approved-derivable |
| FR-RET-012 | Void penuh hanya diizinkan setelah alokasi pembayaran, retur, dan dependensi dibalik dengan benar | Must | P0 | v1.1 §13 | Approved-derivable |
| FR-RET-013 | Transaksi periode tertutup tidak dihapus atau dibalik mundur; koreksi dilakukan pada periode berjalan dengan referensi dokumen asal | Must | P0 | v1.1 §13 | Approved-derivable |

### 7.9 Payment (PAY) — Manual Only

**Prinsip.** Seluruh pembayaran terjadi di luar aplikasi. Sistem mencatat pembayaran dan status verifikasinya. Sistem tidak memproses, memindahkan, atau menyinkronkan uang.

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-PAY-001 | Sistem mencatat pembayaran dengan atribut minimum: nominal, metode pembayaran, akun terkait, referensi transaksi, waktu pencatatan, pembuat pencatatan, status verifikasi, waktu verifikasi, dan petugas verifikasi | Must | P0 | **Keputusan Owner** | Approved (Owner) |
| FR-PAY-002 | Status verifikasi pembayaran mencakup minimal: `pending_verification` dan `verified`; pembayaran tunai yang diterima langsung di laci dapat langsung berstatus `verified` oleh kasir | Must | P0 | **Keputusan Owner** | Approved (Owner) |
| FR-PAY-003 | Pembayaran berstatus `pending_verification` **tidak boleh** mengurangi piutang, **tidak boleh** mengubah status invoice menjadi lunas, dan **tidak boleh** dianggap sebagai penerimaan kas atau bank yang sah | Must | P0 | **Keputusan Owner** | Approved (Owner) |
| FR-PAY-004 | Verifikasi pembayaran hanya dapat dilakukan oleh role berizin dan merekam petugas serta waktu verifikasi secara immutable | Must | P0 | **Keputusan Owner** | Approved (Owner) |
| FR-PAY-005 | Sistem mendukung pembayaran parsial dan pembayaran cicilan dengan alokasi eksplisit ke satu atau beberapa invoice | Must | P0 | v1.1 §10 | Approved-derivable |
| FR-PAY-006 | Sistem mendukung split payment dalam satu transaksi dengan alokasi per baris pembayaran | Must | P0 | v1.1 §9.1 | Approved-derivable |
| FR-PAY-007 | Pembayaran tidak boleh melebihi sisa tagihan; kelebihan hanya menjadi kredit pelanggan melalui fitur saldo kredit dengan bukti, bukan piutang negatif tanpa penjelasan | Must | P0 | v1.1 §10 | Approved-derivable |
| FR-PAY-008 | Pembatalan pembayaran memakai dokumen pembalik dan membuka kembali sisa piutang atau utang | Must | P0 | v1.1 §14.1 | Approved-derivable |
| FR-PAY-009 | Referensi eksternal yang sama dicegah dicatat berulang sesuai kombinasi akun dan metode | Must | P0 | v1.1 §14.1 | Approved-derivable |
| FR-PAY-010 | Sistem tidak menyediakan payment gateway, payment processing, webhook, callback, kredensial provider pembayaran, maupun sinkronisasi status pembayaran otomatis | Must | P0 | **Keputusan Owner** | Approved (Owner) |
| FR-PAY-011 | QRIS manual merupakan metode pembayaran yang sah dan tetap tersedia sebagai pilihan di POS; verifikasinya dilakukan manual | Must | P0 | **Keputusan Owner** | Approved (Owner) |
| FR-PAY-012 | Transfer bank dilakukan di luar sistem dan wajib diverifikasi manual sebelum dianggap sah | Must | P0 | **Keputusan Owner** | Approved (Owner) |
| FR-PAY-013 | Refund kepada pelanggan tetap dicatat sebagai kas keluar terpisah dengan referensi ke transaksi atau retur asal | Must | P0 | v1.1 §13, §14.1 | Approved-derivable |

### 7.10 Receivables (AR)

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-AR-001 | Saldo piutang dihitung sebagai saldo awal ditambah tagihan penjualan kredit dikurangi alokasi pembayaran terverifikasi dikurangi kredit retur atau pembalik | Must | P0 | v1.1 §10 | **Diperketat oleh keputusan Owner** |
| FR-AR-002 | Saran alokasi pembayaran dimulai dari invoice dengan jatuh tempo paling lama, namun alokasi eksplisit wajib dilakukan | Must | P0 | v1.1 §10 | Approved-derivable |
| FR-AR-003 | Aging dihitung pada tanggal laporan berdasarkan tanggal jatuh tempo: belum jatuh tempo, 1–30 hari, 31–60, 61–90, dan lebih dari 90 hari | Must | P0 | v1.1 §10 | Approved-derivable |
| FR-AR-004 | Transaksi dan pembayaran setelah tanggal laporan tidak boleh mengubah saldo historis tanggal tersebut | Must | P0 | v1.1 §10 | Approved-derivable |
| FR-AR-005 | Penghapusan piutang memerlukan dokumen write off dengan alasan, approval, dan pencatatan beban | Must | P0 | v1.1 §10 | Approved-derivable |

### 7.11 Payables (AP)

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-AP-001 | Utang pemasok dan kewajiban barang diterima belum ditagih ditampilkan sebagai dua komponen terpisah pada dashboard dan laporan | Must | P0 | v1.1 §8.2 | Approved-derivable |
| FR-AP-002 | Pembayaran utang pemasok mengurangi utang dan akun kas atau bank secara atomik | Must | P0 | v1.1 §8.1 PB09 | Approved-derivable |
| FR-AP-003 | Pembayaran supplier yang belum diverifikasi tidak boleh mengurangi utang yang sah | Must | P0 | **Keputusan Owner** | Approved (Owner) |
| FR-AP-004 | Pembayaran utang tidak menambah stok dan tidak mengubah HPP penjualan | Must | P0 | v1.1 §8.1 | Approved-derivable |

### 7.12 Cash Management (CASH)

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-CASH-001 | Setiap pembayaran mencatat arah masuk atau keluar, tanggal, akun kas atau bank, metode, nominal, status verifikasi, referensi, lampiran, pembuat, dan alokasi dokumen | Must | P0 | v1.1 §14.1 | **Diperketat oleh keputusan Owner** |
| FR-CASH-002 | Transfer antar akun milik usaha mencatat dua sisi berpasangan dan tidak menjadi pendapatan atau beban | Must | P0 | v1.1 §14.1 | Approved-derivable |
| FR-CASH-003 | Transaksi bank manual dicatat hanya setelah verifikasi Finance sesuai kewenangan | Must | P0 | v1.1 §14.1 | Approved-derivable |
| FR-CASH-004 | Penerimaan kas atau bank yang sah hanya dihitung dari pembayaran yang telah diverifikasi | Must | P0 | **Keputusan Owner** | Approved (Owner) |

### 7.13 Shift (SHF)

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-SHF-001 | Satu terminal hanya memiliki satu shift terbuka dan satu pengguna aktif per terminal | Must | P0 | v1.1 §14.3 | Approved-derivable |
| FR-SHF-002 | Buka shift mencatat modal kas dan sumber pemindahannya; modal bukan omzet dan tidak dihitung dua kali sebagai penerimaan usaha | Must | P0 | v1.1 §14.3 | Approved-derivable |
| FR-SHF-003 | Semua penjualan dan pergerakan kas laci memiliki shift sumber | Must | P0 | v1.1 §14.3 | Approved-derivable |
| FR-SHF-004 | Kas masuk atau keluar nonpenjualan memerlukan jenis, alasan, serta akun lawan yang jelas | Must | P0 | v1.1 §14.3 | Approved-derivable |
| FR-SHF-005 | Kas seharusnya dihitung sebagai modal awal ditambah penerimaan tunai pelanggan ditambah kas masuk lain dikurangi kembalian, refund tunai, dan kas keluar lain; penerimaan tunai pada rumus adalah uang yang diserahkan pelanggan sehingga kembalian dikurangi satu kali | Must | P0 | v1.1 §14.3 | Approved-derivable |
| FR-SHF-006 | Pembayaran nontunai tidak menambah uang fisik laci | Must | P0 | v1.1 §14.3 | Approved-derivable |
| FR-SHF-007 | Kasir memasukkan kas aktual saat tutup; selisih wajib dijelaskan dan disetujui sesuai ambang | Must | P0 | v1.1 §14.3 | Open — OQ-05 |
| FR-SHF-008 | Penutupan merekonsiliasi dan mengunci shift; sistem tidak menghapus selisih atau otomatis mengubahnya menjadi biaya | Must | P0 | v1.1 §14.3 | Approved-derivable |
| FR-SHF-009 | Setoran laci ke kas utama dicatat sebagai transfer internal tersendiri | Must | P0 | v1.1 §14.3 | Approved-derivable |
| FR-SHF-010 | Shift tertinggal dapat ditutup oleh supervisor dengan alasan dan jejak audit | Must | P0 | v1.1 §14.3 | Approved-derivable |
| FR-SHF-011 | Shift memiliki status open, closing, dan closed | Must | P0 | v1.1 §17 | Approved-derivable |

### 7.14 Expense (EXP)

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-EXP-001 | Biaya operasional memiliki tanggal pengakuan, tanggal pembayaran, kategori, nominal, penerima, lampiran, status, dan akun pembayaran | Must | P0 | v1.1 §14.2 | Approved-derivable |
| FR-EXP-002 | Pengakuan biaya yang belum dibayar membentuk kewajiban biaya; pembayaran kemudian mengurangi kewajiban tanpa mengakui beban dua kali | Must | P0 | v1.1 §14.2 | Approved-derivable |
| FR-EXP-003 | Pembelian barang dagang menjadi persediaan, bukan biaya operasional | Must | P0 | v1.1 §14.2 | Approved-derivable |
| FR-EXP-004 | Modal pemilik, pengambilan pribadi, dan pokok pinjaman memiliki kategori kas tersendiri dan tidak masuk laba operasional | Must | P0 | v1.1 §14.2 | Approved-derivable |
| FR-EXP-005 | Penyusutan dapat dicatat sebagai penyesuaian beban manual berizin; manajemen aset lengkap berada di luar baseline | Could | P0 | v1.1 §14.2 | Approved-derivable |

### 7.15 Reporting (RPT)

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-RPT-001 | Dashboard menyediakan filter periode, lokasi, pelanggan, kategori, kasir, dan metode bila relevan | Must | P0 | v1.1 §15 | Approved-derivable |
| FR-RPT-002 | Label setiap kartu dashboard membedakan basis tanggal transaksi, tanggal pengakuan, dan tanggal kas | Must | P0 | v1.1 §15 | Approved-derivable |
| FR-RPT-003 | Penjualan memakai tanggal posting dan arus kas memakai tanggal pembayaran terkonfirmasi | Must | P0 | v1.1 §15 | Approved-derivable |
| FR-RPT-004 | Batas hari bisnis menggunakan zona waktu Asia/Jakarta dengan rentang awal inklusif dan akhir eksklusif | Must | P0 | v1.1 §15 | Approved-derivable |
| FR-RPT-005 | Dashboard tidak menggunakan label ambigu seperti "pemasukan bersih"; pertanyaan tersebut diwakili oleh kartu Penjualan Neto, Laba Operasional, dan Arus Kas Bersih | Must | P0 | v1.1 §15 | Approved-derivable |
| FR-RPT-006 | Setiap kartu dashboard dapat dibuka ke daftar pendukung dengan filter yang sama | Must | P0 | v1.1 §15.2 | Approved-derivable |
| FR-RPT-007 | Perbandingan periode memakai durasi setara, menampilkan rentang pembanding, dan tidak menghitung persentase perubahan bila pembanding nol | Should | P0 | v1.1 §15.2 | Approved-derivable |
| FR-RPT-008 | Ekspor XLSX, CSV, dan PDF membawa judul, periode, filter, basis tanggal, waktu pembuatan, dan identitas pengguna | Must | P0 | v1.1 §16 | Approved-derivable |
| FR-RPT-009 | Kolom HPP atau laba tidak boleh muncul pada ekspor bagi pengguna tanpa izin | Must | P0 | v1.1 §16 | Approved-derivable |
| FR-RPT-010 | Data teks yang diawali karakter formula diamankan pada ekspor spreadsheet | Must | P0 | v1.1 §16 | Approved-derivable |
| FR-RPT-011 | Ekspor besar dijalankan sebagai job dengan hasil terbatas ke pemohon dan waktu kedaluwarsa unduh | Must | P0 | v1.1 §16 | Approved-derivable |

### 7.16 Integrity (INT)

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-INT-001 | Posting transaksi bersifat atomic: seluruh efek database berhasil atau seluruhnya batal | Must | P0 | v1.1 §17 | Approved-derivable |
| FR-INT-002 | Idempotency diterapkan pada seluruh operasi posting yang relevan, dengan key dalam scope usaha, pengguna, dan operasi; key sama dengan body berbeda ditolak | Must | P0 | v1.1 §20.6 | Approved-derivable |
| FR-INT-003 | Kunci stok mengikuti SKU dan lokasi dengan urutan konsisten untuk mencegah deadlock | Must | P0 | v1.1 §17 | Approved-derivable |
| FR-INT-004 | Dua kasir yang menjual stok terakhir tidak boleh sama-sama berhasil | Must | P0 | v1.1 §17 | Approved-derivable |
| FR-INT-005 | Retry akibat deadlock terbatas jumlahnya dan memakai request ID yang sama | Must | P0 | v1.1 §17 | Approved-derivable |
| FR-INT-006 | Seluruh jenis mutasi memakai protokol lock yang kompatibel sehingga opname dan tutup periode tidak berpacu dengan checkout | Must | P0 | v1.1 §20.6 | Approved-derivable |
| FR-INT-007 | Kunci periode, shift, lokasi opname, pelanggan kredit, dan baris inventory terkait sesuai urutan lock terdokumentasi | Must | P0 | v1.1 §20.6 | Approved-derivable |
| FR-INT-008 | Validasi limit kredit serta alokasi pembayaran aman terhadap transaksi serentak | Must | P0 | v1.1 §17 | Approved-derivable |
| FR-INT-009 | Redis atau antrean tidak menjadi satu-satunya penjaga konsistensi uang dan stok | Must | P0 | v1.1 §20.6 | Approved-derivable |
| FR-INT-010 | Kejadian yang wajib diproses setelah commit memakai mekanisme transactional outbox agar pekerjaan tidak hilang saat proses berhenti | Should | P0 | v1.1 §20.6 | Approved-derivable |
| FR-INT-011 | Periode fiskal memiliki status open dan closed; posting ke periode closed ditolak | Must | P0 | v1.1 §17 | Approved-derivable |
| FR-INT-012 | Constraint unik mencakup nomor dokumen, idempotency key dalam lingkap operasi, dan referensi sumber mutasi untuk mencegah posting ganda | Must | P0 | v1.1 §18 | Approved-derivable |

### 7.17 Security dan Authorization (SEC)

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-SEC-001 | RBAC ditegakkan di backend pada setiap endpoint dan setiap objek, termasuk unduh lampiran dan ekspor | Must | P0 | v1.1 §20.3 | Approved-derivable |
| FR-SEC-002 | Pembatasan lokasi ditegakkan di backend pada setiap endpoint dan setiap objek | Must | P0 | v1.1 §4, §20.3 | Approved-derivable |
| FR-SEC-003 | Frontend tidak menjadi lapisan otorisasi final; menyembunyikan tombol bukan kontrol akses | Must | P0 | v1.1 §4 | Approved-derivable |
| FR-SEC-004 | Kasir tidak menerima nilai HPP melalui API, ekspor, maupun payload lain tanpa permission | Must | P0 | v1.1 §7.2, §16 | Approved-derivable |
| FR-SEC-005 | Akun pengguna tidak boleh digunakan bersama dan minimal satu Owner aktif harus selalu tersedia | Must | P0 | v1.1 §4 | Approved-derivable |
| FR-SEC-006 | Data otorisasi, saldo, HPP, dan laporan privat tidak boleh masuk cache publik atau static export | Must | P0 | v1.1 §20.2 | Approved-derivable |
| FR-SEC-007 | Lampiran hanya menerima tipe dan ukuran yang diizinkan, divalidasi isi serta ekstensi, memakai nama acak, dan disimpan di area yang tidak dapat mengeksekusi file | Must | P0 | v1.1 §19.2 | Approved-derivable |
| FR-SEC-008 | Unduh lampiran dilakukan melalui otorisasi atau URL yang dibatasi waktu | Must | P0 | v1.1 §19.2 | Approved-derivable |
| FR-SEC-009 | Sistem menggunakan HTTPS, password hash adaptif, rate limit login, sesi aman, pencabutan sesi pengguna nonaktif, validasi input server, perlindungan CSRF, dan query terparameterisasi | Must | P0 | v1.1 §19.2 | Approved-derivable |
| FR-SEC-010 | MFA diutamakan untuk Owner dan Finance bila layanan mendukung | Should | P0 | v1.1 §19.2 | Approved-derivable |

### 7.18 Audit (AUD)

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-AUD-001 | Seluruh aksi sensitif memiliki audit trail yang merekam pengguna, waktu, objek, aksi, perubahan, dan referensi approval | Must | P0 | v1.1 §16, §4 | Approved-derivable |
| FR-AUD-002 | Audit trail tidak dapat diedit oleh pengguna operasional | Must | P0 | v1.1 §19.2 | Approved-derivable |
| FR-AUD-003 | Audit tidak menyimpan password atau token | Must | P0 | v1.1 §19.2 | Approved-derivable |
| FR-AUD-004 | Approval merekam pembuat, penyetuju, alasan, dan isi dokumen yang disetujui; perubahan isi sesudah approval membatalkan approval sebelumnya | Must | P0 | v1.1 §4 | Approved-derivable |
| FR-AUD-005 | Sistem mencatat dan menampilkan kasus ketika pembuat dan penyetuju adalah orang yang sama, beserta alasannya | Must | P0 | v1.1 §4 | Approved-derivable |
| FR-AUD-006 | Audit mencatat verifikasi pembayaran: siapa, kapan, dari status apa ke status apa | Must | P0 | **Keputusan Owner + FR-PAY-004** | Approved (Owner) |

### 7.19 Import (IMP)

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-IMP-001 | Sistem menyediakan template CSV, preview, validasi, laporan per baris, dan deteksi duplikat | Must | P0 | v1.1 §6 MD09 | Approved-derivable |
| FR-IMP-002 | Batch impor yang valid diposting secara atomik; tidak ada batch parsial tanpa pemberitahuan | Must | P0 | v1.1 §6 MD09, U29 | Approved-derivable |
| FR-IMP-003 | Kesalahan per baris harus terlihat oleh pengguna sebelum posting | Must | P0 | v1.1 §6 MD09 | Approved-derivable |

### 7.20 Operations (OPS)

| ID | Requirement | Priority | Release | Source | Status |
|---|---|---|---|---|---|
| FR-OPS-001 | Backup database harus konsisten, mendukung RPO yang disepakati, disimpan terpisah dari server utama, dienkripsi, dan mencakup lampiran | Must | P0 | v1.1 §19.3 | Approved-derivable |
| FR-OPS-002 | Uji restore dilakukan sebelum go live dan berkala, dengan hasil yang menunjukkan durasi pemulihan dan data yang dapat dipulihkan | Must | P0 | v1.1 §19.3 | Approved-derivable |
| FR-OPS-003 | Alert minimum mencakup kegagalan backup, error posting berulang, selisih saldo ledger, dan kegagalan job kritis | Must | P0 | v1.1 §19.2 | Approved-derivable |
| FR-OPS-004 | Log memuat request ID, durasi, error, dan sumber dokumen tanpa membocorkan data sensitif | Must | P0 | v1.1 §19.2 | Approved-derivable |
| FR-OPS-005 | Aplikasi web desktop-first dengan tampilan responsif tablet, mendukung scanner USB yang bertindak sebagai keyboard, shortcut POS, dan printer termal yang diuji fisik | Must | P0 | v1.1 §19.4 | Approved-derivable |
| FR-OPS-006 | Cetak browser menjadi baseline; cetak langsung tanpa dialog memerlukan komponen lokal tersendiri bila dibutuhkan | Must | P0 | v1.1 §19.4 | Approved-derivable |

---

## 8. Acceptance Criteria

Format Given / When / Then. Kategori yang dipakai: happy path, validation failure, permission failure, boundary, concurrency, idempotency, rollback. Tidak semua kategori dipaksakan pada requirement yang tidak relevan.

### 8.1 Master Data

**FR-MD-003 — Barcode unik sebagai teks**

- **Given** produk A memiliki barcode `0001234` dan produk B belum memiliki barcode
- **When** pengguna menyimpan produk B dengan barcode `0001234`
- **Then** sistem menolak dengan pesan duplikat yang menyebut produk A, dan data produk B tidak tersimpan
- **And Given** barcode tersimpan `0001234`
- **When** pengguna mengambil data produk
- **Then** nilai yang dikembalikan adalah string `"0001234"` dengan nol di depan utuh

**FR-MD-002 — Satuan dasar dan faktor**

- **Given** SKU baru dibuat
- **When** sistem menyimpan SKU tersebut
- **Then** tepat satu satuan berfaktor 1 berstatus satuan dasar, dan satuan tambahan dengan faktor ≤ 1 ditolak
- **And Given** satuan `DUS` berfaktor 12 telah dipakai transaksi
- **When** pengguna mencoba mengubah faktor `DUS` menjadi 24
- **Then** sistem menolak perubahan dan menyarankan pembuatan versi satuan baru

**FR-MD-009 / FR-MD-010 — Arsip produk berhistori**

- **Given** produk P memiliki penjualan posted
- **When** pengguna memilih hapus produk P
- **Then** sistem menolak hapus dan hanya menawarkan arsip
- **And Given** produk P telah diarsipkan
- **When** kasir mencari P di POS
- **Then** P tidak muncul sebagai pilihan penjualan baru
- **And Given** pelanggan meretur penjualan lama atas P
- **When** retur diposting
- **Then** retur diterima dan barang masuk karantina

### 8.2 Pricing

**FR-PRC-002 / FR-PRC-003 — Tier**

- **Given** tier aktif 1–11 = Rp10.000, 12–59 = Rp9.500, 60+ = Rp9.000 per PCS
- **When** keranjang berisi 11 PCS
- **Then** harga efektif Rp10.000 per PCS
- **When** keranjang berisi 12 PCS
- **Then** harga efektif Rp9.500 per PCS
- **When** keranjang berisi 59 PCS
- **Then** harga efektif Rp9.500 per PCS
- **When** keranjang berisi 60 PCS
- **Then** harga efektif Rp9.000 per PCS
- **And When** keranjang berisi 1 DUS (12 PCS) dan 5 PCS
- **Then** kedua baris harga memakai daftar harga satuannya masing-masing dan tidak digabung untuk mencapai tier 60

**FR-PRC-004 — Ambang duplikat**

- **Given** daftar harga H memiliki tier 12–59
- **When** pengguna menambah tier 20–29 pada daftar dan periode yang sama
- **Then** sistem menolak dengan alasan ambang bertabrakan

**FR-PRC-009 — Harga berubah saat posting**

- **Given** kasir sudah menyiapkan keranjang dengan harga efektif Rp9.500
- **When** admin mengubah daftar harga sehingga harga efektif menjadi Rp10.000 sebelum checkout diposting
- **Then** sistem menolak posting dengan kode `PRICE_CHANGED`, meminta review, dan tidak memposting transaksi

**FR-PRC-006 — Permission failure**

- **Given** pengguna berperan Kasir dengan batas diskon 5%
- **When** Kasir menerapkan diskon 10% pada baris
- **Then** sistem menolak dan tidak memposting transaksi
- **And Given** pengguna tidak berizin membuat harga nol
- **When** harga baris diisi nol
- **Then** sistem menolak dengan pesan izin khusus diperlukan

### 8.3 Purchasing

**FR-PUR-001 / FR-COST-003 — Multi-unit receipt**

- **Given** pembelian 10 DUS dengan isi 120 PCS per DUS
- **When** penerimaan diposting
- **Then** stok dasar bertambah 1.200 PCS dan nilai persediaan bertambah sesuai nilai dokumen

**FR-PUR-010 — Reklasifikasi kewajiban**

- **Given** penerimaan diposting senilai Rp1.000.000 sebelum invoice diterima
- **When** kondisi tersebut disimpan
- **Then** kewajiban barang diterima belum ditagih bertambah Rp1.000.000 dan utang pemasok belum bertambah
- **When** invoice pemasok Rp1.000.000 diposting dengan referensi penerimaan tersebut
- **Then** kewajiban barang diterima belum ditagih berkurang Rp1.000.000, utang pemasok bertambah Rp1.000.000, dan total persediaan tidak berubah

**FR-PUR-006 — Invoice tidak menambah stok**

- **Given** penerimaan sudah posted dan menambah stok
- **When** invoice pemasok untuk penerimaan tersebut diposting
- **Then** qty stok tidak berubah sama sekali

**FR-PUR-011 — Blocker koreksi valuasi**

- **Given** barang dari penerimaan sudah terjual seluruhnya
- **When** invoice pemasok datang dengan biaya lebih tinggi
- **Then** sistem menolak edit biasa dan mewajibkan dokumen koreksi valuasi melalui Finance dengan approval Owner
- **Status:** rincian pembagian dampak persediaan vs HPP **belum dapat diuji** sampai OQ-02 diputuskan

### 8.4 Inventory

**FR-INV-003 — Rekonsiliasi ledger dan balance**

- **Given** sekumpulan mutasi stok telah diposting pada satu SKU dan lokasi
- **When** sistem menjalankan pemeriksaan rekonsiliasi
- **Then** saldo pada tabel balance sama dengan hasil agregasi ledger, dan selisih apa pun dilaporkan sebagai alert

**FR-INV-006 — Stok negatif**

- **Given** stok tersedia 1 PCS
- **When** checkout mencoba menjual 2 PCS
- **Then** sistem menolak dengan kode `INSUFFICIENT_STOCK` dan tidak ada mutasi stok terbentuk

**FR-INV-008 / FR-INV-010 — Opname lock**

- **Given** sesi opname pada lokasi L sedang berjalan
- **When** kasir mencoba checkout atas SKU di lokasi L
- **Then** sistem menolak dengan kode `LOCATION_LOCKED`
- **And Given** pengguna membuka POS
- **When** lokasi L terkunci
- **Then** status terkunci terlihat pada POS sebelum kasir memulai transaksi

**FR-INV-011 — Batalkan opname**

- **Given** sesi opname berjalan tanpa posting
- **When** pengguna membatalkan sesi
- **Then** lock lokasi dilepas dan tidak ada mutasi stok terbentuk

**FR-INV-012 — Adjustment**

- **Given** pengguna mengajukan adjustment minus 5 PCS
- **When** pengajuan disimpan tanpa alasan
- **Then** sistem menolak
- **When** alasan diisi dan approval Owner diberikan
- **Then** adjustment minus diposting memakai HPP berjalan dan tercatat pada laporan penyesuaian

### 8.5 Costing

**FR-COST-003 / FR-COST-004 — Contoh wajib reproduksi**

- **Given** stok awal 100 PCS senilai Rp1.000.000
- **When** penerimaan 50 PCS senilai Rp600.000 diposting
- **Then** saldo 150 PCS dan nilai persediaan Rp1.600.000, dengan HPP rata-rata Rp10.666,666667 per PCS
- **When** penjualan 30 PCS dengan harga jual Rp15.000 diposting
- **Then** HPP penjualan Rp320.000, saldo 120 PCS, nilai persediaan Rp1.280.000, penjualan Rp450.000, dan laba kotor Rp130.000

**FR-COST-005 — Snapshot tidak berubah**

- **Given** penjualan S telah posted dengan HPP snapshot Rp320.000
- **When** pembelian berikutnya mengubah HPP rata-rata berjalan
- **Then** nilai HPP pada S tetap Rp320.000 dan tidak berubah

**FR-COST-006 — Residu pembulatan**

- **Given** saldo stok mencapai 0 PCS namun nilai persediaan tersisa akibat pembulatan
- **When** mutasi terakhir diposting
- **Then** residu ditutup sesuai aturan pembulatan terdokumentasi dan tidak tersisa nilai persediaan tanpa kuantitas

**FR-COST-011 — Decimal arithmetic**

- **Given** nilai uang dikirim dan disimpan
- **When** dilakukan perhitungan HPP dan pembulatan
- **Then** tidak ada operasi floating point yang memengaruhi nilai resmi, dan nilai tersimpan dalam tipe NUMERIC dengan presisi yang ditetapkan

### 8.6 POS

**FR-POS-009 — Klik ganda**

- **Given** kasir menekan tombol checkout dua kali dengan Idempotency-Key yang sama dan body yang sama
- **When** kedua request diterima
- **Then** hanya satu penjualan, satu rangkaian mutasi stok, dan satu rangkaian pembayaran terbentuk

**FR-INT-002 — Idempotency conflict**

- **Given** Idempotency-Key K sudah dipakai untuk body A
- **When** request baru memakai key K dengan body B
- **Then** sistem menolak dengan kode `IDEMPOTENCY_CONFLICT`

**FR-POS-010 — Hasil tidak diketahui**

- **Given** checkout mengalami timeout setelah commit
- **When** kasir mencari berdasarkan request ID
- **Then** sistem menemukan transaksi yang sudah posted, dan retry dengan request ID yang sama tidak menambah mutasi baru

**FR-POS-007 / FR-PAY-002 — Pembayaran belum terverifikasi**

- **Given** kasir mencatat pembayaran transfer manual Rp400.000 dengan referensi `TRF-001`
- **When** transaksi disimpan sebelum verifikasi Finance
- **Then** pembayaran berstatus `pending_verification` dan piutang pelanggan **tidak** berkurang
- **When** Finance memverifikasi pembayaran tersebut
- **Then** pembayaran berstatus `verified` beserta petugas dan waktu verifikasi, dan piutang berkurang Rp400.000

**FR-POS-005 — Permission failure**

- **Given** pengguna berperan Kasir
- **When** pengguna mengakses endpoint yang mengembalikan HPP atau mengekspor laporan laba
- **Then** sistem menolak dengan HTTP 403 dan payload tidak memuat nilai HPP

**FR-POS-011 — Gagal printer**

- **Given** penjualan telah posted
- **When** pencetakan struk gagal
- **Then** penjualan tetap sah, dan reprint dapat dilakukan tanpa memposting penjualan baru

### 8.7 Returns

**FR-RET-003 — Retur melebihi sisa**

- **Given** penjualan 10 PCS dan retur 3 PCS telah posted
- **When** pengguna mencoba meretur 8 PCS
- **Then** sistem menolak dan sisa maksimum retur adalah 7 PCS

**FR-RET-004 / FR-COST-008 — Retur memakai HPP asal**

- **Given** penjualan posted dengan HPP snapshot Rp10.666,666667 per PCS
- **When** harga beli berubah menjadi Rp12.000 per PCS
- **And** pelanggan meretur 1 PCS layak jual
- **Then** stok bertambah 1 PCS dinilai Rp10.666,666667, bukan Rp12.000

**FR-RET-005 — Retur rusak**

- **Given** pelanggan meretur 1 PCS dengan kondisi rusak
- **When** retur diposting
- **Then** barang masuk karantina, tidak dapat dijual, dan nilai tercatat pada persediaan karantina
- **When** barang dimusnahkan dengan write off
- **Then** beban kerusakan tercatat tepat satu kali

**FR-RET-010 — Retur penuh dengan diskon invoice**

- **Given** transaksi posted dengan diskon invoice
- **When** seluruh transaksi diretur
- **Then** akumulasi nilai retur sama dengan nilai asal transaksi tanpa sisa pembulatan

**FR-RET-013 — Periode tertutup**

- **Given** periode fiskal P telah closed
- **When** pengguna mencoba memposting dokumen tertanggal P
- **Then** sistem menolak dengan kode `PERIOD_CLOSED` dan menyarankan pembalik pada periode berjalan

### 8.8 Fund Flow

**FR-AR-001 — Saldo piutang**

- **Given** pelanggan memiliki saldo awal 0
- **When** penjualan tempo Rp1.000.000 diposting
- **Then** piutang bertambah Rp1.000.000
- **When** pembayaran Rp400.000 diverifikasi
- **Then** piutang menjadi Rp600.000 dan penerimaan pelanggan Rp400.000 tercatat terpisah dari penjualan

**FR-AR-004 — Saldo historis**

- **Given** laporan dijalankan untuk tanggal D
- **When** pelunasan dilakukan pada tanggal D+5
- **Then** laporan tanggal D tetap menampilkan piutang sebelum pelunasan

**FR-AP-003 — Pembayaran supplier belum diverifikasi**

- **Given** pembayaran supplier Rp2.000.000 dicatat dengan status `pending_verification`
- **When** status belum diverifikasi
- **Then** utang pemasok tidak berkurang dan kas bank tidak bertambah

**FR-CASH-002 — Transfer internal**

- **Given** akun kas A dan akun bank B
- **When** transfer internal Rp1.000.000 dari A ke B diposting
- **Then** saldo A berkurang dan saldo B bertambah, sedangkan total kas masuk dan kas keluar usaha tidak berubah

**FR-SHF-005 — Rekonsiliasi shift**

- **Given** modal awal Rp500.000, penerimaan tunai pelanggan Rp1.000.000, kembalian Rp50.000, refund tunai Rp100.000, kas keluar lain Rp50.000
- **When** kasir menutup shift dengan kas aktual Rp1.300.000
- **Then** kas seharusnya Rp1.300.000 dan selisih Rp0
- **And** pembayaran nontunai sebesar Rp700.000 tidak menambah kas fisik laci

**FR-EXP-002 — Biaya diakui bulan ini, dibayar bulan depan**

- **Given** biaya Rp100.000 diakui pada bulan M dengan status belum dibayar
- **When** laporan bulan M dijalankan
- **Then** laba operasional bulan M terpengaruh Rp100.000 dan kas bulan M tidak berubah
- **When** pembayaran dilakukan bulan M+1
- **Then** kas bulan M+1 berkurang Rp100.000 dan tidak ada beban kedua kali

### 8.9 Integrity dan Concurrency

**FR-INT-004 — Dua kasir menjual stok terakhir**

- **Given** stok tersedia 1 PCS pada satu SKU dan lokasi
- **When** dua kasir melakukan checkout secara bersamaan
- **Then** tepat satu checkout berhasil; checkout lainnya gagal tanpa menghasilkan pembayaran atau mutasi parsial

**FR-SAL-007 — Concurrency limit kredit**

- **Given** pelanggan memiliki limit Rp1.000.000 dan exposure berjalan Rp900.000
- **When** dua transaksi kredit masing-masing Rp200.000 diposting bersamaan
- **Then** total exposure tidak melebihi Rp1.000.000 tanpa approval

**FR-SAL-001 — Rollback penuh**

- **Given** posting penjualan gagal pada penulisan stock movement
- **When** transaksi database di-rollback
- **Then** header, item, ledger, balance, pembayaran, dan audit tidak menghasilkan sisa data apa pun

### 8.10 Security dan Audit

**FR-SEC-001 — Permission failure pada objek**

- **Given** pengguna dengan akses lokasi hanya L1
- **When** pengguna mengakses dokumen penjualan pada lokasi L2 dengan ID langsung
- **Then** sistem menolak dengan HTTP 403 dan tidak mengembalikan isi dokumen

**FR-AUD-004 — Approval batal akibat perubahan**

- **Given** dokumen adjustment disetujui
- **When** nilai dokumen diubah setelah approval
- **Then** status approval kembali ke tidak disetujui dan perubahan baru wajib disetujui ulang

**FR-AUD-005 — Self approval tercatat**

- **Given** Owner menyetujui dokumen yang ia buat sendiri
- **When** approval disimpan dengan alasan
- **Then** audit memuat penanda bahwa pembuat dan penyetuju adalah orang yang sama, beserta alasannya

### 8.11 Import

**FR-IMP-002 — Tidak ada batch parsial**

- **Given** file impor 100 baris dengan 1 baris tidak valid
- **When** pengguna menjalankan impor
- **Then** tidak ada baris yang diposting, dan laporan baris menyebut nomor baris yang gagal beserta alasannya

### 8.12 Reporting

**FR-RPT-004 — Batas hari WIB**

- **Given** transaksi diposting pada 00:00 WIB dan transaksi lain pada 23:59:59 WIB pada tanggal yang sama
- **When** laporan harian dijalankan untuk tanggal tersebut
- **Then** kedua transaksi muncul dalam satu periode yang sama, dan transaksi 00:00 WIB pada hari berikutnya tidak masuk

**FR-RPT-009 — Ekspor tanpa izin**

- **Given** pengguna tanpa permission laba
- **When** pengguna meminta ekspor laporan penjualan
- **Then** kolom HPP dan laba tidak muncul pada file hasil ekspor

**FR-RPT-005 / MO-04 — Konsistensi dashboard**

- **Given** filter periode, lokasi, dan pelanggan yang sama
- **When** total dashboard, total detail, dan total ekspor dibandingkan
- **Then** ketiganya cocok sampai aturan pembulatan terdokumentasi

---

### 8.13 Acceptance Criteria Lengkap — Master Data

**FR-MD-001 — Identitas produk**

- **Given** pengguna membuat SKU `SKU-001`
- **When** SKU `SKU-001` sudah ada pada database
- **Then** sistem menolak penyimpanan dengan pesan duplikat dan data lama tidak berubah
- **Given** SKU belum ada, nama diisi, kategori diisi, satuan dasar dipilih, status dipilih
- **Then** SKU tersimpan dan muncul pada pencarian

**FR-MD-004 — Histori harga jual**

- **Given** harga jual per PCS Rp10.000 berlaku sejak 1 Des 2026
- **When** pengguna mengubah harga menjadi Rp11.000 efektif 5 Des 2026
- **Then** dua baris histori tersimpan dengan waktu efektif dan pembuat masing-masing
- **And Given** laporan transaksi tanggal 3 Des 2026
- **When** laporan dijalankan
- **Then** harga yang tampil adalah snapshot transaksi, bukan Rp11.000

**FR-MD-005 — Saldo tidak dapat diedit melalui master**

- **Given** pengguna membuka form produk
- **When** pengguna mencari field saldo yang dapat disunting
- **Then** tidak ada field saldo yang dapat disimpan; saldo hanya berubah melalui mutasi

**FR-MD-006 — Duplikat invoice pemasok**

- **Given** pemasok S memiliki invoice `INV-001`
- **When** pengguna menyimpan invoice `INV-001` untuk pemasok S yang sama
- **Then** sistem menolak dengan pesan duplikat
- **And When** pengguna menyimpan invoice `INV-001` untuk pemasok lain
- **Then** sistem menerima karena lingkup duplikasi adalah per pemasok

**FR-MD-007 — Pelanggan umum**

- **Given** sistem baru diinisialisasi
- **When** kasir membuka POS
- **Then** pelanggan umum tersedia sebagai pilihan bawaan tanpa perlu dibuat manual

**FR-MD-008 — Referensi**

- **Given** pengguna membuat dokumen retur
- **When** pengguna memilih alasan retur
- **Then** pilihan berasal dari daftar referensi alasan retur, bukan input bebas
- **And When** daftar referensi kosong
- **Then** sistem menolak pembuatan dokumen dengan pesan konfigurasi belum lengkap

### 8.14 Acceptance Criteria Lengkap — Pricing

**FR-PRC-001 — Urutan penentuan harga**

- **Given** golongan pelanggan G memiliki harga aktif Rp9.000 dan harga umum satuan sama adalah Rp10.000
- **When** keranjang memakai pelanggan golongan G
- **Then** harga efektif Rp9.000
- **And Given** golongan G tidak memiliki harga aktif
- **When** keranjang memakai pelanggan golongan G
- **Then** harga efektif memakai harga umum Rp10.000

**FR-PRC-005 — Diskon baris dan invoice**

- **Given** baris bernilai Rp100.000 dan diskon baris 5%
- **When** diskon invoice 10% diterapkan
- **Then** nilai akhir adalah Rp85.500, dihitung dari nilai setelah diskon baris
- **And When** pengguna mengisi diskon baris dalam persen dan nominal sekaligus
- **Then** sistem menolak dengan pesan hanya satu jenis diskon diperbolehkan

**FR-PRC-007 — Harga di bawah HPP**

- **Given** HPP berjalan per PCS Rp10.000 dan harga jual diisi Rp9.000
- **When** pengguna menyimpan harga
- **Then** sistem menampilkan peringatan dan mewajibkan approval sesuai konfigurasi
- **And Given** pengguna berperan Kasir
- **When** Kasir membuka halaman produk
- **Then** nilai HPP tidak ditampilkan pada payload halaman

**FR-PRC-008 — Ganti pelanggan**

- **Given** keranjang memiliki override harga yang sudah disetujui untuk pelanggan A
- **When** kasir mengganti pelanggan menjadi B
- **Then** harga dihitung ulang dan sistem meminta konfirmasi sebelum menimpa override
- **And When** kasir membatalkan konfirmasi
- **Then** pelanggan tetap A dan override tetap berlaku

**FR-PRC-010 — Harga tetap setelah posting**

- **Given** penjualan posted dengan harga Rp9.500
- **When** master harga diubah menjadi Rp10.000
- **Then** data penjualan dan struk tetap menampilkan Rp9.500
- **And When** pengguna mencoba mengedit baris penjualan posted
- **Then** sistem menolak dan menawarkan retur atau pembalik

**FR-PRC-011 — Harga kontrak P1**

- **Given** pelanggan C memiliki harga kontrak aktif untuk SKU X sebesar Rp8.000
- **When** keranjang memakai pelanggan C dengan SKU X pada tier 60+
- **Then** harga efektif Rp8.000 karena harga kontrak lebih tinggi prioritasnya
- **Status:** P1, tidak diuji pada UAT P0

### 8.15 Acceptance Criteria Lengkap — Purchasing

**FR-PUR-002 — Penerimaan kumulatif**

- **Given** order 10 DUS dengan 4 DUS sudah diterima
- **When** gudang menerima 7 DUS
- **Then** sistem menolak karena total 11 DUS melebihi order
- **And When** gudang menerima 6 DUS
- **Then** penerimaan diterima dan total menjadi 10 DUS
- **And When** gudang menerima 7 DUS dengan approval toleransi
- **Then** penerimaan diterima dan tercatat sebagai penerimaan di atas order

**FR-PUR-003 — Barang rusak**

- **Given** gudang menerima 10 PCS dengan 2 PCS rusak
- **When** penerimaan diposting
- **Then** stok layak jual bertambah 8 PCS dan 2 PCS masuk status tidak layak jual
- **And When** kasir mencari produk tersebut di POS
- **Then** hanya 8 PCS yang tersedia untuk dijual

**FR-PUR-004 — Biaya nol**

- **Given** penerimaan tanpa nilai biaya perolehan
- **When** pengguna menyimpan tanpa menandai barang gratis
- **Then** sistem menolak
- **And When** pengguna menandai barang gratis dan mengisi alasan
- **Then** penerimaan diterima dengan nilai perolehan nol

**FR-PUR-005 — Satu invoice untuk beberapa penerimaan**

- **Given** penerimaan R1 dan R2 untuk pemasok yang sama
- **When** pengguna membuat invoice yang mencakup R1 dan R2
- **Then** invoice menyimpan referensi ke kedua penerimaan
- **And When** pengguna menambahkan R1 dan R2 pada invoice yang sama dua kali
- **Then** sistem menolak penambahan referensi penerimaan ganda

**FR-PUR-007 — Qty dipesan, diterima, ditagih, diretur**

- **Given** order 100 PCS, diterima 80 PCS, ditagih 60 PCS, diretur 5 PCS
- **When** pengguna membuka detail dokumen
- **Then** tampil qty dipesan 100, diterima 80, ditagih 60, diretur 5, dan saldo belum selesai 20

**FR-PUR-008 — Alokasi ongkir**

- **Given** ongkir Rp100.000 dan dua baris bernilai bersih Rp600.000 dan Rp400.000
- **When** penerimaan diposting
- **Then** ongkir teralokasi Rp60.000 dan Rp40.000, dan jumlah alokasi sama dengan total ongkir
- **And Given** biaya penjualan dicatat
- **When** valuasi persediaan dihitung
- **Then** biaya penjualan tidak termasuk biaya perolehan

**FR-PUR-009 — Pembayaran parsial**

- **Given** utang pemasok Rp1.000.000
- **When** dibayar Rp400.000 dengan referensi transfer
- **Then** utang menjadi Rp600.000, kas berkurang Rp400.000, dan referensi serta alokasi tercatat
- **And When** pengguna menyimpan pembayaran dengan referensi yang sudah pernah dipakai pada akun dan metode sama
- **Then** sistem menolak sebagai duplikat

**FR-PUR-012 — PO P1**

- **Given** alur PO P1 aktif
- **When** request pembelian diajukan
- **Then** dokumen menunggu approval berjenjang sebelum menjadi order
- **Status:** P1, tidak diuji pada UAT P0

### 8.16 Acceptance Criteria Lengkap — Inventory

**FR-INV-001 — Atribut mutasi**

- **Given** sebuah mutasi stok terbentuk
- **When** pengguna membuka detail mutasi
- **Then** tampil ID, SKU, lokasi, qty bertanda, nilai bertanda, jenis mutasi, referensi sumber, waktu posting, tanggal fisik, pelaku, dan saldo setelah mutasi

**FR-INV-002 — Ledger sebagai sumber histori**

- **Given** mutasi stok awal, penerimaan, penjualan, retur, opname, dan adjustment pernah terjadi
- **When** pengguna membuka kartu stok
- **Then** seluruh jenis sumber mutasi tampil berurutan dengan tautan ke dokumen sumber

**FR-INV-004 — Karantina dan stok tersedia**

- **Given** stok layak jual 50 PCS dan stok karantina 10 PCS
- **When** dashboard persediaan dibuka
- **Then** stok tersedia 50 PCS dan karantina 10 PCS ditampilkan terpisah
- **And Given** POS P0 aktif
- **When** stok tersedia dihitung
- **Then** reservasi bernilai nol sehingga stok tersedia sama dengan stok layak jual

**FR-INV-005 — Barang karantina tidak dapat dijual**

- **Given** stok karantina 10 PCS dan stok layak jual 0 PCS
- **When** kasir mencoba menjual 1 PCS
- **Then** sistem menolak dengan kode `INSUFFICIENT_STOCK`

**FR-INV-007 — Kartu stok**

- **Given** periode 1–31 Des 2026
- **When** pengguna membuka kartu stok untuk SKU X dan lokasi L
- **Then** tampil saldo awal periode, seluruh mutasi masuk dan keluar, dan saldo akhir
- **And When** pengguna mengeklik satu mutasi
- **Then** dokumen sumber terbuka

**FR-INV-009 — Blind count**

- **Given** mode blind count aktif pada sesi opname
- **When** gudang membuka form hitung
- **Then** saldo sistem tidak ditampilkan
- **And Given** hasil hitung berbeda dari saldo sistem
- **When** pengguna menyimpan tanpa penjelasan selisih
- **Then** sistem menolak

**FR-INV-013 — Dampak selisih ke laba operasional**

- **Given** selisih opname bernilai Rp250.000 dengan kategori penyesuaian persediaan
- **When** laba operasional periode dihitung
- **Then** nilai penyesuaian masuk sebagai komponen penyesuaian operasional dan tampil pada laporan penyesuaian

**FR-INV-014 — Transfer P1**

- **Given** transfer 10 PCS dari lokasi A ke lokasi B
- **When** pengiriman diposting
- **Then** stok A berkurang 10 PCS, nilai berpindah ke transit, dan stok B belum berubah
- **When** penerimaan diposting
- **Then** transit berkurang dan stok B bertambah 10 PCS dengan nilai terbawa
- **Status:** P1

**FR-INV-015 — Selisih transfer**

- **Given** transfer mengirim 10 PCS dan penerima hanya menerima 8 PCS
- **When** pengguna menyelesaikan penerimaan
- **Then** sistem mewajibkan dokumen selisih dan stok tujuan bertambah tepat 8 PCS, bukan 10 PCS
- **Status:** P1

**FR-INV-016 — Cycle count**

- **Given** bisnis tidak dapat menghentikan lokasi
- **When** sesi cycle count dijalankan
- **Then** sistem memakai snapshot saldo dan merekonsiliasi mutasi sesudah snapshot tanpa mengunci lokasi
- **Status:** P1

### 8.17 Acceptance Criteria Lengkap — Costing

**FR-COST-001 — MWA per SKU per lokasi**

- **Given** SKU X memiliki HPP Rp10.000 di lokasi A dan Rp12.000 di lokasi B
- **When** penjualan terjadi di lokasi B
- **Then** HPP yang dipakai adalah Rp12.000, bukan gabungan kedua lokasi

**FR-COST-002 — Nilai penerimaan**

- **Given** nilai barang setelah diskon Rp900.000, biaya perolehan alokasi Rp50.000, dan komponen pajak yang ditetapkan sebagai biaya perolehan Rp30.000
- **When** penerimaan diposting
- **Then** nilai penerimaan Rp980.000
- **Status:** komponen pajak bergantung pada OQ-06. Tanpa keputusan tarif, pengujian komponen pajak ditandai **NOT VERIFIED**

**FR-COST-007 — Stok awal tanpa biaya**

- **Given** pengguna memasukkan stok awal 100 PCS tanpa nilai
- **When** pengguna menyimpan tanpa menandai barang gratis
- **Then** sistem menolak
- **And When** pengguna menandai barang gratis dengan alasan sah
- **Then** stok awal diterima dengan nilai nol

**FR-COST-009 — Retur rusak ke karantina**

- **Given** retur rusak 1 PCS dengan nilai asal Rp10.666,666667
- **When** retur diposting
- **Then** stok tersedia tidak bertambah, karantina bertambah 1 PCS senilai Rp10.666,666667
- **And When** write off dilakukan
- **Then** nilai karantina keluar sebagai beban dan tidak ada pencatatan beban kedua

**FR-COST-010 — Retur pemasok**

- **Given** retur pemasok 5 PCS dengan HPP berjalan Rp10.000
- **When** retur diposting
- **Then** persediaan berkurang 5 PCS pada Rp10.000 dan kredit pemasok memakai nilai dokumen disetujui
- **And When** nilai dokumen berbeda dari HPP berjalan
- **Then** selisih dicatat sebagai selisih retur pembelian dan HPP transaksi lama tidak berubah

**FR-COST-012 — Pembagian proporsional dan sisa pembulatan**

- **Given** diskon invoice Rp100.000 untuk tiga baris bernilai Rp333.333, Rp333.333, dan Rp333.334
- **When** alokasi dihitung
- **Then** jumlah seluruh alokasi baris sama persis dengan Rp100.000, dengan sisa pembulatan ditempatkan deterministik pada satu baris

**FR-COST-013 — Tanggal fisik mundur**

- **Given** pengguna membuat penerimaan dengan tanggal fisik 1 Nov 2026 dan melakukan posting hari ini
- **When** dokumen diposting
- **Then** tanggal fisik tersimpan sebagai informasi, tanggal posting adalah hari ini, dan urutan valuasi tidak berubah
- **And When** pengguna membuka UI
- **Then** sistem menjelaskan dampak perbedaan tanggal tersebut

**FR-COST-014 — Perubahan metode HPP**

- **Given** metode HPP aktif adalah moving weighted average
- **When** admin biasa mencoba mengubah metode menjadi FIFO
- **Then** sistem menolak dan menyebutkan bahwa perubahan memerlukan migrasi tervalidasi

### 8.18 Acceptance Criteria Lengkap — POS

**FR-POS-001 — Pencarian dan scan berulang**

- **Given** keranjang berisi 1 PCS SKU X
- **When** kasir memindai barcode SKU X lagi
- **Then** qty menjadi 2 PCS, bukan baris baru
- **And When** kasir mencari berdasarkan nama sebagian
- **Then** daftar hasil menampilkan SKU yang cocok

**FR-POS-002 — Peringatan kekurangan**

- **Given** stok tersedia 5 PCS
- **When** kasir memasukkan qty 8 PCS
- **Then** sistem menampilkan peringatan kekurangan sebelum checkout
- **And When** kasir tetap melakukan checkout
- **Then** posting ditolak dengan kode `INSUFFICIENT_STOCK`

**FR-POS-003 — Hold**

- **Given** keranjang berisi 3 item
- **When** kasir menekan hold
- **Then** keranjang tersimpan sebagai draft yang dapat dibuka pengguna berizin
- **And When** keranjang di-hold
- **Then** stok tidak berkurang dan tidak terjadi reservasi

**FR-POS-004 — Pelanggan**

- **Given** kasir memilih pelanggan umum
- **When** transaksi diposting
- **Then** transaksi tersimpan dengan pelanggan umum dan tidak membuat piutang

**FR-POS-006 — Kembalian**

- **Given** alokasi tunai Rp50.000
- **When** kasir mengisi uang diterima Rp30.000
- **Then** sistem menolak karena uang diterima kurang dari alokasi tunai
- **And When** kasir mengisi Rp60.000
- **Then** kembalian Rp10.000 tercatat terpisah dan kas laci bertambah bersih Rp50.000

**FR-POS-008 — Cetak struk**

- **Given** perangkat pilot memakai printer termal 58 mm
- **When** transaksi posted
- **Then** struk tercetak dan memuat satuan yang dipilih pengguna
- **And When** kasir melakukan reprint
- **Then** hasil cetak diberi tanda salinan

**FR-POS-012 — Histori penjualan**

- **Given** sekumpulan transaksi pada beberapa tanggal
- **When** pengguna memfilter berdasarkan kasir dan status
- **Then** hasil hanya memuat transaksi yang cocok dengan kedua filter

**FR-POS-013 — Draft tanpa efek keuangan**

- **Given** transaksi masih berstatus draft atau held
- **When** laporan keuangan periode dijalankan
- **Then** draft tidak memengaruhi total apa pun
- **And When** transaksi diposting
- **Then** sistem menampilkan siapa yang memverifikasi pembayaran manual dan kapan

**FR-POS-014 — Split payment**

- **Given** total tagihan Rp500.000
- **When** kasir memilih alokasi tunai Rp300.000 dan transfer manual Rp200.000
- **Then** satu transaksi terbentuk dengan dua baris pembayaran
- **And When** total alokasi tidak sama dengan Rp500.000
- **Then** sistem menolak posting

**FR-POS-015 — Offline**

- **Given** perangkat kasir kehilangan koneksi
- **When** kasir menekan checkout
- **Then** sistem menahan checkout, menjelaskan transaksi belum diposting, dan tidak menghasilkan penjualan sukses palsu

### 8.19 Acceptance Criteria Lengkap — Sales

**FR-SAL-002 — Setelah commit**

- **Given** posting penjualan sudah commit
- **When** proses pencetakan gagal
- **Then** transaksi tetap posted dan percobaan cetak dapat diulang tanpa posting baru

**FR-SAL-003 — Immutability**

- **Given** penjualan berstatus posted
- **When** pengguna mencoba menghapus baris atau mengubah harga baris
- **Then** sistem menolak dan hanya menyediakan retur atau dokumen pembalik

**FR-SAL-004 — Penomoran atomik**

- **Given** dua kasir memposting transaksi secara bersamaan
- **When** kedua posting berhasil
- **Then** setiap transaksi memperoleh nomor berbeda dan tidak ada nomor yang sama
- **And Given** sebuah transaksi dibatalkan
- **When** nomor dibatalkan tersebut dicari
- **Then** nomor tetap terlacak dan tidak dipakai ulang

**FR-SAL-005 — Status terpisah**

- **Given** penjualan posted dengan sebagian barang diretur dan pembayaran lunas
- **When** pengguna membuka detail transaksi
- **Then** status penjualan menampilkan `partially_returned` dan status pembayaran menampilkan `paid` secara terpisah, tidak digabung menjadi satu label

**FR-SAL-006 — Penjualan tempo**

- **Given** pelanggan tidak terdaftar
- **When** kasir mencoba memilih metode tempo
- **Then** sistem menolak
- **And Given** pelanggan terdaftar dengan status blokir
- **When** kasir mencoba tempo
- **Then** sistem menolak dan menampilkan alasan blokir

**FR-SAL-008 — Sales order P1**

- **Given** alur penjualan dengan pengiriman terpisah aktif
- **When** pelanggan membayar sekarang dan barang dikirim nanti
- **Then** dokumen sales order terbentuk dan stok tidak berkurang sampai delivery diposting
- **Status:** P1

### 8.20 Acceptance Criteria Lengkap — Returns

**FR-RET-001 — Batalkan draft**

- **Given** dokumen retur berstatus draft
- **When** pengguna membatalkan
- **Then** tidak ada mutasi stok dan tidak ada perubahan uang; jejak aktivitas tetap tersimpan

**FR-RET-002 — Void bergantung**

- **Given** transaksi posted memiliki alokasi pembayaran aktif yang belum dibalik
- **When** pengguna mencoba void
- **Then** sistem menolak dan menyebutkan dependensi yang belum dibereskan
- **And Given** seluruh dependensi telah dibalik
- **When** void disetujui dengan alasan
- **Then** dokumen pembalik terbentuk dan tertaut ke dokumen asal

**FR-RET-006 — Retur pada invoice terutang dan lunas**

- **Given** invoice masih terutang Rp600.000 dan retur Rp200.000
- **When** retur diposting
- **Then** piutang terkait berkurang Rp200.000 dan tidak ada kas keluar
- **And Given** invoice sudah lunas
- **When** retur Rp200.000 diposting
- **Then** terbentuk kewajiban refund atau kredit pelanggan senilai Rp200.000
- **And When** refund dibayar
- **Then** kas keluar Rp200.000 tercatat terpisah

**FR-RET-007 — Retur beli**

- **Given** retur beli 5 PCS yang benar-benar dikembalikan ke pemasok
- **When** retur diposting
- **Then** stok berkurang 5 PCS dan kredit pemasok mengurangi utang atau membentuk tagihan refund pemasok sesuai kondisi

**FR-RET-008 — Tukar barang**

- **Given** pelanggan menukar barang Rp100.000 dengan barang Rp120.000
- **When** retur dan penjualan baru diposting
- **Then** kedua dokumen saling tertaut dan selisih Rp20.000 ditagihkan eksplisit

**FR-RET-009 — Alokasi dari transaksi asal**

- **Given** transaksi asal memiliki diskon invoice yang teralokasi
- **When** sebagian baris diretur
- **Then** nilai retur memakai alokasi diskon transaksi asal, bukan harga atau diskon master saat ini

**FR-RET-011 — Refund tidak melebihi hak**

- **Given** pelanggan telah membayar Rp400.000 dan melakukan retur senilai Rp300.000
- **When** pengguna mencoba refund Rp500.000
- **Then** sistem menolak karena melebihi hak pelanggan setelah memperhitungkan pembayaran, retur sebelumnya, dan saldo utang

**FR-RET-012 — Void penuh**

- **Given** transaksi posted memiliki retur sebagian yang sudah posted
- **When** pengguna mencoba void penuh
- **Then** sistem menolak sampai retur tersebut dibalik terlebih dahulu

### 8.21 Acceptance Criteria Lengkap — Payment

**FR-PAY-001 — Atribut pembayaran**

- **Given** Finance mencatat pembayaran manual
- **When** dokumen pembayaran disimpan
- **Then** atribut nominal, metode, akun, referensi, waktu pencatatan, pembuat, status verifikasi, waktu verifikasi, dan petugas verifikasi tersedia dan dapat ditampilkan
- **And Given** pembayaran belum diverifikasi
- **Then** waktu verifikasi dan petugas verifikasi bernilai kosong, bukan nilai tebakan

**FR-PAY-003 — Pembayaran pending tidak mengubah keuangan**

- **Given** pelanggan P memiliki piutang Rp600.000
- **When** pembayaran transfer manual Rp400.000 dicatat dengan status `pending_verification`
- **Then** piutang P tetap Rp600.000, status invoice tetap `partially_paid` atau `unpaid` sesuai alokasi terverifikasi, dan kas maupun bank tidak bertambah
- **And When** laporan arus kas periode dijalankan
- **Then** nilai Rp400.000 tidak muncul sebagai penerimaan kas, tetapi muncul pada kartu Pembayaran Menunggu Verifikasi

**FR-PAY-004 — Verifikasi**

- **Given** pembayaran pending Rp400.000
- **When** Finance dengan permission verifikasi menyetujui
- **Then** status menjadi `verified`, petugas dan waktu verifikasi tersimpan, piutang berkurang Rp400.000, dan audit mencatat transisi status
- **And When** Finance menolak
- **Then** status menjadi `rejected`, piutang tidak berubah, dan alasan penolakan tercatat
- **And Given** pengguna berperan Kasir
- **When** Kasir mencoba memverifikasi
- **Then** sistem menolak dengan HTTP 403

**FR-PAY-005 — Cicilan multi-invoice**

- **Given** pelanggan memiliki dua invoice dengan sisa Rp300.000 dan Rp200.000
- **When** Finance menerima pembayaran Rp400.000
- **Then** pengguna wajib mengalokasikan eksplisit, dan sisa piutang setelah verifikasi menjadi Rp100.000 pada invoice pertama

**FR-PAY-006 — Split payment**

- **Given** satu transaksi dengan tunai Rp300.000 dan transfer manual Rp200.000
- **When** transaksi diposting
- **Then** dua baris pembayaran terbentuk; baris tunai berstatus `verified`, baris transfer berstatus `pending_verification`
- **And When** laporan kas periode dijalankan
- **Then** hanya Rp300.000 dihitung sebagai penerimaan tunai

**FR-PAY-007 — Kelebihan pembayaran**

- **Given** sisa tagihan Rp500.000
- **When** pembayaran diisi Rp600.000
- **Then** sistem menolak atau menyimpan kelebihan hanya melalui fitur saldo kredit dengan bukti
- **And When** kelebihan disimpan tanpa dokumen saldo kredit
- **Then** sistem menolak dan tidak membentuk piutang negatif

**FR-PAY-008 — Pembatalan pembayaran**

- **Given** pembayaran `verified` telah mengurangi piutang
- **When** pembayaran dibatalkan melalui dokumen pembalik
- **Then** piutang kembali ke nilai sebelumnya dan audit mencatat pembalikan

**FR-PAY-009 — Deduplikasi referensi**

- **Given** pembayaran dengan referensi `TRF-001` pada akun BCA dan metode transfer
- **When** pengguna menyimpan pembayaran lain dengan `TRF-001` pada akun dan metode yang sama
- **Then** sistem menolak sebagai duplikat
- **And When** referensi sama dipakai pada akun yang berbeda
- **Then** sistem menerima karena lingkup deduplikasi adalah kombinasi akun dan metode

**FR-PAY-010 — Tidak ada integrasi pembayaran**

- **Given** sistem berjalan
- **When** penguji memeriksa route dan konfigurasi
- **Then** tidak ditemukan route webhook, callback, endpoint sinkronisasi status pembayaran, maupun kredensial provider pembayaran
- **And When** penguji mencoba memanggil URL callback pembayaran
- **Then** sistem mengembalikan 404

**FR-PAY-011 — QRIS manual tersedia**

- **Given** kasir membuka pilihan metode pembayaran
- **When** daftar metode ditampilkan
- **Then** QRIS tersedia sebagai metode manual
- **And When** QRIS dipilih
- **Then** pembayaran berstatus `pending_verification` sampai diverifikasi manual

**FR-PAY-012 — Transfer bank manual**

- **Given** pelanggan mentransfer via bank di luar sistem
- **When** kasir mencatat pembayaran transfer dengan referensi
- **Then** pembayaran berstatus `pending_verification` dan tidak dianggap sah sebelum verifikasi Finance

**FR-PAY-013 — Refund**

- **Given** kewajiban refund Rp200.000 terbentuk dari retur
- **When** refund dibayar
- **Then** kas keluar Rp200.000 tercatat terpisah dengan referensi ke retur asal, dan kewajiban refund berkurang Rp200.000

### 8.22 Acceptance Criteria Lengkap — Receivables dan Payables

**FR-AR-002 — Saran alokasi**

- **Given** pelanggan memiliki invoice jatuh tempo 10 hari dan 30 hari lalu
- **When** Finance membuka form penerimaan pembayaran
- **Then** saran alokasi dimulai dari invoice yang paling lama jatuh tempo, dan alokasi tetap wajib dipilih eksplisit

**FR-AR-003 — Aging**

- **Given** tanggal laporan 31 Des 2026 dan invoice jatuh tempo 5 Des 2026
- **When** laporan aging dijalankan
- **Then** invoice masuk bucket 1–30 hari
- **And Given** invoice jatuh tempo 30 Nov 2026
- **Then** invoice masuk bucket 31–60 hari

**FR-AR-005 — Write off**

- **Given** piutang Rp500.000 tidak tertagih
- **When** pengguna mencoba menghapus piutang tanpa dokumen write off
- **Then** sistem menolak
- **And When** write off dibuat dengan alasan dan approval
- **Then** piutang berkurang Rp500.000, beban tercatat, dan audit merekam alasan serta penyetuju

**FR-AP-001 — Dua komponen kewajiban**

- **Given** utang pemasok Rp1.000.000 dan barang diterima belum ditagih Rp500.000
- **When** dashboard dibuka
- **Then** kedua komponen ditampilkan terpisah dan tidak digabung menjadi satu label

**FR-AP-002 — Pembayaran utang atomik**

- **Given** utang pemasok Rp1.000.000 dan kas bank Rp5.000.000
- **When** pembayaran Rp400.000 diverifikasi
- **Then** utang menjadi Rp600.000 dan kas bank menjadi Rp4.600.000 dalam satu transaksi database

**FR-AP-004 — Pembayaran utang tidak menambah stok**

- **Given** utang pemasok atas penerimaan yang sudah posted
- **When** pembayaran utang dilakukan
- **Then** qty stok tidak berubah dan HPP penjualan tidak berubah

### 8.23 Acceptance Criteria Lengkap — Cash dan Shift

**FR-CASH-001 — Atribut pembayaran kas**

- **Given** pembayaran kas dicatat
- **When** detail pembayaran dibuka
- **Then** tampil arah masuk atau keluar, tanggal, akun, metode, nominal, status verifikasi, referensi, lampiran, pembuat, dan alokasi dokumen

**FR-CASH-003 — Verifikasi Finance**

- **Given** transaksi bank manual dicatat
- **When** transaksi belum diverifikasi Finance
- **Then** transaksi tidak memengaruhi saldo akun yang sah
- **And When** Finance memverifikasi sesuai kewenangan
- **Then** saldo akun berubah dan audit merekam verifikasi

**FR-CASH-004 — Kas sah hanya dari pembayaran terverifikasi**

- **Given** pembayaran pending Rp400.000 dan pembayaran terverifikasi Rp300.000
- **When** laporan arus kas periode dijalankan
- **Then** penerimaan kas tercatat Rp300.000, dan Rp400.000 hanya muncul pada informasi pembayaran menunggu verifikasi

**FR-SHF-001 — Satu shift per terminal**

- **Given** terminal T1 memiliki shift terbuka
- **When** pengguna lain mencoba membuka shift pada T1
- **Then** sistem menolak dengan pesan terminal sedang dipakai

**FR-SHF-002 — Modal kas**

- **Given** kasir membuka shift dengan modal Rp500.000
- **When** laporan omzet periode dijalankan
- **Then** modal Rp500.000 tidak dihitung sebagai omzet atau penerimaan usaha

**FR-SHF-003 — Shift sumber**

- **Given** penjualan dan pergerakan kas laci terjadi
- **When** pengguna membuka detail shift
- **Then** setiap penjualan dan pergerakan kas memiliki shift sumber yang terisi

**FR-SHF-004 — Kas nonpenjualan**

- **Given** kasir mengeluarkan kas laci untuk keperluan nonpenjualan
- **When** pengguna menyimpan tanpa jenis, alasan, atau akun lawan
- **Then** sistem menolak
- **And When** ketiganya diisi
- **Then** pencatatan diterima dan kas laci berkurang

**FR-SHF-006 — Nontunai tidak menambah laci**

- **Given** shift mencatat penjualan nontunai Rp700.000
- **When** kas seharusnya dihitung
- **Then** nilai Rp700.000 tidak menambah uang fisik laci

**FR-SHF-007 — Selisih kas**

- **Given** kas seharusnya Rp1.300.000 dan kas aktual Rp1.280.000
- **When** kasir menutup shift tanpa penjelasan selisih
- **Then** sistem menolak
- **And When** penjelasan diisi dan approval sesuai ambang diberikan
- **Then** selisih Rp20.000 tercatat dan tidak dihapus atau diubah otomatis menjadi biaya
- **Status:** ambang approval bergantung pada OQ-05

**FR-SHF-008 — Rekonsiliasi dan kunci**

- **Given** shift ditutup dan direkonsiliasi
- **When** pengguna mencoba menambah mutasi kas pada shift tersebut
- **Then** sistem menolak karena shift berstatus `closed`

**FR-SHF-009 — Setoran laci**

- **Given** laci kasir memiliki saldo Rp1.000.000
- **When** setoran Rp900.000 ke kas utama dicatat
- **Then** kedua sisi tercatat sebagai transfer internal dan tidak menjadi pendapatan atau beban

**FR-SHF-010 — Shift tertinggal**

- **Given** shift tertinggal dalam status `open` pada hari sebelumnya
- **When** supervisor menutup dengan alasan
- **Then** shift tertutup dan audit merekam supervisor, waktu, dan alasan

**FR-SHF-011 — Status shift**

- **Given** kasir menekan tutup shift
- **When** proses rekonsiliasi berjalan
- **Then** status shift menjadi `closing` lalu `closed` setelah rekonsiliasi selesai

### 8.24 Acceptance Criteria Lengkap — Expense

**FR-EXP-001 — Atribut biaya**

- **Given** biaya operasional dicatat
- **When** detail biaya dibuka
- **Then** tampil tanggal pengakuan, tanggal pembayaran, kategori, nominal, penerima, lampiran, status, dan akun pembayaran

**FR-EXP-003 — Pembelian bukan biaya**

- **Given** pembelian barang dagang senilai Rp1.000.000
- **When** laporan laba operasional dijalankan
- **Then** nilai tersebut muncul sebagai persediaan, bukan biaya operasional

**FR-EXP-004 — Modal dan pengambilan pribadi**

- **Given** pemilik mengambil dana Rp500.000 untuk keperluan pribadi
- **When** pencatatan memakai kategori kas pengambilan pribadi
- **Then** kas berkurang Rp500.000 dan laba operasional tidak terpengaruh

**FR-EXP-005 — Penyusutan manual**

- **Given** pengguna berizin mencatat penyesuaian beban penyusutan
- **When** penyesuaian diposting
- **Then** beban tercatat pada laba operasional
- **And Given** pengguna tidak berizin
- **When** mencoba mencatat
- **Then** sistem menolak

### 8.25 Acceptance Criteria Lengkap — Reporting

**FR-RPT-001 — Filter dashboard**

- **Given** data mencakup dua lokasi dan dua kasir
- **When** pengguna memfilter berdasarkan satu lokasi dan satu kasir
- **Then** seluruh kartu dan daftar pendukung memakai filter yang sama

**FR-RPT-002 — Label basis tanggal**

- **Given** dashboard menampilkan kartu penerimaan dan kartu penjualan
- **When** pengguna membuka keterangan kartu
- **Then** setiap kartu menyebut basis tanggalnya secara eksplisit

**FR-RPT-003 — Basis tanggal berbeda**

- **Given** penjualan posted 1 Des dan pembayarannya diverifikasi 5 Des
- **When** dashboard periode 1–3 Des dijalankan
- **Then** penjualan masuk periode penjualan dan penerimaan tidak masuk, karena memakai tanggal pembayaran terkonfirmasi

**FR-RPT-006 — Drill-down**

- **Given** kartu penjualan menampilkan total tertentu
- **When** pengguna mengeklik kartu
- **Then** daftar pendukung terbuka dengan filter yang sama dan total yang cocok

**FR-RPT-007 — Perbandingan periode**

- **Given** periode pembanding memiliki nilai nol
- **When** persentase perubahan dihitung
- **Then** sistem menampilkan "tidak tersedia", bukan pembagian dengan nol atau angka tak hingga

**FR-RPT-008 — Metadata ekspor**

- **Given** pengguna mengekspor laporan dengan filter tertentu
- **When** file dibuka
- **Then** file memuat judul, periode, filter, basis tanggal, waktu pembuatan, dan identitas pengguna

**FR-RPT-010 — Formula injection**

- **Given** nama pelanggan diawali karakter `=`
- **When** data diekspor ke spreadsheet
- **Then** nilai tersebut diamankan sehingga tidak dieksekusi sebagai formula

**FR-RPT-011 — Ekspor asinkron**

- **Given** permintaan ekspor berukuran besar
- **When** pengguna meminta ekspor
- **Then** sistem membuat job, menampilkan status, dan pengguna dapat melanjutkan pekerjaan
- **And When** hasil ekspor tersedia
- **Then** file hanya dapat diunduh oleh pemohon dan memiliki waktu kedaluwarsa

### 8.26 Acceptance Criteria Lengkap — Integrity

**FR-INT-001 — Atomicity**

- **Given** posting penjualan gagal pada salah satu penulisan
- **When** transaksi database di-rollback
- **Then** tidak ada header, item, ledger, balance, pembayaran, atau audit yang tersisa

**FR-INT-003 — Lock ordering**

- **Given** dua operasi bersamaan menyentuh SKU dan lokasi yang sama
- **When** keduanya berjalan
- **Then** urutan pengambilan lock konsisten dan tidak menghasilkan deadlock permanen

**FR-INT-005 — Retry deadlock**

- **Given** operasi gagal karena deadlock
- **When** sistem melakukan retry
- **Then** jumlah retry dibatasi dan seluruh retry memakai request ID yang sama sehingga tidak menghasilkan efek ganda

**FR-INT-006 — Protokol lock kompatibel**

- **Given** sesi opname aktif pada lokasi L
- **When** checkout pada L berjalan bersamaan dengan tutup periode
- **Then** keduanya tidak saling menimpa dan tidak terjadi mutasi ganda

**FR-INT-007 — Urutan lock terdokumentasi**

- **Given** posting checkout dan posting opname berjalan bersamaan
- **When** keduanya mengambil lock
- **Then** urutan periode, shift, lokasi opname, pelanggan kredit, dan baris inventory diikuti oleh keduanya

**FR-INT-008 — Alokasi pembayaran serentak**

- **Given** dua pembayaran diterima untuk invoice yang sama secara bersamaan
- **When** keduanya diproses
- **Then** total alokasi tidak melebihi sisa tagihan

**FR-INT-009 — Redis bukan penjaga utama**

- **Given** Redis tidak tersedia sementara
- **When** checkout diposting
- **Then** konsistensi stok dan uang tetap terjaga melalui transaksi database, dan pekerjaan asinkron ditunda tanpa merusak data

**FR-INT-010 — Outbox**

- **Given** commit berhasil namun proses berhenti sebelum job dikirim
- **When** sistem kembali berjalan
- **Then** event outbox yang belum terkirim diproses dan tidak ada pekerjaan yang hilang

**FR-INT-011 — Periode closed**

- **Given** periode P berstatus `closed`
- **When** pengguna memposting dokumen tertanggal P
- **Then** sistem menolak dengan kode `PERIOD_CLOSED`

**FR-INT-012 — Constraint unik**

- **Given** constraint unik nomor dokumen, idempotency key, dan referensi sumber mutasi aktif
- **When** dua posting mencoba memakai nilai yang sama
- **Then** database menolak yang kedua dan sistem melaporkan konflik tanpa membuat data ganda

### 8.27 Acceptance Criteria Lengkap — Security

**FR-SEC-002 — Pembatasan lokasi**

- **Given** pengguna hanya memiliki akses ke lokasi L1
- **When** pengguna mengakses dokumen lokasi L2 dengan ID langsung
- **Then** sistem menolak dengan HTTP 403 dan tidak mengembalikan isi dokumen

**FR-SEC-003 — Frontend bukan otorisasi**

- **Given** tombol aksi disembunyikan pada UI karena pengguna tidak berizin
- **When** pengguna memanggil endpoint aksi tersebut secara langsung
- **Then** backend tetap menolak dengan HTTP 403

**FR-SEC-004 — HPP tidak bocor**

- **Given** pengguna berperan Kasir
- **When** pengguna memuat halaman produk, POS, dan ekspor penjualan
- **Then** tidak ada field HPP pada payload maupun file hasil ekspor

**FR-SEC-005 — Akun bersama dan Owner aktif**

- **Given** sistem berjalan
- **When** admin mencoba menonaktifkan Owner aktif terakhir
- **Then** sistem menolak dan menyarankan mengaktifkan Owner lain terlebih dahulu

**FR-SEC-006 — Isolasi cache**

- **Given** pengguna A telah login dan memuat dashboard
- **When** pengguna B membuka halaman yang sama
- **Then** pengguna B tidak menerima data pengguna A dari cache bersama

**FR-SEC-007 — Validasi lampiran**

- **Given** pengguna mengunggah file dengan ekstensi gambar namun isi bukan gambar
- **When** validasi dilakukan
- **Then** sistem menolak
- **And Given** file valid diunggah
- **Then** nama file disimpan acak dan lokasi penyimpanan tidak dapat mengeksekusi file

**FR-SEC-008 — Unduh lampiran**

- **Given** pengguna tanpa izin mengetahui URL lampiran
- **When** pengguna mengakses URL langsung
- **Then** sistem menolak
- **And Given** pengguna berizin
- **Then** unduhan melalui URL berbatas waktu dan berhasil sebelum kedaluwarsa

**FR-SEC-009 — Kontrol keamanan dasar**

- **Given** permintaan login dengan kredensial salah berulang
- **When** batas percobaan terlampaui
- **Then** rate limit aktif dan permintaan ditolak
- **And Given** pengguna logout atau dinonaktifkan
- **Then** sesi lama tidak dapat dipakai kembali

**FR-SEC-010 — MFA**

- **Given** layanan MFA tersedia pada infrastruktur terpilih
- **When** Owner atau Finance login
- **Then** MFA dapat diaktifkan dan diminta sebagai faktor tambahan
- **Status:** bergantung pada ketersediaan layanan; jika tidak tersedia, ditandai **NOT VERIFIED**

### 8.28 Acceptance Criteria Lengkap — Audit

**FR-AUD-001 — Jejak aksi sensitif**

- **Given** pengguna melakukan approval, verifikasi pembayaran, void, write off, atau perubahan harga
- **When** audit trail dibuka
- **Then** setiap aksi memuat pengguna, waktu, objek, aksi, perubahan, dan referensi approval

**FR-AUD-002 — Audit tidak dapat diedit**

- **Given** audit trail berisi entri
- **When** pengguna operasional mencoba mengubah atau menghapus entri
- **Then** sistem menolak karena tidak tersedia operasi tersebut

**FR-AUD-003 — Tidak menyimpan rahasia**

- **Given** pengguna login dan mengubah password
- **When** audit trail dibuka
- **Then** tidak ada password, hash, atau token yang tersimpan pada audit

**FR-AUD-006 — Audit verifikasi pembayaran**

- **Given** pembayaran diverifikasi dari status `pending_verification`
- **When** audit trail pembayaran dibuka
- **Then** tercatat siapa yang memverifikasi, kapan, dari status apa ke status apa

### 8.29 Acceptance Criteria Lengkap — Import

**FR-IMP-001 — Template dan preview**

- **Given** pengguna mengunduh template CSV
- **When** pengguna mengunggah file sesuai template
- **Then** sistem menampilkan preview sebelum posting
- **And When** file memuat baris duplikat
- **Then** preview menandai baris duplikat tersebut

**FR-IMP-003 — Error per baris**

- **Given** file impor memiliki baris dengan kolom wajib kosong
- **When** pengguna menjalankan preview
- **Then** laporan per baris menyebut nomor baris dan kolom yang gagal
- **And When** pengguna membetulkan baris tersebut
- **Then** kesalahan hilang dari laporan

### 8.30 Acceptance Criteria Lengkap — Operations

**FR-OPS-001 — Backup**

- **Given** konfigurasi backup aktif
- **When** backup dijalankan
- **Then** backup database konsisten, terpisah dari server utama, terenkripsi, dan mencakup lampiran
- **And When** RPO 1 jam menjadi target
- **Then** konfigurasi mencakup backup yang lebih rapat dari harian

**FR-OPS-002 — Uji restore**

- **Given** backup tersedia
- **When** uji restore dilaksanakan
- **Then** hasilnya menunjukkan durasi pemulihan dan data yang berhasil dipulihkan
- **And When** uji dijalankan terhadap data lampiran, akses, dan dokumen sumber
- **Then** ketiganya pulih sesuai target uji

**FR-OPS-003 — Alert**

- **Given** sistem berjalan
- **When** backup gagal, posting error berulang, selisih saldo ledger terdeteksi, atau job kritis gagal
- **Then** alert terkirim sesuai konfigurasi

**FR-OPS-004 — Log terstruktur**

- **Given** sebuah request diproses
- **When** log diperiksa
- **Then** log memuat request ID, durasi, error, dan sumber dokumen tanpa data sensitif

**FR-OPS-005 — Perangkat**

- **Given** perangkat pilot terdiri dari browser stabil, scanner USB, dan printer termal
- **When** pengujian perangkat dilakukan
- **Then** scanner bertindak sebagai keyboard, shortcut POS berfungsi, dan printer termal tercetak fisik

**FR-OPS-006 — Cetak browser**

- **Given** cetak browser menjadi baseline
- **When** kasir mencetak struk
- **Then** dialog cetak browser muncul sesuai mekanisme baseline
- **And Given** bisnis membutuhkan cetak tanpa dialog
- **Then** kebutuhan tersebut dicatat sebagai kebutuhan komponen lokal tersendiri, bukan diselesaikan pada P0


---

## 9. Non-Functional Requirements

### 9.1 Kapasitas dan performa

Usulan uji awal: 20.000 SKU, 30 pengguna aktif, 10 terminal POS bersamaan, 2.000 transaksi penjualan per hari dengan rata-rata 10 baris. Volume ini **harus diganti** jika data bisnis nyata berbeda (OQ-01).

| ID | Requirement | Target | Metode pengukuran | Status |
|---|---|---|---|---|
| NFR-PERF-001 | Pencarian produk | P95 ≤ 1 detik pada dataset dan jaringan pilot | Uji beban pada staging | Proposed |
| NFR-PERF-002 | Respons perubahan keranjang lokal | ≤ 200 ms di perangkat target | Profiling browser pada perangkat pilot | Proposed |
| NFR-PERF-003 | Posting checkout | P95 ≤ 2 detik, di luar layanan eksternal dan cetak | Uji beban checkout | Proposed |
| NFR-PERF-004 | Dashboard periode berjalan | P95 ≤ 5 detik | Uji beban dashboard | Proposed |
| NFR-PERF-005 | Laporan besar | Diproses asinkron; pengguna melihat status dan dapat melanjutkan pekerjaan | Uji job ekspor | Proposed |
| NFR-PERF-006 | Validasi data checkout | Data saldo untuk checkout selalu divalidasi terhadap sumber transaksi, bukan cache laporan | Uji rekonsiliasi U30 | Proposed |

### 9.2 Reliability dan data integrity

| ID | Requirement | Target | Status |
|---|---|---|---|
| NFR-REL-001 | Atomicity posting | Seluruh efek posting berhasil atau seluruhnya batal | Required |
| NFR-REL-002 | Idempotency posting | Request ulang menghasilkan tepat satu efek bisnis | Required |
| NFR-REL-003 | Rekonsiliasi ledger dan balance | Selisih 0 pada pemeriksaan otomatis | Required |
| NFR-REL-004 | Ketahanan lock | Tidak ada deadlock permanen; retry terbatas dengan key sama | Required |

### 9.3 Availability dan recovery

| ID | Requirement | Target | Status |
|---|---|---|---|
| NFR-AVAIL-001 | SLA ketersediaan | **TBD** — disepakati setelah infrastruktur dipilih. Bukan janji pada dokumen ini | Open — OQ-03 |
| NFR-RPO-001 | Recovery Point Objective | Maksimal 1 jam (usulan) | Proposed |
| NFR-RTO-001 | Recovery Time Objective | Maksimal 4 jam (usulan) | Proposed |
| NFR-BKP-001 | Backup | Konsisten, terpisah dari server utama, terenkripsi, mencakup lampiran; backup harian saja tidak cukup untuk RPO 1 jam | Required |
| NFR-BKP-002 | Uji restore | Dilakukan sebelum go live dan berkala, hasil menunjukkan durasi dan data yang pulih | Required |

### 9.4 Security

| ID | Requirement | Status |
|---|---|---|
| NFR-SEC-001 | Seluruh trafik aplikasi melalui HTTPS | Required |
| NFR-SEC-002 | Password disimpan dengan algoritma hash adaptif dengan parameter yang diuji pada server target | Required |
| NFR-SEC-003 | Rate limit pada endpoint autentikasi | Required |
| NFR-SEC-004 | Sesi dicabut saat logout dan saat pengguna dinonaktifkan | Required |
| NFR-SEC-005 | Seluruh input divalidasi di server; query terparameterisasi | Required |
| NFR-SEC-006 | Perlindungan CSRF aktif pada seluruh operasi mutasi | Required |
| NFR-SEC-007 | Secrets tidak disimpan di repository maupun variabel yang terekspos ke client | Required |

### 9.5 Observability

| ID | Requirement | Status |
|---|---|---|
| NFR-OBS-001 | Log terstruktur memuat request ID, durasi, error, dan sumber dokumen | Required |
| NFR-OBS-002 | Alert untuk kegagalan backup, error posting berulang, selisih saldo ledger, dan kegagalan job kritis | Required |
| NFR-OBS-003 | Health check untuk proses dan kesiapan dependency kritis tanpa membocorkan detail publik | Required |
| NFR-OBS-004 | OpenTelemetry | **Proposed** — hanya jika observability requirement menuntut distributed tracing. Kebutuhan belum terbukti (OQ-04) |

### 9.6 Maintainability dan compatibility

| ID | Requirement | Status |
|---|---|---|
| NFR-MNT-001 | Type checking ketat pada kode TypeScript frontend | Required |
| NFR-MNT-002 | Migrasi database berurutan, terversi, dan diuji pada salinan data staging sebelum migrasi produksi | Required |
| NFR-MNT-003 | Versi dependency di-pin; versi patch tidak diasumsikan dari dokumen ini | Required |
| NFR-COMP-001 | Browser stabil pada perangkat pilot; aplikasi web desktop-first dengan responsif tablet | Required |
| NFR-COMP-002 | Scanner USB yang bertindak sebagai keyboard dan printer termal diuji secara fisik | Required |

---

## 10. Business Rules

Aturan berikut wajib dipertahankan oleh seluruh bagian dokumen dan oleh implementasi. Setiap aturan memiliki ID yang dapat dirujuk.

### 10.1 Inventory dan stock

| ID | Aturan |
|---|---|
| BR-INV-01 | Stock movement harus dapat ditelusuri ke dokumen sumber |
| BR-INV-02 | Stock ledger merupakan sumber histori mutasi persediaan |
| BR-INV-03 | Balance table merupakan ringkasan saldo transaksional, bukan sumber kebenaran independen |
| BR-INV-04 | Stok tidak boleh menjadi negatif |
| BR-INV-05 | Transaksi stok harus memperhatikan lokasi |
| BR-INV-06 | Multi-unit conversion harus konsisten |
| BR-INV-07 | Faktor konversi yang sudah digunakan transaksi tidak boleh diubah secara retroaktif |
| BR-INV-08 | Retur, adjustment, opname, dan transfer harus memiliki histori |
| BR-INV-09 | Jumlah kemasan wajib bilangan bulat; kuantitas desimal hanya untuk satuan yang secara eksplisit mengizinkan barang timbang pada P1 |
| BR-INV-10 | Kuantitas nol dan negatif ditolak pada dokumen biasa |

### 10.2 Costing dan finance

| ID | Aturan |
|---|---|
| BR-COST-01 | HPP menggunakan perpetual moving weighted average per SKU per lokasi |
| BR-COST-02 | HPP transaksi disimpan sebagai snapshot |
| BR-COST-03 | Perubahan harga pembelian berikutnya tidak boleh mengubah HPP transaksi lama |
| BR-COST-04 | Nilai uang dan kuantitas resmi menggunakan decimal arithmetic dengan presisi yang ditetapkan |
| BR-COST-05 | Floating point tidak boleh digunakan untuk perhitungan keuangan resmi |
| BR-COST-06 | Penjualan, penerimaan pembayaran, omzet, piutang, dan arus kas harus dibedakan |
| BR-COST-07 | Laba kotor dan laba operasional dihitung berdasarkan definisi KPI yang eksplisit |
| BR-COST-08 | Pembayaran cicilan harus memiliki alokasi yang eksplisit |

### 10.3 Transaction integrity

| ID | Aturan |
|---|---|
| BR-INT-01 | Posting transaksi harus atomic |
| BR-INT-02 | Checkout tidak boleh menghasilkan transaksi duplikat |
| BR-INT-03 | Idempotency diterapkan pada operasi posting yang relevan |
| BR-INT-04 | Transaksi yang sudah diposting tidak boleh dihapus atau diedit secara langsung |
| BR-INT-05 | Koreksi menggunakan reversal atau dokumen pembalik yang terhubung ke dokumen asal |
| BR-INT-06 | Operasi stok harus aman terhadap konkurensi |
| BR-INT-07 | Locking harus mencegah dua kasir menjual stok terakhir secara bersamaan |
| BR-INT-08 | Deadlock ditangani dengan retry terbatas dan lock ordering yang konsisten |
| BR-INT-09 | Status pembayaran dan status pemenuhan tidak digabung menjadi satu label |

### 10.4 Security

| ID | Aturan |
|---|---|
| BR-SEC-01 | RBAC ditegakkan di backend |
| BR-SEC-02 | Pembatasan akses berdasarkan lokasi ditegakkan di backend |
| BR-SEC-03 | Menyembunyikan tombol di frontend bukan kontrol akses |
| BR-SEC-04 | Aksi sensitif harus memiliki audit trail |
| BR-SEC-05 | Akun pengguna tidak boleh digunakan bersama |

### 10.5 Payment — manual only

| ID | Aturan |
|---|---|
| BR-PAY-01 | Seluruh pembayaran diproses di luar aplikasi dan dicatat secara manual |
| BR-PAY-02 | Transfer bank dan QRIS wajib diverifikasi manual sebelum dianggap sah |
| BR-PAY-03 | Pembayaran berstatus belum terverifikasi tidak mengurangi piutang, tidak melunasi invoice, dan tidak dihitung sebagai penerimaan kas atau bank |
| BR-PAY-04 | Pembayaran tunai yang diterima langsung di laci boleh langsung berstatus terverifikasi oleh kasir |
| BR-PAY-05 | QRIS manual tetap sah sebagai metode pembayaran |
| BR-PAY-06 | Sistem tidak menyimpan kredensial provider pembayaran |
| BR-PAY-07 | Refund dicatat sebagai kas keluar terpisah dengan referensi dokumen asal |
| BR-PAY-08 | Kelebihan pembayaran tidak boleh menjadi piutang negatif tanpa dokumen saldo kredit |

### 10.6 Operational

| ID | Aturan |
|---|---|
| BR-OPS-01 | POS memerlukan koneksi jaringan |
| BR-OPS-02 | Offline checkout bukan bagian dari P0 |
| BR-OPS-03 | Kegagalan printer tidak boleh menyebabkan transaksi diposting ulang |
| BR-OPS-04 | Backup dan restore harus dapat diuji |
| BR-OPS-05 | Ekspor harus mengikuti permission pengguna |
| BR-OPS-06 | Tanggal fisik boleh dicatat mundur sebagai informasi; tanggal posting tidak disisipkan ke urutan valuasi lampau pada P0 |

---

## 11. Business Process dan Workflow

### 11.1 POS checkout

```mermaid
flowchart TD
    A[Kasir login dan buka shift] --> B[Pilih pelanggan]
    B --> C[Scan barcode / cari SKU]
    C --> D[Keranjang: satuan, qty, harga efektif, diskon]
    D --> E{Total alokasi = total tagihan?}
    E -- Tidak --> D
    E -- Ya --> F[Nilai efektif dihitung backend]
    F --> G[Validasi ulang: harga, stok, kredit, shift, lock lokasi]
    G -- Gagal --> H[Tolak dengan kode error spesifik]
    G -- Lolos --> I[Posting atomik: header, item, snapshot HPP, ledger, balance, pembayaran, audit, idempotency]
    I --> J[Commit]
    J --> K[Setelah commit: cetak struk, outbox event]
    K --> L{Pembayaran nontunai?}
    L -- Ya --> M[Status pending_verification]
    L -- Tidak --> N[Status verified oleh kasir]
    M --> O[Finance verifikasi manual]
    O --> P[Status verified: piutang berkurang]
```

### 11.2 Penerimaan barang dan invoice pemasok

```mermaid
flowchart TD
    A[Stok masuk fisik] --> B[Gudang input penerimaan: satuan, qty, kondisi, lokasi]
    B --> C[Konversi ke satuan dasar]
    C --> D[Biaya perolehan disetujui]
    D --> E[Posting penerimaan]
    E --> F[Stok bertambah + nilai persediaan bertambah]
    E --> G[Kewajiban barang diterima belum ditagih]
    H[Invoice pemasok diterima] --> I[Finance posting invoice]
    I --> J[Kewajiban direklasifikasi ke utang pemasok]
    I --> K[Stok TIDAK bertambah lagi]
    K --> L[Pembayaran supplier dicatat manual + verifikasi]
    L --> M[Utang berkurang, kas/bank berkurang]
```

### 11.3 Retur

```mermaid
flowchart TD
    A[Pelanggan retur] --> B{Periode transaksi asal}
    B -- Open --> C{Barang layak jual?}
    B -- Closed --> D[Ditolak: koreksi periode berjalan]
    C -- Ya --> E[Stok bertambah pada HPP snapshot asal]
    C -- Tidak --> F[Stok karantina, nilai asal]
    F --> G[Write off dengan approval]
    E --> H{Invoice sudah lunas?}
    H -- Belum --> I[Kredit mengurangi piutang]
    H -- Lunas --> J[Kewajiban refund / kredit pelanggan]
    J --> K[Refund dibayar: kas keluar terpisah]
```

### 11.4 Opname

```mermaid
flowchart TD
    A[Owner/Admin mulai sesi opname] --> B[Lokasi dikunci]
    B --> C[POS menampilkan status terkunci]
    C --> D[Gudang hitung fisik - blind count opsional]
    D --> E[Input hasil hitung + penjelasan selisih]
    E --> F[Owner menyetujui adjustment]
    F --> G[Posting opname atomik]
    G --> H[Mutasi adjustment + laporan penyesuaian]
    C -.-> I[Batalkan sesi]
    I --> J[Lock dilepas, tanpa mutasi]
```

### 11.5 Sequence posting atomik

```mermaid
sequenceDiagram
    participant K as Kasir
    participant A as Laravel App
    participant DB as PostgreSQL
    participant W as Queue Worker

    K->>A: POST checkout + Idempotency-Key
    A->>A: Auth, authorize, validate, cek Idempotency-Key
    A->>DB: BEGIN
    A->>DB: Klaim idempotency key (unique constraint)
    A->>DB: Lock periode, shift, lokasi, customer, inventory rows
    A->>DB: Validasi ulang state, saldo, limit, harga
    A->>DB: Hitung nilai decimal
    A->>DB: Tulis dokumen, item, snapshot HPP, ledger, balance, pembayaran, audit, outbox
    A->>DB: COMMIT
    A->>W: Dispatch outbox setelah commit
    A-->>K: Response transaksi
    W->>W: Cetak / notifikasi (idempotent, boleh retry)
```

---

## 12. Data dan Domain Concepts

**Batasan.** Tabel di bawah adalah **model data konseptual**, bukan schema database final. Nama tabel, tipe kolom, index, dan constraint final ditetapkan pada fase SAD dan Database Design setelah PRD disetujui.

### 12.1 Entity groups

| Group | Entitas utama dan relasi |
|---|---|
| Organisasi | `business`, `location`, `terminal`, `business_period` |
| Akses | `user`, `role`, `permission`, `user_role`, `role_permission`, `location_access` |
| Katalog | `product`, `category`, `brand`, `product_unit`, `barcode`, `price_list`, `price_tier`, `price_history` |
| Mitra | `customer`, `customer_group`, `supplier`, `credit_policy` |
| Pembelian | `purchase_document`, `purchase_item`, `goods_receipt`, `goods_receipt_item`, `supplier_invoice`, `supplier_invoice_item` |
| Penjualan | `sale`, `sale_item`, `held_cart`, `sale_return`, `sale_return_item` |
| Persediaan | `stock_movement`, `inventory_balance`, `cost_event`, `receipt_trace`, `stocktake`, `stocktake_item`, `adjustment` |
| Keuangan | `account`, `payment`, `payment_allocation`, `payment_verification`, `supplier_credit`, `customer_credit`, `refund_liability`, `expense`, `expense_category`, `cash_movement` |
| Kontrol | `cashier_shift`, `shift_reconciliation`, `approval`, `audit_event`, `attachment`, `idempotency_record`, `import_batch`, `export_job` |

### 12.2 Aturan penyimpanan item dan header

Setiap item transaksi menyimpan produk dan snapshot nama, SKU, satuan, faktor, qty dasar, harga, diskon, biaya, serta komponen terkait. Header menyimpan `business_id`, `location_id`, status, nomor, creator, approver, `posted_at`, dan waktu pembalikan bila ada. Timestamp disimpan dalam UTC dan ditampilkan pada zona bisnis.

### 12.3 Entitas pembayaran (baru pada v1.2)

`payment` memiliki atribut minimum:

| Atribut | Keterangan |
|---|---|
| `amount` | Nominal, tipe decimal NUMERIC |
| `method` | Metode pembayaran (tunai, transfer manual, QRIS manual, tempo) |
| `account_id` | Akun kas atau bank terkait |
| `external_reference` | Referensi transaksi eksternal, non-unique secara global, deduplikasi berdasarkan kombinasi akun dan metode |
| `recorded_at` | Waktu pencatatan |
| `recorded_by` | Pembuat pencatatan |
| `verification_status` | Status verifikasi |
| `verified_at` | Waktu verifikasi |
| `verified_by` | Petugas verifikasi |

`payment_verification` menyimpan riwayat transisi status verifikasi sebagai jejak audit yang tidak dapat diubah.

### 12.4 Index dan constraint minimum

Index minimum mencakup SKU, barcode, tanggal posting per lokasi, nomor dokumen, `customer_id`, `supplier_id`, `due_date`, dan sumber mutasi. Constraint unik mencakup nomor dokumen, idempotency key dalam lingkup operasi, serta referensi sumber mutasi untuk mencegah posting ganda.

### 12.5 Status objek

| Objek | Status |
|---|---|
| Draft transaksi | `draft`, `held`, `cancelled` |
| Penjualan | `posted`, `partially_returned`, `fully_returned`, `reversed` |
| Pembayaran invoice | `unpaid`, `partially_paid`, `paid` — dihitung dari alokasi aktif yang terverifikasi |
| Verifikasi pembayaran | `pending_verification`, `verified`, `rejected` |
| Penerimaan | `draft`, `pending_approval`, `posted`, `reversed` |
| Invoice pemasok | `draft`, `posted`, `reversed` |
| Retur dan adjustment | `draft`, `pending_approval`, `approved`, `posted`, `rejected`, `reversed` |
| Shift | `open`, `closing`, `closed` |
| Periode | `open`, `closed` |

---

## 13. Technical Constraints dan Technology Decisions

**Batas.** Bagian ini menjelaskan batasan produk dan keputusan teknologi yang memengaruhi perilaku yang dapat diuji. Desain arsitektur rinci, module boundary, dan ADR dibuat pada Fase 2 setelah PRD disetujui.

### 13.1 Stack final — keputusan Project Owner

| Lapisan | Teknologi | Status |
|---|---|---|
| Backend framework | Laravel (PHP) | **Approved (Owner)** |
| Arsitektur | Laravel Modular Monolith | **Approved (Owner)** |
| ORM | Laravel Eloquent untuk CRUD; Query Builder atau SQL untuk query kompleks | **Approved (Owner)** |
| Frontend | React + TypeScript | **Approved (Owner)** |
| Penghubung | Inertia.js | **Approved (Owner)** |
| Database | PostgreSQL | **Approved (Owner)** |
| Queue dan cache | Redis | **Approved (Owner)** |
| UI | Tailwind CSS + shadcn/ui | **Approved (Owner)** |
| Perhitungan uang | Decimal arithmetic; PostgreSQL NUMERIC; tidak ada floating point untuk nilai resmi | **Approved (Owner) + BR-COST-04/05** |

**Library PHP untuk decimal arithmetic.** Belum ditetapkan pada PRD. Kandidat: `brick/math` atau library decimal lain yang kompatibel dan tervalidasi. Pemilihan final adalah **keputusan teknis pada ADR**, bukan keputusan bisnis. Lihat OQ-07.

### 13.2 Larangan stack

- Backend **bukan** Laravel Rust.
- Backend utama **bukan** Go.
- Frontend utama **bukan** Next.js.
- Database **bukan** pengganti PostgreSQL.
- Arsitektur **bukan** microservices.

### 13.3 Pembagian tanggung jawab

| Lapisan | Tanggung jawab |
|---|---|
| Laravel | Pemilik seluruh business logic: harga efektif, diskon, HPP, saldo stok, limit kredit, approval, penomoran, retur, posting keuangan, otorisasi, audit |
| React | Presentation dan interaksi pengguna. Boleh memberi preview, bukan hasil resmi |
| Inertia.js | Penghubung Laravel dan React. Props dikirim dari controller Laravel |
| PostgreSQL | Sumber data transaksional |
| Redis | Queue dan cache |

Frontend **tidak** mengakses PostgreSQL langsung, tidak menghitung HPP resmi, dan tidak menjadi lapisan otorisasi final.

### 13.4 Authentication dan session

- Autentikasi dikelola Laravel dengan session server-side.
- Sesi dikirim melalui cookie `HttpOnly`, `Secure`, `SameSite=Lax`, `Path=/`.
- Rotasi sesi setelah login dan setelah perubahan hak sensitif.
- Logout dan penonaktifan pengguna mencabut sesi.
- Operasi mutasi dilindungi CSRF token Laravel.
- Password di-hash dengan algoritma adaptif. Pemilihan algoritma final (bcrypt atau Argon2id) adalah **keputusan teknis pada ADR**, dengan parameter yang diuji pada server target. Lihat OQ-08.

### 13.5 Routing dan kontrak

- Route ditangani Inertia untuk halaman, dan endpoint JSON untuk operasi yang membutuhkan pemrograman klien (POS scanner, polling status operasi, unduh ekspor).
- Endpoint operasi internal tidak wajib menjadi API publik. Klien adalah aplikasi Inertia sendiri.
- Error bisnis dikembalikan dengan kode konsisten: `INSUFFICIENT_STOCK`, `CREDIT_LIMIT_EXCEEDED`, `PRICE_CHANGED`, `LOCATION_LOCKED`, `PERIOD_CLOSED`, `IDEMPOTENCY_CONFLICT`.
- Nominal dan kuantitas desimal dikirim sebagai string desimal agar tidak kehilangan presisi.
- Gunakan HTTP 401 untuk sesi tidak sah, 403 untuk akses ditolak, 409 untuk konflik state atau stok, 422 untuk input bisnis tidak valid. Error internal tidak membocorkan SQL atau stack trace.

### 13.6 Transaction boundaries dan concurrency

Posting transaksi mengikuti urutan pada bagian 11.5. Laravel menjadi pemilik transaksi database. Seluruh query dalam satu posting memakai koneksi transaksi yang sama. Lock ordering konsisten: periode, shift, lokasi opname, pelanggan kredit, baris inventory. Retry deadlock terbatas dengan key yang sama. Redis lock bukan satu-satunya penjaga konsistensi uang dan stok.

### 13.7 Queue dan background processing

Redis dipakai sebagai backend queue. Job mencakup ekspor, cetak, notifikasi, dan pekerjaan nonkritis setelah commit. Job wajib idempotent. Worker gagal tidak membatalkan transaksi sah. Nama driver queue final dan mekanisme outbox adalah **keputusan teknis pada ADR** (OQ-09).

### 13.8 File storage

Lampiran disimpan pada object storage S3-compatible privat. File tidak dapat dieksekusi. Unduh melalui otorisasi atau URL yang dibatasi waktu. Validasi tipe dan ukuran dilakukan pada isi dan ekstensi.

### 13.9 Deployment

- Container untuk aplikasi Laravel (PHP-FPM), web server, queue worker, PostgreSQL, Redis.
- Lingkungan dev, staging, dan production terpisah.
- Secrets dikelola melalui konfigurasi deployment, tidak di repository dan tidak terekspos ke client.
- Akses database dibatasi pada jaringan aplikasi, bukan internet publik.
- Detail topologi (Nginx, PHP-FPM, Horizon, dan konfigurasi worker) ditetapkan pada SAD.

### 13.10 CI/CD dan testing

Pipeline minimum: lint PHP, static analysis, type check TypeScript, unit test backend, unit test frontend, integration test dengan PostgreSQL, build asset frontend, dan smoke test staging. Uji konkurensi untuk checkout dua terminal, timeout, dan duplicate request. Migrasi diuji pada salinan data staging dengan strategi perubahan schema kompatibel; backup tersedia sebelum migrasi produksi. Detail framework test ditetapkan pada ADR Testing Strategy.

### 13.11 Logging dan observability

Log terstruktur memuat request ID, durasi, error, dan sumber dokumen. Alert minimum sesuai NFR-OBS-002. Health check untuk proses dan dependency kritis. OpenTelemetry hanya jika kebutuhan terbukti (OQ-04).

### 13.12 Referensi teknis

- Laravel: https://laravel.com/docs
- Inertia.js: https://inertiajs.com/
- PostgreSQL NUMERIC: https://www.postgresql.org/docs/current/datatype-numeric.html
- React: https://react.dev/

Referensi digunakan untuk batas tanggung jawab dan perilaku library. Versi dependency tidak diasumsikan dari dokumen ini; versi stabil yang masih didukung dipilih saat inisialisasi dan di-pin.

---

## 14. Security dan Authorization Requirements

| Area | Requirement | Requirement ID |
|---|---|---|
| Authentication | Session server-side, cookie HttpOnly/Secure/SameSite=Lax, rotasi sesi, pencabutan sesi | FR-SEC-009, NFR-SEC-004 |
| Password | Algoritma hash adaptif dengan parameter teruji pada server | FR-SEC-002 |
| Rate limiting | Diterapkan pada endpoint autentikasi | FR-SEC-003 |
| CSRF | Aktif pada seluruh operasi mutasi | FR-SEC-006 |
| RBAC | Ditegakkan di backend pada setiap endpoint dan objek | FR-SEC-001, BR-SEC-01 |
| Location scoping | Ditegakkan di backend pada setiap endpoint dan objek | FR-SEC-002, BR-SEC-02 |
| Data masking | HPP tidak dikirim ke Kasir tanpa permission | FR-SEC-004 |
| Cache isolation | Data privat tidak masuk cache publik | FR-SEC-006 |
| Attachment security | Validasi tipe dan ukuran, nama acak, area non-executable, unduh berotorisasi | FR-SEC-007, FR-SEC-008 |
| Audit | Aksi sensitif tercatat, tidak dapat diedit pengguna operasional | FR-AUD-001, FR-AUD-002 |
| Secrets | Tidak di repository, tidak terekspos ke client | FR-SEC-007 |
| MFA | Diutamakan untuk Owner dan Finance bila layanan mendukung | FR-SEC-010 |
| Data pribadi | Dibatasi pada kebutuhan operasional; retensi dan akses disepakati pemilik usaha | OQ-12 |

---

## 15. Reporting Requirements

### 15.1 Definisi KPI

| KPI | Definisi produk |
|---|---|
| Penjualan bruto | Jumlah qty × harga sebelum diskon dan retur; tidak termasuk pajak titipan dan ongkir yang ditagih terpisah |
| Diskon | Total diskon baris dan invoice yang dialokasikan |
| Retur penjualan | Nilai penjualan bersih barang yang diretur, mengikuti nilai asal |
| Penjualan neto | Penjualan bruto − diskon − retur penjualan |
| HPP neto | HPP barang terjual − HPP yang dibalik atas retur + penyesuaian HPP periode |
| Laba kotor | Penjualan neto − HPP neto |
| Margin kotor | Laba kotor / penjualan neto × 100 persen; tampil tidak tersedia bila penyebut nol |
| Markup | (Harga jual − HPP) / HPP × 100 persen; tidak tersedia bila HPP nol |
| Biaya operasional | Biaya yang diakui pada periode, termasuk biaya belum dibayar yang sudah diposting |
| Laba operasional | Laba kotor + pendapatan operasional lain − biaya operasional ± penyesuaian operasional |
| Penerimaan pelanggan | Kas dan bank yang benar-benar diterima dari pelanggan **dan telah diverifikasi**; termasuk cicilan invoice lama |
| Kas masuk total | Seluruh penerimaan eksternal terverifikasi, ditampilkan per kategori; transfer internal dieliminasi pada total usaha |
| Kas keluar total | Seluruh pengeluaran eksternal termasuk pembelian, biaya, refund, dan kategori nonoperasional |
| Arus kas bersih | Kas masuk total − kas keluar total untuk lingkup akun yang dipilih |
| Saldo kas bank | Saldo awal + mutasi akun sampai tanggal akhir |
| Piutang pelanggan | Tagihan yang belum terselesaikan pada tanggal laporan, dihitung dari alokasi pembayaran **terverifikasi** |
| Utang dan kewajiban | Utang supplier, barang diterima belum ditagih, biaya belum dibayar, dan refund belum dibayar ditampilkan terpisah |
| Pembayaran menunggu verifikasi | Nilai pembayaran berstatus `pending_verification`, ditampilkan sebagai informasi terpisah — **bukan** bagian penerimaan kas atau pengurang piutang |
| Nilai persediaan | Nilai ledger stok per tanggal, termasuk karantina dengan pemisahan status |
| Stok rendah atau habis | Stok tersedia di bawah atau sama dengan minimum; habis dipisahkan saat nol |

**Kartu tambahan v1.2.** "Pembayaran Menunggu Verifikasi" ditambahkan agar pembayaran manual yang belum diverifikasi terlihat dan tidak dihitung sebagai kas.

### 15.2 Contoh penjualan kredit

Barang dijual Rp1.000.000 dengan HPP Rp700.000. Pelanggan membayar Rp400.000 dan sisanya tempo. Biaya periode Rp100.000 sudah diakui dan dibayar. Dengan asumsi tidak ada transaksi lain:

| KPI | Nilai |
|---|---|
| Penjualan neto | Rp1.000.000 |
| Laba kotor | Rp300.000 |
| Laba operasional | Rp200.000 |
| Penerimaan pelanggan | Rp400.000 |
| Piutang | Rp600.000 |
| Arus kas dari kejadian tersebut | Rp300.000 |

**Catatan v1.2.** Contoh ini berlaku bila pembayaran Rp400.000 telah **diverifikasi**. Jika pembayaran masih `pending_verification`, maka penerimaan pelanggan Rp0, piutang tetap Rp1.000.000, dan arus kas dari kejadian tersebut −Rp100.000, dengan Rp400.000 tampil pada kartu Pembayaran Menunggu Verifikasi.

### 15.3 Daftar laporan

| Laporan | Isi minimum |
|---|---|
| Penjualan detail dan rekap | Nomor, tanggal, pelanggan, kasir, SKU, satuan, qty, harga, diskon, total, HPP, margin, status |
| Barang masuk dan pembelian | Pemasok, referensi, qty, biaya perolehan, penerimaan, invoice, pembayaran |
| Kartu stok | Saldo awal, mutasi, dokumen sumber, qty, nilai, saldo akhir |
| Valuasi persediaan | SKU, lokasi, status, qty, HPP rata-rata, nilai pada tanggal laporan |
| Laba rugi operasional | Penjualan neto, HPP, laba kotor, biaya, penyesuaian, laba operasional |
| Kas bank | Saldo awal, penerimaan, pengeluaran, transfer, saldo akhir, rekonsiliasi |
| Piutang dan utang | Saldo awal, penambahan, pembayaran, kredit, saldo akhir, jatuh tempo, aging |
| Retur, pembalik, dan adjustment | Referensi, alasan, pembuat, penyetuju, nilai, qty, dampak |
| Shift kasir | Modal, penjualan per metode, uang tunai, kembalian, kas aktual, selisih, setoran |
| Produk | Stok minimum, top selling, slow moving, margin per SKU, histori harga |
| Audit | Pengguna, waktu, objek, aksi, perubahan, referensi approval |
| **Pembayaran manual** (baru) | Nominal, metode, akun, referensi, pemohon, status verifikasi, petugas verifikasi, waktu verifikasi |

### 15.4 Visual dan insight

Grafik penjualan dan laba harian, komposisi metode pembayaran, top produk berdasarkan qty dan laba, pelanggan terbesar, barang tanpa penjualan 30/60/90 hari, dan jatuh tempo terdekat. Setiap kartu dapat dibuka ke daftar pendukung dengan filter yang sama.

### 15.5 Report ID

| ID | Laporan |
|---|---|
| RPT-01 | Penjualan detail dan rekap |
| RPT-02 | Barang masuk dan pembelian |
| RPT-03 | Kartu stok |
| RPT-04 | Valuasi persediaan |
| RPT-05 | Laba rugi operasional |
| RPT-06 | Kas bank |
| RPT-07 | Piutang dan utang |
| RPT-08 | Retur, pembalik, dan adjustment |
| RPT-09 | Shift kasir |
| RPT-10 | Produk |
| RPT-11 | Audit |
| RPT-12 | Pembayaran manual dan status verifikasi |

---

## 16. Integration Requirements

### 16.1 Integrasi yang diizinkan

| ID | Integrasi | Tipe | Prioritas |
|---|---|---|---|
| INT-01 | Object storage S3-compatible untuk lampiran | Outbound, privat | Must P0 |
| INT-02 | Scanner barcode USB | Perangkat lokal, bertindak sebagai keyboard | Must P0 |
| INT-03 | Printer termal 58/80 mm | Perangkat lokal melalui cetak browser | Must P0 |
| INT-04 | SMTP email untuk notifikasi sistem | Outbound | Should |
| INT-05 | Redis untuk queue dan cache | Infrastructure | Must P0 |

### 16.2 Integrasi yang dilarang

| ID | Integrasi | Alasan |
|---|---|---|
| INT-X01 | Payment gateway | Keputusan Owner: pembayaran manual-only |
| INT-X02 | Payment processing | Sama |
| INT-X03 | Webhook pembayaran | Sama |
| INT-X04 | Callback pembayaran | Sama |
| INT-X05 | API credential payment provider | Sama |
| INT-X06 | Sinkronisasi status pembayaran otomatis | Sama |
| INT-X07 | Integrasi QRIS otomatis | Sama |
| INT-X08 | Integrasi transfer bank otomatis | Sama |
| INT-X09 | Marketplace integration | Out of scope P2 |
| INT-X10 | Integrasi akuntansi dan perpajakan | Out of scope P2 |

Sistem **tidak** menerima maupun memanggil endpoint pihak ketiga yang berkaitan dengan pemrosesan uang.

---

## 17. UAT Scenarios

| ID | Skenario | Hasil yang wajib | Requirement |
|---|---|---|---|
| U01 | Buat SKU atau barcode duplikat | Ditolak dengan pesan spesifik, data lama tetap | FR-MD-001, FR-MD-003 |
| U02 | Beli 10 DUS isi 120 PCS | Stok bertambah 1.200 PCS dan nilai perolehan sesuai dokumen | FR-PUR-001 |
| U03 | Jual 2 DUS dan 5 PCS | Stok berkurang 245 PCS; struk mempertahankan satuan jual | FR-POS-001 |
| U04 | Tier 11, 12, 59 dan 60 PCS | Harga memilih tepat pada masing-masing ambang | FR-PRC-002 |
| U05 | Pembelian 100 PCS biaya 1 juta lalu 50 PCS biaya 600 ribu | Nilai stok 1,6 juta dan biaya rata-rata sesuai contoh HPP | FR-COST-003 |
| U06 | Jual 30 PCS pada contoh HPP | HPP 320 ribu, stok 120 PCS bernilai 1,28 juta | FR-COST-004 |
| U07 | Dua kasir membeli sisa 1 PCS bersamaan | Tepat satu berhasil, lainnya gagal tanpa pembayaran atau mutasi parsial | FR-INT-004 |
| U08 | Klik checkout dua kali atau retry request sama | Satu penjualan dan satu rangkaian mutasi | FR-POS-009 |
| U09 | Timeout setelah commit | Pencarian request ID menemukan transaksi, retry tidak menambah stok keluar | FR-POS-010 |
| U10 | Jual tempo Rp1 juta dan terima Rp400 ribu **terverifikasi** | Piutang Rp600 ribu, penerimaan Rp400 ribu, penjualan Rp1 juta | FR-AR-001 |
| U11 | Dua transaksi kredit mendekati limit bersamaan | Exposure tidak melebihi limit tanpa approval | FR-SAL-007 |
| U12 | Retur 3 dari 10 PCS lalu mencoba retur 8 PCS | Retur kedua ditolak; maksimum tersisa 7 PCS | FR-RET-003 |
| U13 | Harga beli berubah setelah penjualan lalu retur | Retur memakai HPP penjualan asal, bukan biaya terbaru | FR-COST-008 |
| U14 | Retur barang rusak | Masuk karantina, tidak bisa dijual; write off menghasilkan beban sekali | FR-RET-005 |
| U15 | Retur penjualan sudah lunas | Terbentuk kewajiban refund atau kredit; kas berubah saat refund dibayar | FR-RET-006 |
| U16 | Invoice pemasok dikaitkan ke penerimaan | Stok tidak bertambah lagi dan kewajiban tidak ganda | FR-PUR-006, FR-PUR-010 |
| U17 | Pembayaran utang supplier | Kas dan utang turun, HPP penjualan tidak berubah | FR-AP-002, FR-AP-004 |
| U18 | Invoice berbeda biaya setelah stok terjual | Edit biasa ditolak; koreksi valuasi membagi dampak stok dan HPP secara terlacak | FR-PUR-011 |
| U19 | Opname lokasi terkunci | Semua mutasi lokasi ditolak hingga sesi selesai atau dibatalkan | FR-INV-008 |
| U20 | User kasir membuka API HPP atau ekspor laba | Akses ditolak dan nilai tidak bocor pada payload | FR-SEC-004 |
| U21 | Tutup shift dengan nontunai dan kembalian | Kas fisik sesuai rumus tanpa menghitung nontunai atau kembalian dua kali | FR-SHF-005 |
| U22 | Cetak gagal setelah transaksi sah | Bisa reprint, tidak membuat penjualan baru | FR-POS-011 |
| U23 | Biaya diakui bulan ini dibayar bulan depan | Laba bulan ini terpengaruh; kas bulan depan berubah tanpa beban ganda | FR-EXP-002 |
| U24 | Transfer kas internal | Akun asal tujuan berubah, total arus kas usaha tidak bertambah | FR-CASH-002 |
| U25 | Arsip produk berhistori | Transaksi lama tetap utuh, penjualan baru ditolak | FR-MD-010 |
| U26 | Ubah faktor satuan yang pernah dipakai | Ditolak; versi baru tidak mengubah histori | FR-MD-002, BR-INV-07 |
| U27 | Laporan pada tanggal sebelum pelunasan | Piutang historis tetap menampilkan saldo sebelum pelunasan | FR-AR-004 |
| U28 | Periode tertutup dikoreksi | Posting mundur ditolak; pembalik periode berjalan tertaut | FR-RET-013 |
| U29 | Impor memiliki satu baris invalid | Tidak ada batch parsial tanpa pemberitahuan; kesalahan per baris terlihat | FR-IMP-002 |
| U30 | Dashboard dan ekspor dengan filter sama | Total cocok dengan detail dan ledger sampai aturan pembulatan | FR-RPT-005 |
| U31 | Retur penuh transaksi dengan diskon invoice | Akumulasi nilai retur sama dengan nilai asal, tanpa sisa pembulatan | FR-RET-010 |
| U32 | Restore backup | Database, lampiran, akses, dan dokumen sumber pulih sesuai target uji | FR-OPS-002 |
| **U33** | **Pembayaran transfer manual sebelum verifikasi** | **Piutang tidak berkurang, invoice tidak lunas, kas tidak bertambah; pembayaran tampil sebagai pending** | **FR-PAY-003** |
| **U34** | **Verifikasi pembayaran oleh Finance** | **Status menjadi verified dengan petugas dan waktu; piutang berkurang sebesar alokasi** | **FR-PAY-004, FR-AR-001** |
| **U35** | **Pembayaran ditolak saat verifikasi** | **Status menjadi rejected; piutang tetap; alasan tercatat pada audit** | **FR-PAY-004** |
| **U36** | **QRIS manual dicatat sebagai metode pembayaran** | **QRIS tersedia di pilihan metode dan wajib verifikasi sebelum dianggap sah** | **FR-PAY-011** |
| **U37** | **Pembayaran supplier belum diverifikasi** | **Utang tidak berkurang dan kas bank tidak bertambah** | **FR-AP-003** |
| **U38** | **Split payment tunai + transfer** | **Satu transaksi, dua baris pembayaran, tunai verified dan transfer pending; total alokasi sama dengan tagihan** | **FR-PAY-006** |
| **U39** | **Akses endpoint pembayaran otomatis** | **Tidak ada endpoint webhook, callback, atau sinkronisasi pembayaran pada sistem** | **FR-PAY-010, INT-X01..X08** |

QA juga wajib mencakup: error server di tengah posting, race condition pembayaran, input jumlah besar, Unicode, nol di depan barcode, file upload berbahaya, batas tanggal WIB, stok nol, HPP nol bertanda barang gratis, transaksi lintas shift, approval yang berubah, ekspor tanpa izin, dan pembayaran tanpa verifikasi.

**Definisi selesai P0.** Seluruh requirement P0 memiliki bukti uji dan persetujuan user terkait, tidak ada defect kritis yang dapat menggandakan transaksi atau merusak stok serta uang, saldo pembukaan terverifikasi, backup teruji, serta SOP dan pelatihan tersedia.

---

## 18. Open Questions

Klasifikasi: **BLK** = Blocking, **NBL** = Non-blocking, **TEC** = Technical decision, **BIZ** = Business decision.

| ID | Question | Kategori | Dampak | Owner | Due Date | Status |
|---|---|---|---|---|---|---|
| OQ-01 | Berapa baseline operasional aktual (jumlah SKU, transaksi/hari, pengguna, terminal, lokasi)? Angka pada dokumen ini masih asumsi. | BLK / BIZ | Menentukan dimensi data uji dan target performa; tanpa ini NFR tidak dapat diukur | Project Owner | TBD | Open |
| OQ-02 | Bagaimana pembagian dampak koreksi valuasi ketika barang sudah terjual dan invoice berbeda biaya, bila `receipt_trace` belum tersedia? v1.1 menyebut ini blocker rilis. | BLK / BIZ+TEC | Menentukan kelayakan go live modul pembelian; FR-PUR-011 tidak dapat diuji tanpa ini | Owner + Finance | TBD | Open |
| OQ-03 | SLA ketersediaan yang harus disepakati. | NBL / BIZ | Menentukan arsitektur infrastruktur | Project Owner | TBD | Open |
| OQ-04 | Apakah distributed tracing (OpenTelemetry) dibutuhkan? | NBL / TEC | Menambah kompleksitas infrastruktur | Tech Lead | TBD | Open |
| OQ-05 | Nominal limit diskon, ambang approval, dan ambang selisih kas per role. | BLK / BIZ | FR-PRC-006, FR-PRC-007, FR-SHF-007 tidak dapat diuji tanpa angka | Project Owner | TBD | Open |
| OQ-06 | Tarif dan kebutuhan pajak; apakah ada komponen pajak yang menjadi bagian biaya perolehan. | BLK / BIZ | Menentukan FR-COST-002 dan perhitungan hpp | Finance | TBD | Open |
| OQ-07 | Library decimal PHP mana yang dipilih (`brick/math` atau alternatif). | NBL / TEC | Ditentukan pada ADR; tidak mengubah business rule | Tech Lead | TBD | Open |
| OQ-08 | Algoritma hash password final (bcrypt atau Argon2id) beserta parameter. | NBL / TEC | Ditentukan pada ADR | Tech Lead | TBD | Open |
| OQ-09 | Driver queue dan mekanisme outbox final. | NBL / TEC | Ditentukan pada ADR | Tech Lead | TBD | Open |
| OQ-10 | Apakah bukti transfer atau bukti pembayaran lainnya wajib diunggah sebagai lampiran? | BLK / BIZ | Menentukan FR-PAY-001 dan validasi verifikasi | Project Owner | TBD | Open |
| OQ-11 | Apakah pembayaran tunai boleh langsung berstatus terverifikasi oleh kasir, atau wajib diverifikasi pihak lain? | BLK / BIZ | Menentukan FR-PAY-002 dan alur operasional kasir | Project Owner | TBD | Open |
| OQ-12 | Kebijakan retensi dan akses data pribadi pelanggan. | NBL / BIZ | Menentukan modul audit dan retensi | Owner | TBD | Open |
| OQ-13 | Jenis grosir dan karakter barang (kemasan, timbang, batch, kedaluwarsa). Default rancangan: barang kemasan. | BLK / BIZ | Menentukan cakupan P0 vs P1 | Project Owner | TBD | Open |
| OQ-14 | Jumlah toko, gudang, dan kasir yang akan dilayani. | BLK / BIZ | Terkait OQ-01 | Project Owner | TBD | Open |
| OQ-15 | Batas nilai dan isi dokumen yang memerlukan approval berjenjang per role. | BLK / BIZ | Menentukan modul approval | Project Owner | TBD | Open |

---

## 19. Release Priorities

### 19.1 Ringkasan

| Release | MoSCoW | Isi | Gate |
|---|---|---|---|
| P0 — Rilis inti | Must + sebagian Should | Seluruh S-01 sampai S-18 | UAT P0 lengkap, backup teruji, saldo awal terverifikasi |
| P1 — Pengembangan operasional | Should | S-19 sampai S-27 | Bergantung pada kestabilan P0 |
| P2 — Lanjutan | Won't (saat ini) | S-28 sampai S-32 | Memerlukan keputusan ulang Owner |
| Out of scope permanen | — | S-33 dan INT-X01..X08 | Tidak dapat diaktifkan tanpa keputusan Owner baru |

### 19.2 Perubahan prioritas dari v1.1

| Item | v1.1 | v1.2 | Alasan |
|---|---|---|---|
| QRIS otomatis | P2 roadmap | Out of scope permanen | Keputusan Owner: tidak ada integrasi pembayaran otomatis |
| Payment gateway | Tidak eksplisit | Out of scope permanen (INT-X01) | Keputusan Owner |
| Payment status verification | Tidak dijelaskan rinci | FR-PAY-002 s/d FR-PAY-004, U33–U35 | Keputusan Owner: pembayaran manual wajib diverifikasi |
| Pembayaran Menunggu Verifikasi | Tidak ada | KPI dan laporan RPT-12 | Konsekuensi langsung dari keputusan Owner |

Tidak ada fitur yang berpindah dari P0 ke P1 atau sebaliknya tanpa alasan yang tercatat di atas.

### 19.3 Ketergantungan antarfitur

```mermaid
flowchart LR
    SEC[Auth + RBAC] --> MD[Master Data]
    MD --> INV[Inventory]
    MD --> PRC[Pricing]
    PRC --> POS[POS]
    INV --> COST[Costing]
    COST --> POS
    POS --> SAL[Sales]
    SAL --> PAY[Payment]
    PAY --> AR[Receivables]
    SAL --> RET[Returns]
    INV --> PUR[Purchasing]
    PUR --> AP[Payables]
    AP --> PAY
    PAY --> CASH[Cash]
    CASH --> SHF[Shift]
    SAL --> RPT[Reporting]
    CASH --> RPT
    AR --> RPT
    COST --> RPT
```

Catatan: Payment dan Receivables bergantung pada modul verifikasi. POS tidak dapat dianggap selesai sebelum alur verifikasi tersedia, karena FR-PAY-003 memengaruhi status pembayaran yang ditampilkan di POS.

---

## 20. Requirement ID Mapping v1.1 → v1.2

| ID v1.1 | Lokasi v1.1 | ID v1.2 | Catatan |
|---|---|---|---|
| MD01 | §6 | FR-MD-001 | Dipertahankan, substansi sama |
| MD02 | §6 | FR-MD-002 | Dipertahankan, substansi sama |
| MD03 | §6 | FR-MD-003 | Dipertahankan, substansi sama |
| MD04 | §6 | FR-MD-004 | Dipertahankan, substansi sama |
| MD05 | §6 | FR-MD-005 | Dipertahankan, substansi sama |
| MD06 | §6 | FR-MD-006 | Dipertahankan, substansi sama |
| MD07 | §6 | FR-MD-007 | Dipertahankan, substansi sama |
| MD08 | §6 | FR-MD-008 | Dipertahankan, substansi sama |
| MD09 | §6 | FR-IMP-001 s/d FR-IMP-003 | Dipecah menjadi tiga requirement perilaku |
| MD10 | §6 | FR-MD-009, FR-MD-010 | Dipecah menjadi dua requirement |
| PB01 | §8.1 | FR-PUR-001 | Dipertahankan |
| PB02 | §8.1 | FR-PUR-002 | Dipertahankan |
| PB03 | §8.1 | FR-PUR-003 | Dipertahankan |
| PB04 | §8.1 | FR-PUR-004 | Dipertahankan |
| PB05 | §8.1 | FR-PUR-005 | Dipertahankan |
| PB06 | §8.1 | FR-PUR-006 | Dipertahankan |
| PB07 | §8.1 | FR-PUR-007 | Dipertahankan |
| PB08 | §8.1 | FR-PUR-008 | Dipertahankan |
| PB09 | §8.1 | FR-PUR-009 | Dipertahankan |
| — | §8.2 | FR-PUR-010 | **Baru** — dipisahkan dari narasi §8.2 |
| — | §8.2 | FR-PUR-011 | **Baru** — dipisahkan dari narasi §8.2, status Blocker |
| — | §8.2 | FR-PUR-012 | **Baru** — PO P1 dipisahkan dari narasi |
| POS01 | §9.2 | FR-POS-001 | Dipertahankan |
| POS02 | §9.2 | FR-POS-002, FR-INV-006 | Dipecah ke dua requirement |
| POS03 | §9.2 | FR-POS-003 | Dipertahankan |
| POS04 | §9.2 | FR-POS-004 | Dipertahankan |
| POS05 | §9.2 | FR-POS-005 | Dipertahankan |
| POS06 | §9.2 | FR-POS-006 | Dipertahankan |
| POS07 | §9.2 | FR-POS-007 | **Diperketat** oleh FR-PAY-003 |
| POS08 | §9.2 | FR-POS-008 | Dipertahankan |
| POS09 | §9.2 | FR-POS-009 | Dipertahankan |
| POS10 | §9.2 | FR-POS-010 | Dipertahankan |
| POS11 | §9.2 | FR-POS-011 | Dipertahankan |
| POS12 | §9.2 | FR-POS-012 | Dipertahankan |
| — | §9.1, §9.2 | FR-POS-013 | **Baru** — draft tanpa efek keuangan + verifikasi tercatat |
| — | §9.1 | FR-POS-014 | **Baru** — split payment eksplisit |
| — | §19.4 | FR-POS-015 | **Baru** — POS butuh koneksi |
| U01–U32 | §21 | U01–U32 | Dipertahankan, sejumlah ditautkan ke FR |
| — | — | U33–U39 | **Baru** — skenario pembayaran manual |
| — | §10 | FR-AR-001 s/d FR-AR-005 | **Baru** — dinormalisasi dari narasi §10 |
| — | §8.2, §10 | FR-AP-001 s/d FR-AP-004 | **Baru** — dinormalisasi |
| — | §14.1–14.2 | FR-CASH-001 s/d FR-CASH-004, FR-EXP-001 s/d FR-EXP-005 | **Baru** — dinormalisasi |
| — | §12 | FR-INV-001 s/d FR-INV-016 | **Baru** — dinormalisasi |
| — | §11 | FR-COST-001 s/d FR-COST-014 | **Baru** — dinormalisasi |
| — | §7 | FR-PRC-001 s/d FR-PRC-011 | **Baru** — dinormalisasi |
| — | §17, §20.6 | FR-INT-001 s/d FR-INT-012 | **Baru** — dinormalisasi |
| — | §19.2, §20.3 | FR-SEC-001 s/d FR-SEC-010 | **Baru** — dinormalisasi |
| — | §4, §16 | FR-AUD-001 s/d FR-AUD-006 | **Baru** — dinormalisasi |
| — | §19.3, §19.4 | FR-OPS-001 s/d FR-OPS-006 | **Baru** — dinormalisasi |
| — | §14.3 | FR-SHF-001 s/d FR-SHF-011 | **Baru** — dinormalisasi |
| — | §15, §16 | FR-RPT-001 s/d FR-RPT-011 | **Baru** — dinormalisasi |
| — | **Keputusan Owner** | FR-PAY-001 s/d FR-PAY-013 | **Baru** — pembayaran manual |

**Tidak ada ID v1.1 yang hilang.** Requirement v1.1 yang berbentuk narasi panjang dinormalisasi menjadi ID terpisah dengan penomoran kontinu; tidak ada substansi yang dibuang tanpa jejak.

---

## 21. Glossary

| Istilah | Makna |
|---|---|
| SKU | Identitas unik produk |
| Satuan dasar | Unit untuk menyimpan saldo dan menghitung biaya |
| POS | Layar kasir untuk transaksi penjualan |
| HPP | Harga pokok barang yang diakui ketika barang terjual |
| Moving average | Biaya rata-rata persediaan yang diperbarui saat barang masuk bernilai |
| Perpetual | Valuasi diperbarui pada setiap mutasi, bukan pada akhir periode |
| Posting | Pengesahan dokumen yang menimbulkan mutasi resmi |
| Reversal | Dokumen pembalik atas dokumen sah |
| Piutang | Hak tagih kepada pelanggan |
| Utang | Kewajiban pembayaran kepada pemasok atau pihak terkait |
| Karantina | Persediaan yang belum boleh dijual |
| Idempotency | Permintaan yang diulang tetap menghasilkan satu efek bisnis |
| RPO | Batas kehilangan data yang ditargetkan saat pemulihan |
| RTO | Batas waktu pemulihan layanan yang ditargetkan |
| `pending_verification` | Status pembayaran manual yang belum diverifikasi; tidak dihitung sebagai penerimaan kas dan tidak mengurangi piutang |
| `verified` | Status pembayaran manual yang telah diverifikasi petugas berizin |
| QRIS manual | Pembayaran QRIS yang dilakukan di luar sistem dan diverifikasi manual |
| Modular monolith | Satu aplikasi deployable dengan batas modul internal yang jelas |
| Inertia.js | Mekanisme penghubung controller Laravel dan komponen React tanpa REST API publik penuh |
| Snapshot | Nilai yang dikunci pada saat transaksi dan tidak berubah oleh perubahan master berikutnya |
| Outbox | Mekanisme penulisan event ke database dalam transaksi yang sama, untuk diproses setelah commit |

---

## 22. Changelog

| Version | Date | Author | Changes | Approval Status |
|---|---|---|---|---|
| 1.0 | — | — | Versi awal (tidak tersedia sebagai dokumen terpisah) | Tidak diketahui |
| 1.1 | 2 Des 2026 | TBD | Baseline PRD dengan stack Next.js + Go, 668 baris, 26 bagian | Draft |
| 1.2 | 2 Des 2026 | TBD | Revisi stack ke Laravel PHP + React + Inertia.js + PostgreSQL + Redis; pembayaran manual-only; normalisasi requirement menjadi 130 FR; acceptance criteria Given/When/Then; 39 UAT; entity `payment_verification`; KPI Pembayaran Menunggu Verifikasi; 15 Open Questions | **Draft — belum disetujui** |

---

## 23. Approval Record

| Peran | Nama | Tanggal | Status | Catatan |
|---|---|---|---|---|
| Project Owner | TBD | TBD | **Belum disetujui** | Dokumen berstatus Draft |
| Finance reviewer | TBD | TBD | Belum ditinjau | Diperlukan untuk OQ-06 dan OQ-02 |
| Technical reviewer | TBD | TBD | Belum ditinjau | Diperlukan untuk OQ-04, OQ-07, OQ-08, OQ-09 |

**Status dokumen tidak boleh diubah menjadi Approved tanpa persetujuan tertulis Project Owner.**
