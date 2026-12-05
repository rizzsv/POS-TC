# PENUNDAAN R4, R5, C7 — FT-02 MASTER DATA PRODUK & SATUAN

**Tanggal dicatat:** 2026-12-04
**Dicatat oleh:** Hermes Agent (implementasi)
**Status keputusan Owner:** **DITUNDA — APPROVED BY OWNER**
**Tanggal persetujuan Owner:** 2026-12-04
**Branch:** `feature/FT-02-master-data-produk-satuan`
**HEAD saat pencatatan:** `bdeeee6928eff9716487c9c126f278bf821bd255`

> **STATUS PENUNDAAN DISETUJUI.** Project Owner menyetujui penundaan R4, R5,
> dan C7 sampai modul transaksi tersedia (keputusan tertanggal 2026-12-04).
>
> Persetujuan ini **bukan** bukti implementasi, **bukan** PASS, dan **bukan**
> persetujuan DONE penuh. R4, R5, dan C7 berstatus **DITUNDA**, bukan selesai.
> Ketiganya wajib dikerjakan saat modul transaksi dibuat.
>
> Karena Definition of Done pada `DEV_HANDBOOK.md` tidak mengizinkan pengecualian
> penundaan, status keseluruhan FT-02 tetap:
> **SELESAI SEBAGIAN DENGAN PENUNDAAN DISETUJUI** — bukan DONE.

Dokumen otoritatif lain tidak diubah: `docs/prd/PRD_Stok_Grosir_v1.2.md`,
`docs/developer-handbook/DEV_HANDBOOK.md`,
`docs/developer-handbook/DEV_HANDBOOK.pdf`,
`docs/revision/DEV_HANDBOOK_Stok_Grosir_v2.0.html`.

---

## A. Informasi keputusan

| Aspek | Nilai |
|---|---|
| Requirement yang ditunda | R4 (faktor konversi historis), R5 (snapshot histori transaksi), C7 (persaingan transaksi vs perubahan master) |
| Keputusan Owner | **SETUJU** — penundaan R4, R5, dan C7 sampai modul transaksi tersedia |
| Tanggal keputusan | **2026-12-04** |
| Status penundaan | **DITUNDA — APPROVED BY OWNER** |
| Alasan pengajuan penundaan | Modul transaksi belum ada di repository. Ketiga requirement secara definisi bergantung pada baris transaksi aktual sebagai bukti. PRD menempatkan transaksi pada FT-05 (Purchasing), FT-06 (Inventory), FT-08 (Costing), dan FT-10 (POS) — seluruhnya di luar FT-02. |
| Referensi dasar | `docs/prd/PRD_Stok_Grosir_v1.2.md` FR-MD-002, BR-INV-07, BR-INV-09, FR-COST-004/005; `docs/developer-handbook/DEV_HANDBOOK.md` baris 134 (snapshot pada baris transaksi) dan 284 (cegah perubahan `conversion_factor` pada `product_units` yang sudah direferensikan transaksi) |

### Posisi DOKUMEN terhadap penundaan

`DEV_HANDBOOK.md` bagian "Definition of Done (berlaku semua fitur)" **tidak
memuat klausa yang mengizinkan penundaan** requirement dalam DoD. Konsekuensinya,
selama R4/R5/C7 belum terpenuhi:

- FT-02 **tidak boleh** dinyatakan DONE penuh, walaupun Owner menyetujui penundaan.
- Status maksimal yang sah adalah **SELESAI SEBAGIAN DENGAN PENUNDAAN DISETUJUI**.
- Jika Owner memilih TOLAK, FT-02 tetap **IN PROGRESS** sampai implementasi dan
  pengujian tersedia.

---

## B. Bukti belum tersedianya modul transaksi

Pemeriksaan dilakukan langsung terhadap kode dan skema aktual, bukan berdasarkan
nama folder.

### B.1 Migration

Seluruh migration yang ada (`database/migrations/`, 17 file):

