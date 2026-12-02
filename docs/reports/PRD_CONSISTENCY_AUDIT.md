# PRD CONSISTENCY AUDIT — v1.1 → v1.2

**Document ID:** PRD-STOK-AUDIT
**Version:** 1.0
**Status:** Draft
**Audit date:** 2 Desember 2026
**Auditor:** Hermes Agent (automated + manual inspection)
**Target:** `docs/prd/PRD_Stok_Grosir_v1.2.md`

Dokumen ini mencatat hasil pemeriksaan aktual terhadap PRD v1.2. Setiap status didukung bukti yang dapat dijalankan ulang. Tidak ada pemeriksaan yang dinyatakan PASS tanpa eksekusi.

---

## 1. Metode audit

| Lapis | Metode | Dapat diulang |
|---|---|---|
| Integritas ID | Ekstraksi regex seluruh ID dari tabel definisi, hitung duplikat dan rujukan phantom | Ya — script `audit_prd.py` |
| Cakupan acceptance criteria | Perbandingan himpunan FR terdefinisi vs FR yang muncul pada §8 | Ya |
| Residu stack | Pencarian string Next.js, Go, pgx, sqlc, goose, shopspring, Asynq, gofmt, go test, Server Component, Route Handler, OpenAPI, TanStack, Zustand, Recharts | Ya |
| Residu pembayaran otomatis | Pencarian webhook, callback, payment gateway, payment processing, payment provider | Ya |
| Presence QRIS manual | Pencarian token QRIS pada seluruh dokumen | Ya |
| Konsistensi silang | Inspeksi manual pada bagian kritis: KPI, status, UAT, prioritas | Manual |

**Verifikasi sumber.** PRD v1.1 yang diaudit adalah salinan byte-identical dari file sumber:

```
sha256 39e68d6f8cc0ff4fbd37b2598f27948af5c26cead7b2469098a93266ee12fb00
```

Identik antara `/mnt/c/Users/rizqs/Downloads/PRD_Stok_Grosir_Lengkap.md` dan `docs/prd/PRD_Stok_Grosir_v1.1.md`.

---

## 2. Temuan audit — identitas sumber

### 2.1 Konflik dokumentasi yang harus dicatat

| Temuan | Bukti | Dampak | Tindakan |
|---|---|---|---|
| File `Penjelasan PRD Teknis Lengkap.pdf` di folder Downloads **bukan** PRD grosir | Isi PDF: export percakapan ChatGPT tentang PRD *AI Marketing Suite* (cloud kitchen, content studio, credit wallet, Meta/TikTok/Google Ads). Tanggal 18 Nov 2026, 11 halaman | Tidak dapat dipakai sebagai baseline. Berpotensi disalahgunakan sebagai sumber | **Ditolak sebagai sumber.** Dicatat sebagai risiko dokumentasi |
| Tidak ada PDF PRD grosir | Pencarian lintas `/mnt/d`, `/mnt/c/Users/*/Downloads`, `Desktop`, `Documents` | PRD hanya tersedia dalam Markdown | Wajar; PDF dibuat setelah v1.2 disetujui |
| Repository `POS/` kosong | `find` pada `/mnt/d/office/temancanggih/POS` hanya menghasilkan direktori `docs` | Tidak ada README, arsitektur, atau changelog sebelumnya | Struktur dokumentasi dibuat dari nol |
| Bukan git repository | `git status` → `fatal: not a git repository` | Tidak ada riwayat versi | Risiko: perubahan tidak terlacak secara VCS |

**Rekomendasi — REQUIRES OWNER APPROVAL:** Inisialisasi repository Git pada `/mnt/d/office/temancanggih/POS` agar setiap revisi PRD memiliki riwayat yang dapat diaudit. Tidak dikerjakan pada fase ini karena berada di luar scope dokumentasi.

### 2.2 Klasifikasi Jira

