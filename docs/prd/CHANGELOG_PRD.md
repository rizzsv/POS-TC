# CHANGELOG PRD — Sistem Manajemen Stok dan Kasir Grosir

**Document ID:** PRD-STOK-CHANGELOG
**Version:** 1.0
**Status:** Draft — menunggu persetujuan Project Owner
**Last updated:** 2 Desember 2026
**Author:** TBD

Dokumen ini mencatat perubahan substansi antara PRD v1.1 dan PRD v1.2. Perubahan formatting tidak dicatat.

---

## 1. Ringkasan

| Item | v1.1 | v1.2 |
|---|---|---|
| Backend | Go (`net/http`, `pgx`, `sqlc`, `goose`) | Laravel PHP (Eloquent, Query Builder, PostgreSQL) |
| Frontend | Next.js App Router + React | React via Inertia.js |
| Kontrak FE–BE | REST API + OpenAPI + client generated | Inertia props + endpoint JSON terbatas |
| Pembayaran | P2 mencantumkan QRIS otomatis | Pembayaran manual-only, tanpa gateway |
| Status verifikasi pembayaran | Tidak dijelaskan | Wajib, dengan `pending_verification` / `verified` / `rejected` |
| Functional Requirement ber-ID | 32 (MD01–MD10, PB01–PB09, POS01–POS12) | 189 (FR-xxx-nnn) |
| Acceptance criteria | Naratif | Given/When/Then per FR |
| UAT scenario | 32 (U01–U32) | 39 (U01–U39) |
| Open Questions | 12 baris tabel keputusan discovery | 15 (OQ-01–OQ-15) dengan klasifikasi |
| KPI baru | — | Pembayaran Menunggu Verifikasi |
| Laporan baru | — | RPT-12 Pembayaran manual dan status verifikasi |
| Entitas baru | — | `payment_verification` |

---

## 2. Perubahan keputusan stack

### 2.1 Alasan perubahan

Project Owner menetapkan stack final: **Laravel PHP + React + TypeScript + Inertia.js + PostgreSQL + Redis + Laravel Modular Monolith**. Ini menggantikan keputusan v1.1 yang menetapkan Next.js + Go.

### 2.2 Bagian yang direvisi akibat stack

| Bagian v1.1 | Perubahan |
|---|---|
| Header §1 (versi) | Menyebut Next.js + Go → diganti di metadata v1.2 |
| §20 Tech stack | Seluruh tabel teknologi diganti |
| §20.2 Pembagian frontend/backend | Server/Client Components Next.js → tanggung jawab Laravel controller + React komponen |
| §20.3 Topologi dan autentikasi | Opaque session Go → session Laravel; CSRF diverifikasi Laravel |
| §20.4 Organisasi kode | `apps/web`, `services/api/cmd`, `internal`, `db/queries`, `sqlc` → struktur Laravel yang ditetapkan di SAD |
| §20.5 Kontrak REST API | Endpoint `/api/v1/...` → Inertia routes + endpoint JSON terbatas; kode error bisnis dipertahankan |
| §20.6 Posting atomik | Langkah "Go mengautentikasi" → "Laravel mengautentikasi" |
| §20.7 Deployment | Container web Next.js + API Go + worker → container Laravel (PHP-FPM) + web server + queue worker |
| §20.8 Referensi teknis | Referensi Next.js dan Go diganti Laravel, Inertia, PostgreSQL |
| §20.1 Presisi angka | `shopspring/decimal` Go → Laravel cast Eloquent + library decimal PHP (ADR) |

### 2.3 Library Go yang dihapus

| Library | Pengganti |
|---|---|
| `pgx` | PDO PostgreSQL / Laravel database layer |
| `sqlc` | Eloquent + Query Builder; SQL mentah bila diperlukan |
| `goose` | Laravel migrations |
| `shopspring/decimal` | Library decimal PHP (ADR) + PostgreSQL NUMERIC |
| `Asynq` | Laravel queue dengan Redis |
| `slog` | Laravel structured logging |
| `net/http` routing | Laravel router |
| Go testing | Framework test PHP (ADR) |

### 2.4 Library frontend yang diubah

