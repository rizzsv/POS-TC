# STATUS FITUR — FT-10 POS CHECKOUT & FT-15 EXPENSE

> **Status FT-10: APPROVED.** Disetujui Project Owner (2026-12-09).
> **Status FT-15: APPROVED.** Disetujui Project Owner (2026-12-09).
> Dokumen ini mencatat status persetujuan dan sisa pekerjaan, bukan bukti
> pengujian. Bukti pengujian ada pada suite test dan `docs/evidence/`.
> Tanggal dicatat: 2026-12-09.

## Dasar persetujuan

1. Implementasi mengikuti Developer Handbook v2.0.
2. Seluruh gate teknis yang dilaporkan lulus.
3. Bug pembayaran campuran ke akun yang sama sudah diperbaiki.
4. Test regresi ditambahkan dan dijalankan.
5. OQ-02 dinyatakan superseded / out of scope untuk revisi ini.

## Status per fitur

| Fitur | Status | Keterangan |
| --- | --- | --- |
| FT-10 POS Checkout | **APPROVED** | Penjualan langsung, pembayaran tunai/transfer/QRIS dan campurannya, struk, histori |
| FT-15 Expense & Cash | **APPROVED** | Biaya operasional terbayar, kas keluar atomik, saldo dari ledger |

## OQ-02 — SUPERSEDED / OUT OF SCOPE

OQ-02 pada PRD v1.2 mengatur pembagian dampak koreksi valuasi ketika barang
sudah terjual dan invoice berbeda biaya. Project Owner menyatakan OQ-02 **tidak
menjadi blocker** untuk scope Handbook v2.0, dan menandainya sebagai
**superseded / out of scope** untuk revisi saat ini.

Konsekuensi yang berlaku:

- Koreksi valuasi, reversal, adjustment, dan modul invoice pemasok **tidak
  diimplementasikan**.
- Snapshot HPP transaksi yang sudah diposting tetap **immutable**: pembelian
  berikutnya tidak boleh mengubah HPP penjualan historis. Perilaku ini diuji
  oleh `SaleServiceTest::test_packaging_sale_uses_base_quantity_and_freezes_snapshot`.
- FR-PUR-011 tetap tidak dikerjakan. Mengaktifkan kembali fitur koreksi valuasi
  memerlukan keputusan scope baru.

## Follow-up

| # | Item | Status | Bukti / alasan |
| --- | --- | --- | --- |
| F1 | Concurrency **lebih dari dua proses** pada satu produk | **PASS** (2026-12-09) | `tests/Concurrency/SaleStressConcurrencyTest.php` — 9 test, 21 assertions. 3/5/10 proses pada stok terbatas, stok cukup, dan kunci idempotency sama. Detail: `docs/reports/F1_CONCURRENCY_STRESS.md` |
| F2 | Cetak struk ke **printer fisik** | **BLOCKED — HARDWARE UNAVAILABLE** | Tidak ada printer fisik terpasang (hanya *Microsoft Print to PDF* dan *OneNote*). Prosedur uji manual: `docs/reports/F2_PRINTER_TEST_PROCEDURE.md` |

Catatan tambahan dari laporan implementasi:

- Transfer/QRIS dicatat manual tanpa gateway, sesuai Handbook v2.0. Tidak ada
  integrasi payment gateway yang perlu diuji.
- OQ-02 sebagai "superseded" berarti snapshot HPP historis **tidak** akan
  dikoreksi oleh sistem mana pun pada revisi ini.

## Risiko yang masih terbuka

1. **F2** — format struk pada printer fisik belum diketahui; hanya tampilan
   browser yang terverifikasi. Uji cetak menunggu perangkat keras.
3. **Saldo akun boleh negatif** adalah keputusan Owner yang konsisten antara
   FT-05 dan FT-15. Bukan cacat, tetapi perlu diketahui saat operasional.
4. **Pembelian dan biaya tidak memblokir saldo kurang.** Tidak ada validasi
   dana cukup di seluruh jalur kas; keputusan Owner, bukan kelalaian.

## Status tahap (2026-12-09)

| Tahap | Status | Keterangan |
| --- | --- | --- |
| FEATURE APPROVED | **YA** | FT-10 dan FT-15 disetujui Owner |
| QUALITY GATES PASSED | **YA** | 354 test PostgreSQL (1162 assertions), 101 SQLite, browser FT-10 28/28, FT-15 16/16, Pint, PHPStan, TypeScript, oxlint, build |
| OPERATIONAL VERIFICATION COMPLETE | **BELUM** | F2 printer fisik masih BLOCKED — hardware unavailable |
| GIT INTEGRATED | **YA** | Feature `f71a3dd` → merge `4adda72` di `origin/development` |
| PRODUCTION DEPLOYED | **NOT DEPLOYED** | Belum ada deployment |

## Jejak Git

| Item | Nilai |
| --- | --- |
| Branch fitur | `feature/FT-15-expense-cash-movement` |
| Commit terakhir fitur | `f71a3dd58252b2bab8e86098d2ddac6d2ed0e9b6` |
| Remote branch fitur | `origin/feature/FT-15-expense-cash-movement` = `f71a3dd` |
| Merge ke development | `4adda72beba4a53a3cecb28fce90c2c34e88fb6b` |
| `origin/development` | `4adda72` (sinkron dengan lokal) |
| `main` | `864f77b` — **tidak berubah** |

Merge memakai merge normal `--no-ff`, tanpa force push. Karena FT-05 belum
pernah di-push ke remote, push development ini sekaligus membawa merge FT-05
(`bfdadb8`), yang memang menjadi dependency FT-10 dan FT-15.

## Dokumen ini tidak mengubah

`docs/prd/PRD_Stok_Grosir_v1.2.md`,
`docs/developer-handbook/DEV_HANDBOOK.md`, dan
`docs/revision/DEV_HANDBOOK_Stok_Grosir_v2.0.html` tetap menjadi acuan dan
tidak diubah oleh pencatatan status ini.
