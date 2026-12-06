# F1 — STRESS TEST CONCURRENCY LEBIH DARI DUA PROSES

> **Status F1: PASS.** Diuji 2026-12-09 pada PostgreSQL asli dengan proses
> terpisah (`proc_open` + barrier berkas).
> Bukti: `tests/Concurrency/SaleStressConcurrencyTest.php` — **9 test,
> 21 assertions, OK**.

## Mengapa item ini ada

Test concurrency FT-10 sebelumnya hanya memakai **dua** proses. Dua proses
cukup untuk membuktikan locking bekerja, tetapi belum membuktikan perilaku
ketika jumlah penjualan yang bersaing lebih banyak daripada stok yang
tersedia. F1 menutup celah itu.

## Skenario

Setiap skenario dijalankan berulang pada database yang sama; setiap iterasi
membuat business, lokasi, produk, dan akun baru. Barrier berkas memastikan
semua proses mulai bersamaan.

### A. Berebut stok terbatas — 10 iterasi per konfigurasi

| Proses | Stok | Harapan | Hasil |
| --- | --- | --- | --- |
| 3 | 2 | tepat 2 penjualan berhasil, 1 ditolak | **PASS** |
| 5 | 3 | tepat 3 berhasil, 2 ditolak | **PASS** |
| 10 | 4 | tepat 4 berhasil, 6 ditolak | **PASS** |

### B. Idempotency dengan kunci sama — 10 iterasi per konfigurasi

| Proses | Kunci | Harapan | Hasil |
| --- | --- | --- | --- |
| 3 | sama | tepat 1 penjualan | **PASS** |
| 5 | sama | tepat 1 penjualan | **PASS** |
| 10 | sama | tepat 1 penjualan | **PASS** |

### C. Stok cukup — 5 iterasi per konfigurasi

| Proses | Stok | Harapan | Hasil |
| --- | --- | --- | --- |
| 3 | 5 | semua 3 berhasil | **PASS** |
| 5 | 10 | semua 5 berhasil | **PASS** |
| 10 | 20 | semua 10 berhasil | **PASS** |

## Invariant yang diperiksa setiap iterasi

Diperiksa langsung dari database, bukan dari respons HTTP:

1. **Stok tidak negatif** — `inventory_balances.quantity` tidak berawalan `-`.
2. **Saldo = ledger** — `quantity` = jumlah `stock_movements.quantity_delta`,
   `inventory_value` = jumlah `value_delta`.
3. **Jumlah penjualan tepat** — sesuai stok tersedia (skenario A/C) atau 1
   (skenario B).
4. **Nomor unik** — tidak ada `document_number` kembar.
5. **Tidak ada transaksi parsial** — setiap sale punya tepat 1 item dan 1
   pembayaran; tidak ada sale tanpa item atau tanpa pembayaran.
6. **Kas konsisten** — total `cash_movements` bertipe `sale` sama dengan total
   `sales.total_amount`, dan saldo akun = jumlah penerimaan.
7. **Cost event lengkap** — setiap mutasi `issue` punya cost event.

## Negative control

Untuk membuktikan test ini benar-benar mendeteksi kegagalan, pengecekan stok
cukup di `InventoryService::postLines()` **dimatikan sementara** di lingkungan
test, lalu suite dijalankan ulang:

```
✘ 3 proses, stok 2
✘ 5 proses, stok 3
✘ 10 proses, stok 4
Tests: 3, Failures: 3
```

Test gagal sebagaimana mestinya. Proteksi dipulihkan (`git status` pada
`InventoryService.php` kosong) dan suite kembali lulus 9/9.

## Bug yang ditemukan

**Tidak ada bug aplikasi.** Dua kegagalan awal berasal dari asersi test sendiri:

1. `array_filter` tidak membuang array kosong, sehingga daftar `errored` yang
   kosong dianggap kegagalan. Diperbaiki dengan membandingkan `=== []`.
2. Asersi saldo akun mengasumsikan kas dimulai dari nol lalu dijumlahkan,
   padahal saldo akun **sudah** sama dengan penerimaan. Diperbaiki menjadi
   `cash_in === balance`.
3. Agregasi `sale_payments` tidak difilter per business, sehingga menghitung
   sisa iterasi sebelumnya.

Ketiganya cacat pengujian, bukan perilaku aplikasi. Tidak ada perubahan pada
kode produksi untuk membuat stress test lulus.

## Cara menjalankan ulang

```bash
docker exec pos-tc-app sh -c 'cd /var/www/html && ./vendor/bin/phpunit \
  -c phpunit.concurrency.xml --filter=SaleStressConcurrencyTest --testdox'
```

Membutuhkan PostgreSQL (bukan SQLite) karena menguji locking `SELECT FOR
UPDATE`. Menggunakan database `temancanggih_test`, tidak menyentuh database
development.