| v1.1 | v1.2 | Alasan |
|---|---|---|
| TanStack Query | Tidak required; data datang via Inertia props | Inertia mengelola navigasi dan props server |
| Zustand untuk state POS | Dipertahankan **jika** state lokal memang butuh global state; ditetapkan di ADR | Bukan keputusan PRD |
| Recharts | Pertahankan sebagai kandidat; keputusan library chart ditetapkan di SAD | Bukan keputusan PRD |

---

## 3. Perubahan keputusan pembayaran

### 3.1 Keputusan

Seluruh pembayaran diproses di luar aplikasi dan dicatat manual. Sistem tidak memiliki payment gateway, payment processing, webhook, callback, atau sinkronisasi status otomatis.

### 3.2 Perubahan konkret

| Item | v1.1 | v1.2 |
|---|---|---|
| P2 roadmap | "QRIS otomatis" tercantum sebagai P2 | Tabel S-33: **Out of Scope permanen** |
| §9.2 catatan QRIS | "Integrasi QRIS otomatis P2 memerlukan callback terautentikasi…" | Dihapus dari roadmap; integrasi otomatis dilarang |
| §25 tabel keputusan | "Pembayaran digital: manual terverifikasi pada P0; otomatis melalui integrasi terpisah" | Menjadi keputusan final, bukan pilihan discovery |
| Status pembayaran | Tidak ada status verifikasi eksplisit | `pending_verification`, `verified`, `rejected` |
| Entitas | `payment` tanpa atribut verifikasi | `payment` + `payment_verification` (jejak audit transisi) |
| KPI dashboard | Tidak ada | Pembayaran Menunggu Verifikasi |
| Laporan | 11 laporan (v1.1 §16) | 12 laporan (tambah RPT-12) |
| UAT | Tidak ada skenario verifikasi | U33–U39 |

### 3.3 Requirement v1.1 yang diperketat

| ID v1.1 | ID v1.2 | Perubahan |
|---|---|---|
| POS07 "Nontunai manual" | FR-POS-007 | Ditambah: status belum terverifikasi tidak dianggap lunas, dan pembayaran pending tidak mengurangi piutang |
| §14.1 "Setiap pembayaran mencatat arah…" | FR-CASH-001 | Ditambah atribut status verifikasi, waktu verifikasi, petugas verifikasi |
| §10 "Saldo piutang = … − alokasi pembayaran" | FR-AR-001 | Diperjelas: alokasi pembayaran **terverifikasi** |
| §8.1 PB09 "Pembayaran parsial mengurangi utang" | FR-AP-002, FR-AP-003 | Diperjelas: pembayaran belum terverifikasi tidak mengurangi utang |
| §15 KPI "Penerimaan pelanggan" | §15.1 | Diperjelas: hanya yang telah diverifikasi |

---

## 4. Perubahan struktur requirement

### 4.1 Normalisasi

PRD v1.1 menggunakan narasi panjang pada §7, §10, §11, §12, §14, §15, §16, §17. Requirement di dalam narasi tersebut tidak memiliki ID. PRD v1.2 menormalisasi narasi menjadi FR ber-ID tanpa mengubah substansi.

| Domain | Jumlah FR v1.2 | Sumber v1.1 |
|---|---|---|
| MD | 10 | §6 tabel MD01–MD10 |
| PRC | 11 | §7 narasi + tabel tier |
| PUR | 12 | §8.1 tabel PB01–PB09 + §8.2 narasi |
| INV | 16 | §12 narasi + §12.1 opname + §12.2 transfer |
| COST | 14 | §11.1, §11.2, §11.3 |
| POS | 15 | §9.1 langkah + §9.2 tabel POS01–POS12 + §19.4 |
| SAL | 8 | §9, §10, §17 |
| RET | 13 | §13 tabel + narasi |
| PAY | 13 | **Keputusan Owner** + §10, §14.1 |
| AR | 5 | §10 |
| AP | 4 | §8.2, §10 |
| CASH | 4 | §14.1 |
| SHF | 11 | §14.3 + §17 |
| EXP | 5 | §14.2 |
| RPT | 11 | §15, §16 |
| INT | 12 | §17, §20.6 |
| SEC | 10 | §4, §19.2, §20.2, §20.3 |
| AUD | 6 | §4, §16 |
| IMP | 3 | §6 MD09 |
| OPS | 6 | §19.2, §19.3, §19.4 |
| **Total** | **189** | |

### 4.2 Requirement v1.1 yang dipecah