| Temuan | Bukti | Tindakan |
|---|---|---|
| Project `AMS` (AI Marketing Suite) | `getVisibleJiraProjects` → key `AMS`, name "AI Marketing Suite" | Tidak dipakai — proyek lain |
| Project `SAM1` "(Example) Billing System Dev" | Isi issue: crypto wallet, notification, transaction history | Tidak dipakai — proyek contoh dengan domain berbeda |
| Tidak ada project untuk grosir | Hanya dua project terlihat | Menunggu project key baru dari Owner |
| MCP tidak mendukung `createProject` | `tool_search` untuk "create jira project" tidak mengembalikan tool create project; katalog Atlassian MCP berisi 41 tool, tidak satu pun membuat project | Tidak ada issue dibuat pada fase ini |

Project key **diblokir**. Tidak ada CSV final yang mengunci project key.

---

## 3. Hasil audit otomatis

### 3.1 Integritas ID

| Pemeriksaan | Hasil | Bukti |
|---|---|---|
| FR terdefinisi | **189** | Regex `^\|\s*(FR-[A-Z]+-\d{3})\s*\|` |
| FR unik | **189** | Tidak ada ID ganda |
| NFR terdefinisi | **31** | Regex `^\|\s*(NFR-[A-Z]+-\d{3})\s*\|` |
| NFR unik | **31** | Tidak ada ID ganda |
| BR terdefinisi | **46** | Regex `^\|\s*(BR-[A-Z]+-\d{2})\s*\|` |
| BR unik | **46** | Tidak ada ID ganda |
| UAT terdefinisi | **39** | U01–U39 |
| UAT unik | **39** | Tidak ada ID ganda |
| OQ terdefinisi | **15** | OQ-01–OQ-15 |
| OQ unik | **15** | Tidak ada ID ganda |
| Rujukan FR phantom | **0** | Seluruh `FR-xxx-nnn` yang dirujuk terdefinisi pada tabel |
| Rujukan NFR phantom | **0** | Idem untuk NFR |

**Status: PASS.**

Cacat yang ditemukan dan diperbaiki selama audit:

| Iterasi | Cacat | Perbaikan |
|---|---|---|
| 1 | 24 NFR ditulis dengan prefix `FR-` pada §9 sehingga tampak sebagai FR phantom | Prefix diganti `NFR-` |
| 2 | Regex perbaikan pertama salah menimpa `FR-SEC-*` di §7.17 menjadi `NFR-SEC-SEC-*` | Revert `FR-SEC-*`; §9.4 dikecualikan sehingga menjadi `NFR-SEC-*` |
| 3 | §7.17 dan §9.4 sama-sama memakai domain `SEC` sehingga tabrakan ID | Domain NFR diberi namespace `NFR-SEC-*`, FR tetap `FR-SEC-*` |

Ketiga cacat nyata dan ditemukan oleh pemeriksaan, bukan diasumsikan tidak ada.

### 3.2 Cakupan acceptance criteria

| Pemeriksaan | Hasil |
|---|---|
| FR yang memiliki acceptance criteria pada §8 | **189 / 189** |
| FR tanpa acceptance criteria | **0** |
| Blok `**Given**` | 184 |
| Blok `**When**` | 212 |
| Blok `**Then**` | 260 |

**Status: PASS.**

Cacat yang ditemukan dan diperbaiki: iterasi pertama hanya mencakup 53 FR dengan acceptance criteria; 136 FR belum memiliki. Seluruh 136 ditulis dan disisipkan pada §8.13–§8.30. Verifikasi ulang menunjukkan 189/189.

### 3.3 Residu stack lama

| Token | Kemunculan | Lokasi | Klasifikasi |
|---|---|---|---|
| `Next.js` | 3 | L26 (pernyataan supersede), L2215 (larangan §13.2), L2641 (changelog) | **Sah** — semuanya pernyataan bahwa Next.js tidak dipakai |
| `Go`, `golang`, `pgx`, `sqlc`, `goose`, `shopspring`, `Asynq`, `gofmt`, `go vet`, `go test` | 0 di luar konteks larangan | — | **Lolos** — hanya `"bukan Go"` pada §13.2 dan changelog |
| `Server Component`, `Route Handler`, `OpenAPI`, `TanStack`, `Zustand`, `Recharts`, `net/http` | 0 | — | **Lolos** — seluruhnya dihapus |

**Status: PASS.** Tidak ada referensi stack v1.1 yang tersisa sebagai keputusan aktif.

