# PENUNDAAN FT-03/FT-04 — ITEM YANG BELUM DAPAT DISELESAIKAN

> Status: **DITUNDA** saat dokumen ini dibuat (2026-12-05), menunggu modul
> transaksi. Per 2026-12-09 D5 dan D6 sudah terpenuhi — lihat catatan status
> terkini pada masing-masing bagian. D1–D4 masih menunggu modul transaksi.
> Dokumen ini tidak mengklaim DONE. Item di bawah tidak dihitung PASS.
> Tanggal: 2026-12-05. Branch: `feature/FT-03-master-partner-reference`.

## Ringkasan

FT-03 master pemasok dan referensi operasional sudah diimplementasikan penuh
untuk lingkup master data. Tiga hal tidak dapat diselesaikan karena
**modul transaksi belum ada**, sehingga tidak ada tabel yang mereferensikan
master tersebut.

| Kode | Item | Status |
| --- | --- | --- |
| D1 | Proteksi hapus pemasok yang sudah dipakai pembelian | **DITUNDA** |
| D2 | Proteksi hapus akun kas/bank yang sudah punya mutasi | **DITUNDA** |
| D3 | Proteksi hapus kategori biaya yang sudah dipakai pengeluaran | **DITUNDA** |
| D4 | Proteksi hapus metode pembayaran yang sudah dipakai pembayaran | **DITUNDA** |
| D5 | Saldo akun kas/bank dari mutasi | **DITUNDA** |
| D6 | Snapshot harga pada transaksi (FT-04) | **DITUNDA** |

## D1–D4 — Proteksi referensi saat hapus master

**Alasan teknis.** Saat ini keempat master hanya punya soft delete tanpa
pemeriksaan rujukan, karena tabel rujukannya belum ada:

- `purchase_documents.supplier_id` (D1)
- `cash_movements.account_id` (D2)
- `expenses.expense_category_id` (D3)
- `payments.payment_method_id` (D4)

**Dependency yang belum tersedia.** FT-05 (pembelian), FT-15 (biaya & mutasi
kas), FT-10 (kasir dan pembayaran).

**Pemicu.** Migration transaksi pertama yang menambahkan foreign key ke salah
satu master di atas.

**Test wajib saat dependency tersedia.**

1. Menghapus pemasok yang sudah dipakai dokumen pembelian → ditolak dengan
   pesan jelas, bukan 500 dari FK violation.
2. Menonaktifkan master yang sudah direferensikan → berhasil, data historis
   tetap menampilkan nama master.
3. Master nonaktif tidak muncul sebagai pilihan pada form transaksi baru.
4. Menghapus master yang belum pernah direferensikan → tetap berhasil.

**Dampak jika belum dikerjakan.** Penghapusan master yang sudah dipakai akan
gagal di level database (FK `RESTRICT`) sebagai error 500, bukan pesan
domain yang ramah pengguna. Karena modul transaksi belum ada, kondisi itu
belum dapat terjadi pada sistem berjalan.

Tempat menambahkan pemeriksaan: `assertDeletable()` pada
`app/Services/Concerns/ManagesBusinessMaster.php` — setiap service FT-03
sudah mewarisi hook tersebut, jadi perbaikannya terlokalisasi.

## D5 — Saldo akun kas/bank

**Alasan teknis.** ERD tidak menyimpan saldo pada `accounts`. Handbook v2.0 §8
menetapkan saldo berasal dari saldo awal plus mutasi transaksi.

**Dependency.** FT-15 (`cash_movements`).

**Pemicu.** Tabel `cash_movements` tersedia.

**Test wajib.** Saldo akun = saldo awal + jumlah mutasi masuk − mutasi keluar,
dan tidak dapat diubah langsung dari halaman master akun.

**Dampak.** Halaman Kas & Bank saat ini hanya mengelola identitas akun; belum
menampilkan saldo. Itu sesuai Handbook, bukan kekurangan implementasi.

**Status terkini (2026-12-09).** Pemicu sudah terpenuhi: `cash_movements`
dibuat oleh FT-05 dan halaman biaya FT-15 menampilkan saldo per akun yang
diturunkan dari ledger, termasuk saldo negatif. Test `ExpenseServiceTest`
membuktikan saldo = mutasi masuk − mutasi keluar. Item ini **tidak lagi
menunggu modul transaksi**; status penuhnya ada di
`docs/reports/FT10_FT15_STATUS.md`.

## D6 — Snapshot harga pada transaksi (FT-04)

**Alasan teknis.** FT-04 hanya menyediakan satu harga jual aktif per satuan
(`product_units.sale_price`, sudah ada sejak FT-02). Handbook v2.0 FT-04
mewajibkan harga pada transaksi disimpan sebagai snapshot agar laporan lama
tetap benar ketika harga berubah.

**Dependency.** Tabel baris transaksi penjualan (FT-10).

**Pemicu.** Migration `sale_items` (atau padanannya) dibuat.

**Test wajib.** Mengubah `sale_price` setelah transaksi tersimpan tidak
mengubah nilai pada transaksi lama; baris transaksi menyimpan harga saat
posting.

**Dampak.** Tanpa modul transaksi, belum ada tempat menulis snapshot. Harga
aktif sendiri sudah nilai tetap per satuan, jadi tidak ada risiko
pembulatan atau fluktuasi di master.

**Status terkini (2026-12-09).** Pemicu sudah terpenuhi: FT-10 membuat
`sale_items` dengan `unit_price_snapshot` dan `hpp_unit_cost_snapshot`.
Test `SaleServiceTest::test_packaging_sale_uses_base_quantity_and_freezes_snapshot`
membuktikan snapshot harga dan HPP tidak berubah oleh pembelian berikutnya.
Item ini **tidak lagi menunggu modul transaksi**; status penuhnya ada di
`docs/reports/FT10_FT15_STATUS.md`.

## Yang TIDAK ditunda

- Empat master FT-03: CRUD penuh, authorization, business scope, unique code
  per business, validasi tipe, soft delete.
- FT-04: harga jual per satuan sudah ada dan teruji sejak FT-02
  (`tests/Postgres/ProductHttpTest.php:388`, `ProductBoundaryTest.php`).
  Presisi, pembulatan, dan overflow ditutup di FT-04
  (`tests/Postgres/ProductPriceHttpTest.php`).
- Permission FT-03: empat permission `*.manage`, hanya role Owner.

## Catatan pelaksanaan FT-04

Branch `feature/FT-04-pricing` menutup tiga kekurangan nyata yang ditemukan
saat audit ulang, bukan mengulang pekerjaan FT-02:

| Kekurangan | Sebelum | Sesudah |
| --- | --- | --- |
| `123.45678` disimpan sebagai `123.4568` | pembulatan diam-diam | `422` pada field `sale_price` |
| `1e30` / `99999999999999999.9` | `500` dari overflow PostgreSQL | `422` pada field `sale_price` |
| `Business scope` pada `ProductController` | `302` dengan pesan validasi | `404` (keberadaan objek tidak bocor) |

Endpoint `PUT /products/{product}/units/{productUnit}` sebelumnya hanya
punya test kasus 403 tanpa test jalur sukses, sehingga dua bug di atas tidak
tertangkap. `ProductPriceHttpTest` menambahkan 17 test yang menutup jalur
sukses, presisi, overflow, negatif, NaN, dan scope.

## Keputusan yang masih diperlukan Owner

Tidak ada keputusan skema yang dapat diambil sekarang. D1–D6 memerlukan modul
transaksi lebih dulu; mengarang tabel transaksi sekarang akan melanggar
batas scope FT-03/FT-04.