| ID v1.1 | Dipecah menjadi | Alasan |
|---|---|---|
| MD09 | FR-IMP-001, FR-IMP-002, FR-IMP-003 | Satu baris memuat tiga perilaku: template/preview/validasi, atomic batch, error per baris |
| MD10 | FR-MD-009, FR-MD-010 | Satu baris memuat hapus vs arsip, dan perilaku retur produk arsip |
| POS02 | FR-POS-002, FR-INV-006 | Peringatan sebelum checkout vs penolakan stok negatif saat posting adalah dua perilaku berbeda |

### 4.3 Requirement baru (tidak ada di v1.1)

Semua ID baru tercatat pada §20 PRD v1.2 dengan sumbernya. Tidak ada requirement baru yang berasal dari fitur umum software sejenis. Requirement baru dikelompokkan menjadi dua asal:

1. **Normalisasi narasi v1.1** — perilaku sudah tertulis di v1.1 tetapi tidak ber-ID.
2. **Keputusan Owner** — FR-PAY-001 s/d FR-PAY-013 dan perubahan terkait.

### 4.4 Verifikasi tidak ada ID v1.1 yang hilang

Seluruh 32 ID v1.1 (MD01–MD10, PB01–PB09, POS01–POS12) tertelusuri ke FR v1.2 pada tabel §20. Tidak ada yang dibuang tanpa jejak.

---

## 5. Acceptance criteria

### 5.1 Kondisi v1.1

v1.1 memiliki 32 skenario UAT (U01–U32) dan definisi hasil yang wajib, tetapi tidak memiliki acceptance criteria per requirement. Sebagian besar requirement hanya berisi deskripsi.

### 5.2 Kondisi v1.2

- 189 dari 189 FR memiliki acceptance criteria berformat Given/When/Then.
- Total 184 blok Given, 212 When, 260 Then.
- Kategori yang dipakai: happy path, validation failure, permission failure, boundary, concurrency, idempotency, rollback.
- Kategori hanya diterapkan pada requirement yang relevan, tidak dipaksakan.

### 5.3 Acceptance criteria yang ditambahkan untuk keputusan pembayaran

| FR | Acceptance criteria inti |
|---|---|
| FR-PAY-003 | Pembayaran pending tidak mengurangi piutang, tidak melunasi invoice, tidak menambah kas |
| FR-PAY-004 | Verifikasi merekam petugas dan waktu; penolakan merekam alasan; Kasir tidak dapat memverifikasi |
| FR-PAY-010 | Tidak ada route webhook, callback, atau sinkronisasi; URL callback mengembalikan 404 |
| FR-PAY-011 | QRIS manual tersedia dan berstatus pending sampai diverifikasi |

### 5.4 Acceptance criteria bertanda NOT VERIFIED

Acceptance criteria berikut ditulis lengkap tetapi **tidak dapat dinyatakan PASS** sampai keputusan bisnis tersedia:

| FR | Alasan | Blocker |
|---|---|---|
| FR-PUR-011 | Pembagian dampak koreksi valuasi belum diputuskan | OQ-02 |
| FR-COST-002 | Komponen pajak dalam biaya perolehan bergantung tarif | OQ-06 |
| FR-SHF-007 | Ambang approval selisih kas belum ditetapkan | OQ-05 |
| FR-SEC-010 | Ketersediaan layanan MFA bergantung infrastruktur | OQ-04/infra |
| FR-PRC-006, FR-PRC-007 | Batas diskon dan approval belum ditetapkan | OQ-05 |
| FR-PAY-002 | Apakah tunai boleh langsung verified oleh kasir | OQ-11 |
| FR-PAY-001 | Kewajiban lampiran bukti pembayaran belum diputuskan | OQ-10 |

---

## 6. Perubahan kode status dan enum

| Objek | v1.1 | v1.2 |
|---|---|---|
| Verifikasi pembayaran | Tidak ada | `pending_verification`, `verified`, `rejected` |
| Pembayaran invoice | `unpaid`, `partially_paid`, `paid` | Sama, tetapi dihitung dari alokasi aktif **terverifikasi** |
| Penjualan | `posted`, `partially_returned`, `fully_returned`, `reversed` | Dipertahankan |
| Retur | `draft`, `pending_approval`, `approved`, `posted`, `rejected`, `reversed` | Dipertahankan |
| Shift | `open`, `closing`, `closed` | Dipertahankan |
| Periode | `open`, `closed` | Dipertahankan |