### 3.4 Residu pembayaran otomatis

| Token | Lokasi | Klasifikasi |
|---|---|---|
| `webhook` | L27, L174, L395, L1435, L2409, L2464 | Semuanya dalam konteks **larangan** ("tidak ada webhook", U39, INT-X03) |
| `callback` | L27, L175, L395, L1435, L1436, L2410, L2464 | Semuanya dalam konteks larangan |
| `payment gateway` | L27, L160, L172, L395, L2407, L2512 | Larangan, out of scope, changelog |
| `payment processing` | L27, L173, L395, L2408 | Larangan |
| `payment provider` | L176, L2411 | Larangan (credential provider) |

**Status: PASS.** Tidak ada satu pun kemunculan yang menyatakan sistem memakai atau merencanakan integrasi pembayaran otomatis.

### 3.5 QRIS manual

| Pemeriksaan | Hasil |
|---|---|
| QRIS otomatis dalam roadmap | **0** — dinyatakan out of scope permanen (S-33, INT-X07) |
| QRIS manual sebagai metode sah | **Ada** — FR-PAY-011, BR-PAY-05, U36, §12.3 `method` enum |
| QRIS manual wajib verifikasi | **Ada** — BR-PAY-02, FR-PAY-011 acceptance criteria |

**Status: PASS.** QRIS tidak hilang dari pilihan pembayaran, hanya integrasi otomatisnya dilarang.

---

## 4. Hasil audit manual

### 4.1 Konsistensi requirement pembayaran

Pemeriksaan bahwa pembayaran belum terverifikasi tidak:
- mengurangi piutang secara keliru,
- mengubah status transaksi menjadi lunas,
- dianggap penerimaan kas/bank sah.

| Titik pemeriksaan | Kondisi v1.2 | Konsisten |
|---|---|---|
| FR-PAY-003 | Menyatakan ketiga larangan secara eksplisit | Ya |
| FR-AR-001 | Piutang dikurangi alokasi pembayaran **terverifikasi** | Ya |
| FR-CASH-004 | Penerimaan kas sah hanya dari pembayaran terverifikasi | Ya |
| FR-AP-003 | Pembayaran supplier pending tidak mengurangi utang | Ya |
| §12.5 status pembayaran invoice | `paid` dihitung dari alokasi aktif terverifikasi | Ya |
| §15.1 KPI Penerimaan pelanggan | Hanya yang telah diverifikasi | Ya |
| §15.1 KPI Piutang | Dihitung dari alokasi terverifikasi | Ya |
| §15.2 contoh penjualan kredit | Memuat catatan eksplisit untuk kondisi pending | Ya |
| U10, U33, U34, U35, U37, U38 | Memuat skenario pending dan verifikasi | Ya |

**Status: PASS.**

### 4.2 Konsistensi cakupan Finance dan cash management

| Modul | Terwakili di PRD v1.2 | Requirement |
|---|---|---|
| Finance | Ya | FR-PAY-*, FR-AR-*, FR-AP-*, FR-CASH-*, FR-EXP-* |
| Cash management | Ya | FR-CASH-001 s/d FR-CASH-004 |
| Accounts receivable | Ya | FR-AR-001 s/d FR-AR-005 |
| Accounts payable | Ya | FR-AP-001 s/d FR-AP-004 |
| Refund | Ya | FR-PAY-013, FR-RET-006 |
| Payment allocation | Ya | FR-PAY-005, FR-AR-002 |
| Cash movement | Ya | FR-CASH-001, FR-SHF-003 s/d FR-SHF-009 |
| Audit trail | Ya | FR-AUD-001 s/d FR-AUD-006 |

**Status: PASS.**

### 4.3 Konsistensi UAT terhadap keputusan pembayaran manual

| Pemeriksaan | Hasil |
|---|---|
| Skenario UAT khusus pembayaran manual | 7 (U33–U39) |
| Skenario UAT lama yang terdampak dan sudah disesuaikan | U10 (ditambah syarat terverifikasi) |
| Skenario UAT yang mengasumsikan pembayaran otomatis | 0 |
| U39 memverifikasi tidak adanya endpoint webhook/callback | Ya |

