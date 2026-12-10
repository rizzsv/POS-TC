# Prosedur Backup & Restore PostgreSQL — POS(TC)

- **Lingkup**: Prosedur teknis backup & restore database PostgreSQL untuk POS(TC) (FT-21).
- **Acuan**: Developer Handbook v2.0.
- **Peringatan Keselamatan**: Seluruh uji restore wajib dijalankan pada database/instance **sementara yang terpisah** (mis. `temancanggih_restore_test`), **tidak pernah** menimpa database development maupun produksi secara langsung.

---

## 1. Prosedur Backup (Read-Only `pg_dump`)

Backup logikal menggunakan format custom (`-Fc`) agar terkompresi, mendukung restore selektif, serta mempertahankan tabel, constraint, index, sequence, dan trigger append-only (`stock_movements`, `cost_events`, `cash_movements`).

```bash
# Jalankan pada host/container PostgreSQL (atau lewat klien pg_dump dengan env aman).
# Jangan pernah mencetak kredensial/password ke stdout atau log.
pg_dump \
  -U "$DB_USERNAME" \
  -d "$DB_DATABASE" \
  -Fc \
  --no-owner \
  --no-acl \
  -f "/path/aman/pos_backup_$(date +%Y%m%d_%H%M%S).dump"
```

---

## 2. Prosedur Uji Restore ke Database Terpisah

```bash
RST_DB="temancanggih_restore_test"
DUMP_FILE="/path/aman/pos_backup_YYYYMMDD_HHMMSS.dump"

# 1. Buat database sementara terpisah
psql -U "$DB_USERNAME" -d postgres -v ON_ERROR_STOP=1 \
  -c "DROP DATABASE IF EXISTS \"$RST_DB\";" \
  -c "CREATE DATABASE \"$RST_DB\";"

# 2. Restore dengan fail-fast (--exit-on-error)
pg_restore \
  -U "$DB_USERNAME" \
  -d "$RST_DB" \
  --no-owner \
  --no-acl \
  --exit-on-error \
  "$DUMP_FILE"
```

---

## 3. Checklist Verifikasi Pasca-Restore

Jalankan query verifikasi berikut pada database hasil restore (`temancanggih_restore_test`):

```sql
-- 1. Tabel inti, constraint, trigger, dan baris ledger
SELECT
  (SELECT count(*) FROM information_schema.tables WHERE table_schema = 'public') AS public_tables,
  (SELECT count(*) FROM pg_constraint WHERE connamespace = 'public'::regnamespace) AS total_constraints,
  (SELECT count(*) FROM pg_trigger WHERE NOT tgisinternal) AS user_triggers,
  (SELECT count(*) FROM information_schema.tables WHERE table_schema = 'public' AND table_name IN (
    'users','products','product_units','inventory_balances','stock_movements',
    'cost_events','purchase_documents','sales','expenses','cash_movements',
    'purchase_number_sequences','sale_number_sequences','expense_number_sequences','report_exports'
  )) AS core_tables_present,
  (SELECT count(*) FROM stock_movements) AS stock_movements_rows,
  (SELECT count(*) FROM cash_movements) AS cash_movements_rows;

-- 2. Pastikan seluruh trigger append-only aktif
SELECT tgname, tgrelid::regclass AS table_name
FROM pg_trigger
WHERE NOT tgisinternal
ORDER BY tgname;
-- Ekspektasi minimal:
--   cash_movements_append_only_row  | cash_movements
--   cost_events_append_only_row     | cost_events
--   stock_movements_append_only_row | stock_movements
```

Setelah seluruh verifikasi lulus, bersihkan database sementara:

```bash
psql -U "$DB_USERNAME" -d postgres -v ON_ERROR_STOP=1 \
  -c "DROP DATABASE \"temancanggih_restore_test\";"
```

---

## 4. Bukti Uji Restore Terverifikasi (10 Desember 2026)

- **Sumber Read-Only**: `temancanggih_test` (`pg_dump -Fc --no-owner --no-acl`, ukuran dump `119.2K`)
- **Target Terisolasi**: `temancanggih_restore_test` (`pg_restore --exit-on-error`, exit `0`)
- **Hasil Verifikasi**:
  - `public_tables`: `42`
  - `total_constraints`: `156`
  - `core_tables_present`: `14/14`
  - `user_triggers`: `3` (`cash_movements_append_only_row`, `cost_events_append_only_row`, `stock_movements_append_only_row`)
- **Pembersihan**: `DROP DATABASE "temancanggih_restore_test"` dan penghapusan file dump sementara selesai. Database development (`temancanggih_dev`) tidak tersentuh.

---

## 5. Keputusan Operasional Tertunda (Menunggu Persetujuan Owner)

Nilai operasional berikut **belum ditetapkan** dan menunggu keputusan Owner sebelum go-live produksi:
1. **Jadwal & retensi backup** (harian/mingguan/bulanan, lama simpan).
2. **Lokasi penyimpanan permanen** (off-site object storage, enkripsi at-rest, kontrol akses).
3. **Target RPO, RTO, dan SLA pemulihan**.
4. **Kebijakan pencadangan file privat** (`storage/app/private/exports`, `storage/app/private/imports`).