```
0000_01_01_000000_create_businesses_table.php
0001_01_01_000000_create_users_table.php
0001_01_01_000001_create_cache_table.php
0001_01_01_000002_create_jobs_table.php
0001_01_01_000003_create_sessions_table.php
2026_12_03_100001_create_permissions_table.php
2026_12_03_100002_create_locations_table.php
2026_12_03_100003_create_roles_table.php
2026_12_03_100004_create_terminals_table.php
2026_12_03_100005_create_role_permissions_table.php
2026_12_03_100006_create_user_roles_table.php
2026_12_03_100007_create_user_location_access_table.php
2026_12_03_110000_add_access_version_to_users_table.php
2026_12_04_100001_create_units_table.php
2026_12_04_100002_create_categories_table.php
2026_12_04_100003_create_products_table.php
2026_12_04_100004_create_product_units_table.php
2026_12_04_100005_add_prices_and_status_to_products.php
2026_12_04_100006_enforce_integer_conversion_factor.php
2026_12_04_100007_reject_nan_on_numeric_columns.php
```

**Hasil:** tidak ada migration untuk penjualan, pembelian, stok, ledger, mutasi,
maupun faktur.

### B.2 Tabel transaksi

Diperiksa pada PostgreSQL test (`temancanggih_test`) via `information_schema`:

- Tabel yang ada: `businesses`, `users`, `permissions`, `locations`, `roles`,
  `terminals`, `role_permissions`, `user_roles`, `user_location_access`,
  `units`, `categories`, `products`, `product_units`, `sessions`, `cache`,
  `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `password_reset_tokens`,
  `migrations`.
- **Tidak ada** tabel `sales`, `sale_items`, `purchases`, `purchase_items`,
  `stock_movements`, `stock_ledger`, `stock_balances`, atau setara.

### B.3 Model

`app/Models/`: `Business`, `Category`, `Location`, `Permission`, `Product`,
`ProductUnit`, `Role`, `Terminal`, `Unit`, `User`.

**Hasil:** tidak ada model transaksi.

### B.4 Service

`app/Services/`: `CategoryService`, `LoginRateLimiter`, `OwnerGuard`,
`ProductService`, `RequestAccessContext`, `SessionRevocationService`,
`UnitService`, `UserAccessService`.

**Hasil:** tidak ada service pencatatan transaksi.

### B.5 Relasi produk/satuan ke transaksi

Kolom foreign key menuju `products`/`product_units` (dari
`information_schema.referential_constraints` pada `temancanggih_test`):

| Tabel | Kolom | Referensi | ON DELETE |
|---|---|---|---|
| `product_units` | `product_id` | `products.id` | NO ACTION |
| `product_units` | `unit_id` | `units.id` | NO ACTION |
| `products` | `base_unit_id` | `units.id` | NO ACTION |
| `products` | `category_id` | `categories.id` | NO ACTION |

**Hasil:** tidak ada satu pun foreign key dari tabel transaksi, karena tabel
transaksi belum ada.

### B.6 Snapshot

Tidak ada kolom `conversion_factor_snapshot`, `hpp_unit_cost_snapshot`,
`product_name_snapshot`, atau `sku_snapshot` pada seluruh tabel.

**Hasil:** tidak ada mekanisme snapshot apapun.

### B.7 Kesimpulan B

Modul transaksi **tidak ada** (bukan sekadar "tidak terlihat"). R4, R5, dan C7
tidak dapat diuji hari ini karena tidak ada entitas transaksi yang dapat menjadi
subjek pengujian.

---

## C. Proteksi yang tersedia saat ini

### C.1 Berjalan dan sudah diverifikasi

| Proteksi | Lokasi | Bukti |
|---|---|---|
| Faktor konversi satuan kemasan tidak dapat diubah setelah dibuat | `ProductService::updateUnitPrices()` hanya menulis `purchase_price`/`sale_price`; tidak menyentuh `conversion_factor` | `tests/Postgres/ProductServiceTest.php::test_update_unit_prices_changes_packaging_price_only` |
| `update()` produk tidak mengubah `base_unit_id` | `ProductService::update()` tidak memasukkan `base_unit_id` ke `fill()` | `tests/Postgres/ProductServiceTest.php::test_update_product_changes_name_and_minimum_stock` |
| Faktor wajib bilangan bulat positif | CHECK `product_units_conversion_factor_positive`, `product_units_conversion_factor_integer` | `tests/Postgres/ProductBoundaryTest.php` (5 test) |
| NaN/Infinity ditolak pada kolom numerik | CHECK `*_not_nan` (migration `2026_12_04_100007`) | `tests/Postgres/ProductBoundaryTest.php` (3 test) |
| Satuan dasar tidak dapat dihapus | `ProductService::removeUnit()` menolak `is_base_unit = true` | `test_base_unit_cannot_be_removed` |
| Maksimal satu satuan dasar per produk | partial unique index `product_units_single_base_unit` | `test_at_most_one_base_unit_per_product` |
| Minimal satu satuan dasar | `ProductService::create()` membuat produk + baris satuan dasar dalam satu `DB::transaction` | `test_create_product_creates_base_unit_row_atomically` |
| Satuan yang masih dipakai tidak dapat dihapus | `UnitService::delete()` memeriksa `products.base_unit_id` dan `product_units.unit_id` | `UnitServiceTest::test_delete_unit_used_as_base_unit_is_rejected`, `test_delete_unit_used_as_packaging_is_rejected` |
| Kategori yang masih dipakai tidak dapat dihapus | `CategoryService::delete()` | `ProductHttpTest::test_category_in_use_cannot_be_deleted` |
| Tidak ada cascade delete | seluruh FK `NO ACTION` | `information_schema.referential_constraints` |
| Penghapusan produk diperiksa terhadap sumber referensi | `ProductService::delete($actor, $product, array $referenceSources)` | `ProductServiceTest::test_delete_referenced_product_is_rejected` |

### C.2 Tersedia sebagai mekanisme, tetapi belum berisi sumber transaksi

| Mekanisme | Kondisi |
|---|---|
| `ProductService::delete(..., array $referenceSources)` | Parameter wajib, sengaja **tanpa nilai default**. Namun pemanggil produksi (`ProductController::destroy`) mengirim `[]`, sehingga loop pemeriksaan tidak berjalan. |
| Foreign key `product_units.product_id → products.id` | Melindungi referensi internal produk↔satuan, **bukan** referensi transaksi. |

### C.3 Belum ada karena bergantung modul transaksi

- Proteksi perubahan faktor konversi terhadap transaksi yang sudah memakainya (R4).
- Snapshot histori transaksi (R5).
- Locking/isolasi antara transaksi dan perubahan master (C7).
- Sumber referensi transaksi untuk R6.

### C.4 Catatan kejujuran

Tidak ada klaim proteksi terhadap histori transaksi di dokumen ini, karena
tidak ada referensi transaksi aktual yang dapat diperiksa. Proteksi C.1 hanya
berlaku pada domain master produk dan satuan.

---

## D. Rencana implementasi saat modul transaksi tersedia

### R4 — Faktor konversi historis

**Pemicu:** saat modul transaksi mulai diimplementasikan.

**Pekerjaan wajib**
1. Identifikasi `ProductUnit` yang direferensikan transaksi.
2. Larang perubahan `conversion_factor` retroaktif. Sesuai
   `DEV_HANDBOOK.md` baris 284, tawarkan pembuatan versi satuan baru.
3. Tentukan mekanisme versi satuan (kolom versi, baris baru, atau tabel riwayat)
   sesuai arsitektur yang disepakati.
4. Pastikan transaksi baru memakai konfigurasi terkini.
5. Pastikan transaksi lama tetap memakai faktor yang tersimpan saat dibuat.

**Skenario test wajib**
1. Buat produk dan satuan.
2. Buat transaksi yang memakai satuan tersebut.
3. Simpan faktor konversi yang dipakai transaksi.
4. Coba ubah faktor konversi master.
5. Pastikan perubahan tidak merusak transaksi lama.
6. Pastikan mekanisme perubahan sah tetap tersedia untuk transaksi berikutnya.

**Kriteria lulus:** faktor historis tidak berubah dan transaksi lama tetap konsisten.

### R5 — Snapshot histori transaksi

**Pemicu:** saat implementasi penyimpanan transaksi dan detail transaksi.

**Pekerjaan wajib**
1. Pastikan baris transaksi menyimpan snapshot nama produk, SKU, satuan,
   faktor konversi, harga, dan HPP — mengikuti FR-COST-004, FR-COST-005, dan
   `DEV_HANDBOOK.md` baris 134.
2. Pastikan perubahan master tidak mengubah snapshot tersimpan.
3. Pastikan laporan histori membaca snapshot, bukan master terkini.

**Skenario test wajib**
1. Buat produk dan satuan.
2. Buat transaksi.
3. Simpan nilai snapshot.
4. Ubah nama produk, SKU, harga, dan data master lain yang diizinkan.
5. Baca kembali transaksi lama.
6. Bandingkan seluruh snapshot dengan nilai awal.
7. Pastikan transaksi lama tidak berubah.

**Kriteria lulus:** seluruh snapshot konsisten setelah perubahan master.

Catatan: field snapshot **tidak** ditambahkan pada dokumen ini karena kolom
resminya ditentukan FR-COST-004/005 dan belum diimplementasikan.

### C7 — Persaingan transaksi dengan perubahan master

**Pemicu:** saat modul transaksi dan perubahan master sudah terintegrasi.

**Pekerjaan wajib**
1. Identifikasi jalur transaksi dan perubahan master yang berinteraksi.
2. Tentukan kebutuhan locking/isolation sesuai arsitektur aktual.
3. Pastikan operasi bersamaan tidak menghasilkan transaksi dengan faktor salah.
4. Pastikan penghapusan produk tidak menghilangkan data yang dipakai transaksi.

**Skenario test wajib**
1. Transaksi dan perubahan faktor dijalankan bersamaan pada koneksi PostgreSQL terpisah.
2. Transaksi dan penghapusan produk dijalankan bersamaan.
3. Verifikasi hasil akhir langsung dari database.
4. Pastikan tidak ada snapshot salah atau referensi rusak.
5. Pastikan konflik menghasilkan domain error, bukan HTTP 500.
6. Ulangi skenario untuk mendeteksi race condition.

**Kriteria lulus:** seluruh operasi bersamaan menghasilkan keadaan database yang
konsisten dan tidak merusak histori.

**Pola pengujian concurrency sudah tersedia** dan dapat dipakai ulang:
`tests/Concurrency/ProductSkuConcurrencyTest.php` dan
`tests/Concurrency/ProductUnitConcurrencyTest.php` (worker terpisah via
`proc_open` + file barrier + koneksi PostgreSQL masing-masing).

> Skenario di atas adalah **rencana**. Tidak satu pun sudah dijalankan.

---

## E. Kontrak integrasi untuk R6 (`referenceSources`)

Dokumentasi kondisi mekanisme yang **sudah ada** di `app/Services/ProductService.php`.

### E.1 Bentuk kontrak saat ini

```php
public function delete(User $actor, Product $product, array $referenceSources): void
```

- Tipe: `array<int, string>` — daftar **nama tabel** database.
- Pemeriksaan per sumber: `DB::table($source)->where('product_id', $product->id)->exists()`.
- Daftar kosong = "sudah dipastikan tidak ada referensi" (bukan default).
- Kegagalan: `DomainException('PRODUCT_REFERENCED', 422)`, dipetakan controller
  menjadi `ValidationException` pada field `product`.

### E.2 Kewajiban modul transaksi

1. **Mendaftarkan sumber referensi.** Setiap tabel transaksi yang memiliki kolom
   `product_id` wajib ditambahkan ke argumen `$referenceSources` pada
   `ProductController::destroy()`.
2. **Lokasi pendaftaran.** `app/Http/Controllers/ProductController.php`, method
   `destroy()`, yang saat ini mengirim `[]`.
3. **Nama tabel harus nyata.** Konstanta `references('id')->on('products')` pada
   migration transaksi adalah sumber kebenaran nama tabel karena FK
   `NO ACTION` mencegah penghapusan produk yang masih dirujuk.
4. **Kolom wajib `product_id`.** Bila tabel transaksi memakai nama kolom lain
   (mis. `product_id_snapshot`), kontrak `where('product_id', ...)` tidak cukup
   dan service harus diperluas — jangan mengarang nama kolom.
5. **Waktu pemeriksaan.** Di dalam `DB::transaction` yang sama dengan penghapusan.
   Saat ini pemeriksaan berjalan **sebelum** `DB::transaction` dibuka
   (lihat §F.1), dan itu adalah celah yang harus ditutup bersama modul transaksi.
6. **Kegagalan** wajib tetap `DomainException` dengan kode `PRODUCT_REFERENCED`
   dan status 422, bukan HTTP 500.

### E.3 Test wajib saat modul transaksi tersedia

- Produk yang dipakai transaksi tidak dapat dihapus (bukan dengan sumber tiruan).
- Penolakan tidak meninggalkan baris terhapus (`assertDatabaseHas`).
- Penghapusan bersamaan dengan pembuatan transaksi tidak menghasilkan referensi yatim.
- FK `NO ACTION` tetap menolak penghapusan langsung via SQL.

---

## F. Temuan yang harus diselesaikan bersama modul transaksi

### F.1 Celah race condition pada pemeriksaan referensi

Alur `ProductService::delete()` saat ini:

```
1. assertProductInBusiness()
2. foreach ($referenceSources) { DB::table($source)->where('product_id', ...)->exists() }  ← di luar transaksi
3. DB::transaction { delete product_units; delete product }
```

Langkah 2 dan 3 berada pada transaksi berbeda. Bila modul transaksi membuat
baris referensi di antara langkah 2 dan 3, produk dapat terhapus sementara
referensi baru sudah ada.

**Tidak diperbaiki sekarang** karena:
- Sumber referensi transaksi belum ada, sehingga celah ini belum dapat diaktifkan.
- Perbaikannya (`lockForUpdate` pada baris produk, memindahkan pemeriksaan ke
  dalam `DB::transaction`, atau mengandalkan FK `NO ACTION`) adalah keputusan
  arsitektur yang menempel pada modul transaksi.

**Status: BELUM DIVERIFIKASI — menunggu modul transaksi.**

Catatan: FK `NO ACTION` yang sudah ada tetap menjadi jaring pengaman terakhir
bila tabel transaksi mendaftarkan FK ke `products`, karena PostgreSQL akan
menolak penghapusan produk yang masih dirujuk.

---

## G. Status akhir dokumen

| Requirement | Cakupan | Status | Dasar |
|---|---|---|---|
| R4 | Perlindungan faktor konversi yang sudah digunakan transaksi | **DITUNDA — APPROVED BY OWNER** | Modul transaksi belum tersedia (§B); proteksi saat ini hanya di domain master (§C.1) |
| R5 | Konsistensi snapshot histori transaksi | **DITUNDA — APPROVED BY OWNER** | Tidak ada kolom `*_snapshot` maupun baris transaksi (§B.6) |
| C7 | Concurrency antara transaksi dan perubahan master | **DITUNDA — APPROVED BY OWNER** | Tidak ada jalur transaksi untuk diadu (§B) |
| R6 | Penghapusan produk mengikuti referensi & histori transaksi | **BELUM DIVERIFIKASI** untuk referensi transaksi; terverifikasi untuk domain master | Kontrak `referenceSources` ada (§E) tetapi dikirim `[]` di produksi; sumber transaksi belum ada |

Status keseluruhan FT-02: **SELESAI SEBAGIAN DENGAN PENUNDAAN DISETUJUI**.
Bukan DONE, karena Definition of Done `DEV_HANDBOOK.md` tidak mengizinkan
pengecualian penundaan.

R4, R5, dan C7 wajib dikerjakan ketika modul transaksi dibuat, **sebelum modul
transaksi boleh dinyatakan DONE**.

**Penundaan tidak menghapus requirement dan tidak mengubahnya menjadi PASS.**
Approval penundaan bukan bukti implementasi maupun pengujian.

### Pemicu wajib

R4, R5, C7, dan R6 (referensi transaksi) wajib ditindaklanjuti ketika modul
transaksi pertama dibuat — mencakup migration, model, service transaksi, serta
baris detail transaksi. Kontrak integrasi `referenceSources` pada §E wajib
diisi pada saat yang sama.