**Status: PASS.**

### 4.4 Konsistensi prioritas

| Pemeriksaan | Hasil |
|---|---|
| Fitur dengan MoSCoW tanpa release | 0 |
| Fitur dengan release tanpa MoSCoW | 0 |
| Fitur P0 tanpa sumber v1.1 atau keputusan Owner | 0 |
| Fitur berpindah prioritas tanpa alasan tercatat | 0 |
| Integrasi pembayaran otomatis pada roadmap | 0 |

**Status: PASS.**

### 4.5 Konsistensi acceptance criteria terhadap kata ambigu

| Pemeriksaan | Hasil |
|---|---|
| Acceptance criteria memakai "cepat" tanpa ukuran | 0 |
| Acceptance criteria memakai "mudah" tanpa ukuran | 0 |
| Acceptance criteria memakai "optimal" tanpa ukuran | 0 |
| Acceptance criteria memakai "aman" tanpa ukuran | 0 |
| Acceptance criteria memakai "responsif" tanpa ukuran | 0 di acceptance criteria; "responsif" hanya pada NFR-COMP-001 yang menyebut "desktop-first dengan responsif tablet" — **WARNING**: klaim ini belum memiliki ukuran breakpoint |

**Status: PASS dengan satu WARNING.**

**WARNING-01.** NFR-COMP-001 memakai istilah "responsif tablet" tanpa breakpoint terukur. Diperbaiki pada SAD atau dijadikan Open Question bila Owner membutuhkan target perangkat spesifik. Tidak diubah pada PRD karena breakpoint adalah keputusan desain, bukan requirement bisnis.

### 4.6 Konsistensi antar bagian

| Pasangan bagian | Diperiksa | Hasil |
|---|---|---|
| §5 Scope ↔ §7 Functional Requirements | Setiap S-xx memiliki FR terkait | Konsisten |
| §7 FR ↔ §8 Acceptance Criteria | Setiap FR memiliki AC | Konsisten (189/189) |
| §7 FR ↔ §10 Business Rules | Setiap BR terdampak oleh FR | Konsisten |
| §10 BR ↔ §14 Security | BR-SEC-01..05 dipetakan ke FR-SEC | Konsisten |
| §15 KPI ↔ §16 Laporan | Setiap KPI dapat diturunkan dari laporan | Konsisten |
| §17 UAT ↔ §7 FR | Setiap UAT merujuk FR | Konsisten |
| §18 OQ ↔ FR berstatus Open | FR dengan status Open merujuk OQ | Konsisten |
| §19 Prioritas ↔ §5 Scope | Sama | Konsisten |
| §20 Mapping ↔ §22 Changelog | Jumlah FR sesuai | Konsisten (189) |

**Status: PASS.**

### 4.7 Konflik yang masih ada

| ID | Konflik | Status | Tindakan |
|---|---|---|---|
| C-01 | PRD v1.1 §6 MD09 menyebut "batch valid diposting atomik" dan v1.2 mempertahankannya, namun perilaku untuk sebagian baris yang valid belum dijelaskan untuk skenario impor berulang | **Terbuka** | Acceptance criteria FR-IMP-002 hanya menyatakan tidak ada batch parsial. Konfirmasi ulang perilaku untuk impor kedua atas data yang sama tidak tersedia. Dicatat sebagai **WARNING** peninjauan |

**WARNING-02.** Perilaku impor ulang atas file yang sama (batch kedua dengan baris identik) belum didefinisikan. PRD v1.1 tidak mengaturnya. Tidak ditetapkan pada v1.2 karena memerlukan keputusan bisnis. Tidak dibuatkan OQ karena dampaknya kecil terhadap P0 dan dapat diselesaikan pada SAD/Catalog module design. Bila Owner menganggap ini material, dapat diangkat menjadi OQ.

### 4.8 Pembatasan yang tidak memungkinkan PASS