---

## 7. Perubahan prioritas

| Item | v1.1 | v1.2 | Alasan |
|---|---|---|---|
| QRIS otomatis | P2 roadmap | Out of scope permanen | Keputusan Owner |
| Payment gateway | Tidak disebut eksplisit | Out of scope permanen | Keputusan Owner |
| Verifikasi pembayaran manual | Tidak ada | Must / P0 | Keputusan Owner |
| Pembayaran Menunggu Verifikasi (KPI + laporan) | Tidak ada | Must / P0 | Konsekuensi keputusan Owner |

Tidak ada fitur yang berpindah P0 ↔ P1 ↔ P2 tanpa alasan tercatat.

---

## 8. Open Questions

### 8.1 Masih terbuka dari v1.1

Tabel "Keputusan yang perlu dikonfirmasi saat discovery" v1.1 §25 berisi 12 baris. Seluruhnya dipetakan ke OQ v1.2:

| Pertanyaan v1.1 §25 | OQ v1.2 |
|---|---|
| Jenis grosir dan karakter barang | OQ-13 |
| Jumlah toko, gudang, kasir, transaksi | OQ-01, OQ-14 |
| Penjualan dan harga | Tidak terbuka — sudah ditetapkan baseline v1.1 |
| Penyerahan barang | Tidak terbuka — sudah ditetapkan baseline v1.1 |
| Metode HPP | Tidak terbuka — MWA ditetapkan |
| Kondisi invoice pemasok terlambat | OQ-02 |
| Pajak dan biaya tambahan | OQ-06 |
| Limit kredit, diskon, approval | OQ-05, OQ-15 |
| Pembayaran digital | **Ditutup** oleh keputusan Owner: manual-only |
| Perangkat | Tidak terbuka — ditetapkan NFR-COMP |
| Persediaan saat opname | Tidak terbuka — lock lokasi ditetapkan |
| Pemeliharaan data dan retensi | OQ-12 |

### 8.2 Open Question baru pada v1.2

| OQ | Asal | Kategori |
|---|---|---|
| OQ-03 SLA ketersediaan | v1.1 §19.1 menyebut "perlu disepakati", belum disepakati | Non-blocking |
| OQ-04 OpenTelemetry | v1.1 §20 tech stack menyebut "jika dibutuhkan" | Non-blocking |
| OQ-07 Library decimal PHP | Konsekuensi perubahan stack | Non-blocking |
| OQ-08 Algoritma hash password | Konsekuensi perubahan stack | Non-blocking |
| OQ-09 Driver queue dan outbox | Konsekuensi perubahan stack | Non-blocking |
| OQ-10 Lampiran bukti pembayaran | Konsekuensi keputusan pembayaran manual | Blocking |
| OQ-11 Tunai langsung verified | Konsekuensi keputusan pembayaran manual | Blocking |

### 8.3 Open Question yang ditutup

| Item | Diputuskan menjadi |
|---|---|
| Pembayaran digital otomatis | Tidak ada integrasi; manual-only |
| QRIS otomatis P2 | Out of scope permanen |
| Payment gateway | Dilarang |
| Status pembayaran belum terverifikasi | Tidak dianggap lunas, tidak mengurangi piutang, tidak dihitung sebagai kas |

---

## 9. Ringkasan dampak bisnis

| Area | Dampak |
|---|---|
| Operasional kasir | Wajib mencatat pembayaran nontunai dengan referensi; pembayaran tampil pending sampai diverifikasi |
| Finance | Wajib memverifikasi pembayaran nontunai, transfer, dan QRIS manual |
| Dashboard | KPI baru Pembayaran Menunggu Verifikasi; angka kas lebih konservatif |
| Laporan | Laporan RPT-12 baru; aging dan piutang lebih akurat karena hanya memakai alokasi terverifikasi |
| Approval | Alur verifikasi pembayaran menjadi bagian dari kontrol internal |
| Audit | Setiap verifikasi dan penolakan tercatat permanen |
| Integrasi | Tidak ada ketergantungan pada provider pembayaran luar |

---

## 10. Changelog versi

| Version | Date | Author | Changes | Approval Status |
|---|---|---|---|---|
| 1.0 | 2 Des 2026 | TBD | Dokumen changelog v1.1 → v1.2 dibuat | Draft |