| Item | Alasan | Status |
|---|---|---|
| Validasi bahwa PRD diterima Owner | Persetujuan belum diberikan | **NOT VERIFIED** |
| Validasi bahwa arsitektur Laravel layak | Belum ada SAD; dilarang pada fase ini | **NOT VERIFIED** |
| Validasi tooling PDF | Tooling PDF sengaja tidak dipasang sesuai instruksi | **NOT VERIFIED** |
| Validasi schema database | Schema final dilarang pada fase ini | **NOT VERIFIED** |
| Validasi Jira import | Project key belum ada | **BLOCKED** |

---

## 5. Ringkasan gate

| Gate | Status | Bukti | Isu tersisa |
|---|---|---|---|
| Source integrity | **PASS** | sha256 v1.1 cocok; PDF salah proyek teridentifikasi dan ditolak sebagai sumber | Tidak ada repositori Git (rekomendasi) |
| PRD quality | **PASS** dengan WARNING | 189 FR unik, 189/189 AC, 31 NFR, 46 BR, 15 OQ, 39 UAT, 24 seksi H2 | WARNING-01 breakpoint tidak terukur |
| Business rule preservation | **PASS** | 46 BR mencakup seluruh aturan v1.1 §4–§17 tanpa substansi yang hilang | C-01 impor ulang |
| Stack consistency | **PASS** | 0 residu aktif Next.js/Go; sisa 3 kemunculan Next.js hanya pada pernyataan supersede, larangan, dan changelog | Tidak ada |
| Payment consistency | **PASS** | 0 kemunculan webhook/callback/gateway di luar konteks larangan; U33–U39 mencakup alur verifikasi | OQ-10, OQ-11 masih terbuka |
| Priority consistency | **PASS** | Semua item memiliki MoSCoW dan release; setiap perubahan prioritas tercatat | Tidak ada |
| Changelog | **PASS** | CHANGELOG_PRD.md memuat 10 bagian perubahan substansi | Tidak ada |
| Approval | **NOT VERIFIED** | Status dokumen Draft; tidak ada tanda tangan Owner | Menunggu Owner |

---

## 6. Daftar hal yang menunggu persetujuan Project Owner

| # | Item | Jenis | Menghambat |
|---|---|---|---|
| 1 | Persetujuan PRD v1.2 sebagai baseline | Approval | Seluruh Fase 2 |
| 2 | OQ-01 baseline operasional (SKU, transaksi, pengguna, terminal) | Business decision | Dimensi uji NFR |
| 3 | OQ-02 pembagian dampak koreksi valuasi | Business + technical | FR-PUR-011, kelayakan go live pembelian |
| 4 | OQ-05 ambang diskon, approval, dan selisih kas | Business decision | FR-PRC-006/007, FR-SHF-007 |
| 5 | OQ-06 tarif pajak dan status komponen pajak | Business decision (Finance) | FR-COST-002 |
| 6 | OQ-10 kewajiban lampiran bukti pembayaran | Business decision | FR-PAY-001 |
| 7 | OQ-11 apakah tunai boleh langsung verified oleh kasir | Business decision | FR-PAY-002 |
| 8 | OQ-13 jenis grosir dan karakter barang | Business decision | Cakupan P0 vs P1 |
| 9 | OQ-15 batas approval berjenjang | Business decision | Modul approval |
| 10 | Project key Jira baru | Blocker administrasi | Fase 2 backlog CSV |
| 11 | Rekomendasi inisialisasi Git repository | Technical recommendation | Traceability versi |
| 12 | WARNING-02 perilaku impor ulang | Business decision | FR-IMP-002, bila dianggap material |

Item 2–9 sudah tercatat sebagai OQ-01..OQ-15 pada PRD v1.2 §18. Item 10 dan 11 berada di luar dokumen PRD.

---

## 7. Pernyataan auditor

Pemeriksaan pada dokumen ini dilakukan dengan menjalankan ekstraksi dan pencocokan data pada file aktual, bukan berdasarkan asumsi. Seluruh cacat yang ditemukan selama audit tercatat pada §3.1 dan §3.2, termasuk tiga cacat ID yang terjadi dan diperbaiki pada dokumen yang sama.

Status **PASS** pada §5 tidak berarti PRD v1.2 disetujui. PRD v1.2 berstatus **Draft** dan tidak boleh dipakai sebagai baseline implementasi sampai Project Owner memberikan persetujuan eksplisit.
