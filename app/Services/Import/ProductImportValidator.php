<?php

namespace App\Services\Import;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;

/**
 * Validator baris impor master barang (FT-19).
 *
 * **Satu pipeline untuk preview dan posting.** Keduanya memanggil `validate()`
 * yang sama; tidak ada jalur validasi kedua. Preview yang menyatakan baris sah
 * dan posting yang menolaknya adalah bug yang tidak boleh mungkin terjadi,
 * karena pengguna sudah diberi tahu file itu siap.
 *
 * Validator melakukan dua hal sekaligus:
 *
 * 1. **Normalisasi** — nilai mentah CSV menjadi nilai siap simpan. Hasil
 *    normalisasi inilah yang dipakai pemeriksaan duplikat *dan* penulisan,
 *    sehingga keduanya tidak dapat memakai aturan berbeda.
 * 2. **Pengesahan** — aturan bisnis FT-02/FT-04 diterapkan, bukan aturan
 *    paralel: SKU maks 80, nama maks 200, faktor konversi bilangan bulat > 1,
 *    harga skala 4, stok minimum tidak negatif.
 *
 * Referensi (kategori, satuan) hanya dicari di dalam business aktor. Kategori
 * dan satuan **tidak pernah dibuat** oleh impor.
 */
final class ProductImportValidator
{
    /** Batas panjang mengikuti kolom database FT-02. */
    public const MAX_SKU = 80;

    public const MAX_NAME = 200;

    /** Skala `numeric(20,4)` untuk harga dan `numeric(20,6)` untuk kuantitas. */
    public const PRICE_SCALE = 4;

    public const QTY_SCALE = 6;

    /**
     * Memvalidasi seluruh baris terhadap kondisi database saat ini.
     *
     * @param  array<int, array{line: int, values: array<string, string>}>  $rows
     * @return array{
     *     rows: array<int, array{line: int, values: array<string, string>, normalized: ?array<string, string>, errors: array<int, array{line: int, column: ?string, value: ?string, code: string, message: string}>, valid: bool}>,
     *     summary: array{total: int, valid: int, invalid: int}
     * }
     */
    public function validate(User $actor, array $rows): array
    {
        $categories = $this->categoryMap($actor);
        $units = $this->unitMap($actor);
        $existingSkus = $this->existingSkuSet($actor);

        $result = [];
        $seen = [];
        $valid = 0;
        $invalid = 0;

        foreach ($rows as $row) {
            $errors = [];
            $normalized = $this->normalizeRow($actor, $row, $categories, $units, $existingSkus, $seen, $errors);

            if ($errors === []) {
                $valid++;
            } else {
                $invalid++;
            }

            $result[] = [
                'line' => $row['line'],
                'values' => $row['values'],
                'normalized' => $normalized,
                'errors' => $errors,
                'valid' => $errors === [],
            ];
        }

        return [
            'rows' => $result,
            'summary' => ['total' => count($rows), 'valid' => $valid, 'invalid' => $invalid],
        ];
    }

    /**
     * @param  array{line: int, values: array<string, string>}  $row
     * @param  array<string, string>  $categories  nama ternormalisasi → id
     * @param  array<string, array{id: string}>  $units  kode ternormalisasi → unit
     * @param  array<string, int>  $existingSkus  SKU ternormalisasi → jumlah baris
     * @param  array<string, int>  $seen  SKU ternormalisasi → baris pertama dalam file
     * @param  array<int, array{line: int, column: ?string, value: ?string, code: string, message: string}>  $errors
     * @return array<string, string>|null
     */
    private function normalizeRow(
        User $actor,
        array $row,
        array $categories,
        array $units,
        array $existingSkus,
        array &$seen,
        array &$errors,
    ): ?array {
        $line = $row['line'];
        $raw = $row['values'];

        // --- SKU ---------------------------------------------------------
        $sku = self::normalizeSku($raw['sku'] ?? '');
        $skuColumn = ProductImportColumns::headerFor('sku');

        if ($sku === '') {
            $errors[] = $this->error($line, $skuColumn, $raw['sku'] ?? '', 'SKU_REQUIRED', 'SKU wajib diisi.');
        } elseif (mb_strlen($sku, 'UTF-8') > self::MAX_SKU) {
            $errors[] = $this->error($line, $skuColumn, $sku, 'SKU_TOO_LONG', 'SKU melebihi '.self::MAX_SKU.' karakter.');
        } elseif (self::hasInvisible($sku)) {
            // Karakter tak terlihat membuat dua SKU tampak sama tetapi berbeda
            // bagi database, dan sebaliknya.
            $errors[] = $this->error($line, $skuColumn, $sku, 'SKU_INVISIBLE_CHARACTER', 'SKU memuat karakter tak terlihat.');
        } elseif (isset($existingSkus[$sku])) {
            $errors[] = $this->error($line, $skuColumn, $sku, 'SKU_DUPLICATE_DATABASE', 'SKU sudah dipakai produk lain.');
        } elseif (isset($seen[$sku])) {
            $errors[] = $this->error(
                $line,
                $skuColumn,
                $sku,
                'SKU_DUPLICATE_ROW',
                'SKU sudah muncul pada baris '.$seen[$sku].'.',
            );
        } else {
            $seen[$sku] = $line;
        }

        // --- Nama --------------------------------------------------------
        $name = self::normalizeText($raw['nama'] ?? '');
        $nameColumn = ProductImportColumns::headerFor('nama');

        if ($name === '') {
            $errors[] = $this->error($line, $nameColumn, $raw['nama'] ?? '', 'NAME_REQUIRED', 'Nama barang wajib diisi.');
        } elseif (mb_strlen($name, 'UTF-8') > self::MAX_NAME) {
            $errors[] = $this->error($line, $nameColumn, $name, 'NAME_TOO_LONG', 'Nama melebihi '.self::MAX_NAME.' karakter.');
        }

        // --- Kategori ----------------------------------------------------
        $categoryCode = self::normalizeCode($raw['kategori'] ?? '');
        $categoryId = null;

        if ($categoryCode !== '') {
            $categoryId = $categories[$categoryCode] ?? null;

            if ($categoryId === null) {
                $errors[] = $this->error(
                    $line,
                    ProductImportColumns::headerFor('kategori'),
                    $raw['kategori'] ?? '',
                    'CATEGORY_UNKNOWN',
                    'Kategori tidak dikenal. Impor tidak membuat kategori baru.',
                );
            }
        }

        // --- Satuan dasar ------------------------------------------------
        $baseCode = self::normalizeCode($raw['satuan_dasar'] ?? '');
        $baseUnit = $units[$baseCode] ?? null;

        if ($baseCode === '') {
            $errors[] = $this->error(
                $line,
                ProductImportColumns::headerFor('satuan_dasar'),
                $raw['satuan_dasar'] ?? '',
                'BASE_UNIT_REQUIRED',
                'Satuan dasar wajib diisi.',
            );
        } elseif ($baseUnit === null) {
            $errors[] = $this->error(
                $line,
                ProductImportColumns::headerFor('satuan_dasar'),
                $raw['satuan_dasar'] ?? '',
                'UNIT_UNKNOWN',
                'Satuan dasar tidak dikenal. Impor tidak membuat satuan baru.',
            );
        }

        // --- Satuan kemasan ----------------------------------------------
        $packCode = self::normalizeCode($raw['satuan_kemasan'] ?? '');
        $packUnit = null;

        if ($packCode !== '') {
            $packUnit = $units[$packCode] ?? null;

            if ($packUnit === null) {
                $errors[] = $this->error(
                    $line,
                    ProductImportColumns::headerFor('satuan_kemasan'),
                    $raw['satuan_kemasan'] ?? '',
                    'UNIT_UNKNOWN',
                    'Satuan kemasan tidak dikenal. Impor tidak membuat satuan baru.',
                );
            } elseif ($baseCode !== '' && $packCode === $baseCode) {
                $errors[] = $this->error(
                    $line,
                    ProductImportColumns::headerFor('satuan_kemasan'),
                    $raw['satuan_kemasan'] ?? '',
                    'PACK_UNIT_SAME_AS_BASE',
                    'Satuan kemasan tidak boleh sama dengan satuan dasar.',
                );
            }
        }

        // --- Faktor konversi ---------------------------------------------
        $rawFactor = trim($raw['faktor_konversi'] ?? '');
        $factor = null;
        $factorColumn = ProductImportColumns::headerFor('faktor_konversi');

        if ($packCode !== '' && $rawFactor === '') {
            $errors[] = $this->error($line, $factorColumn, '', 'CONVERSION_FACTOR_REQUIRED', 'Faktor konversi wajib bila satuan kemasan diisi.');
        } elseif ($rawFactor !== '') {
            // Faktor konversi disimpan sebagai bilangan bulat mentah, bukan
            // skala desimal: FT-02 menolak "12.000000" karena bukan bilangan
            // bulat, dan aturan FT-02 tidak boleh dilonggarkan di sini.
            $parsed = preg_match('/^-?\d+$/', $rawFactor) === 1 ? $rawFactor : null;

            if ($parsed === null) {
                $errors[] = $this->error(
                    $line,
                    $factorColumn,
                    $rawFactor,
                    'CONVERSION_FACTOR_INVALID',
                    'Faktor konversi harus bilangan bulat tanpa pemisah ribuan, misalnya 12.',
                );
            } elseif (str_starts_with($parsed, '-') || (int) $parsed <= 0) {
                $errors[] = $this->error($line, $factorColumn, $rawFactor, 'CONVERSION_FACTOR_INVALID', 'Faktor konversi harus lebih besar dari nol.');
            } elseif ((int) $parsed === 1 && $packCode !== '') {
                // Aturan FT-02: satuan kemasan dengan faktor 1 bukan kemasan.
                $errors[] = $this->error($line, $factorColumn, $rawFactor, 'CONVERSION_FACTOR_INVALID', 'Faktor konversi satuan kemasan harus lebih dari 1.');
            } else {
                $factor = $parsed;
            }
        }

        // --- Harga beli acuan --------------------------------------------
        $purchasePrice = $this->parseMoney($line, $raw['harga_beli_acuan'] ?? '', 'harga_beli_acuan', 'PURCHASE_PRICE_INVALID', $errors);

        // --- Harga jual ---------------------------------------------------
        $salePrice = $this->parseMoney($line, $raw['harga_jual'] ?? '', 'harga_jual', 'SALE_PRICE_INVALID', $errors);

        // --- Stok minimum -------------------------------------------------
        $rawMinimum = trim($raw['stok_minimum'] ?? '');
        $minimum = '0.000000';

        if ($rawMinimum !== '') {
            $parsed = self::parseDecimal($rawMinimum, self::QTY_SCALE);

            if ($parsed === null) {
                $errors[] = $this->error(
                    $line,
                    ProductImportColumns::headerFor('stok_minimum'),
                    $rawMinimum,
                    'MINIMUM_STOCK_INVALID',
                    'Stok minimum harus angka tanpa pemisah ribuan, maksimal '.self::QTY_SCALE.' desimal.',
                );
            } elseif (str_starts_with($parsed, '-')) {
                $errors[] = $this->error($line, ProductImportColumns::headerFor('stok_minimum'), $rawMinimum, 'MINIMUM_STOCK_INVALID', 'Stok minimum tidak boleh negatif.');
            } else {
                $minimum = $parsed;
            }
        }

        if ($errors !== []) {
            return null;
        }

        return [
            'sku' => $sku,
            'name' => $name,
            'category_id' => $categoryId ?? '',
            'base_unit_id' => $baseUnit['id'],
            'pack_unit_id' => $packUnit['id'] ?? '',
            'conversion_factor' => $factor ?? '',
            'purchase_price' => $purchasePrice ?? '0.0000',
            'sale_price' => $salePrice ?? '0.0000',
            'minimum_stock' => $minimum,
        ];
    }

    /**
     * Normalisasi SKU mengikuti aturan FT-02: trim dan NFC, **tanpa** mengubah
     * huruf besar-kecil. FT-02 menganggap `abc` dan `ABC` berbeda; menyeragamkan
     * case di sini akan membuat impor menolak SKU yang sah atau menerima SKU
     * yang akan bentrok hanya karena beda case.
     */
    public static function normalizeSku(string $sku): string
    {
        return self::normalizeText($sku);
    }

    /**
     * Referensi dinormalisasi menjadi huruf kecil untuk pencocokan, karena nama
     * kategori dan kode satuan dibaca manusia dan tidak menyimpan informasi
     * case yang berarti.
     */
    public static function normalizeCode(string $code): string
    {
        return mb_strtolower(self::normalizeText($code), 'UTF-8');
    }

    /**
     * Trim, Unicode NFC, dan buang karakter kontrol di tepi.
     */
    public static function normalizeText(string $value): string
    {
        $value = trim($value);

        if (class_exists(\Normalizer::class)) {
            $normalized = \Normalizer::normalize($value, \Normalizer::FORM_C);

            if ($normalized !== false) {
                $value = $normalized;
            }
        }

        return $value;
    }

    /**
     * Apakah teks memuat karakter tak terlihat yang dapat menyamarkan SKU.
     */
    public static function hasInvisible(string $value): bool
    {
        return preg_match('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}\x{00A0}]/u', $value) === 1
            || preg_match('/[\x00-\x1F\x7F]/', $value) === 1;
    }

    /**
     * Parse angka kanonik: digit, titik desimal, tanda minus di depan.
     *
     * Format ambigu **ditolak**, bukan ditebak. `1.500` dan `1,5` tidak
     * diterima karena tidak dapat dipastikan apakah berarti seribu lima ratus,
     * satu setengah, atau satu koma lima.
     *
     * @return string|null Nilai ternormalisasi pada skala tertentu, atau null.
     */
    public static function parseDecimal(string $raw, int $scale): ?string
    {
        $value = trim($raw);

        if ($value === '') {
            return null;
        }

        // Pemisah ribuan dan desimal koma: ambigu, tidak diterima.
        if (str_contains($value, ',')) {
            return null;
        }

        if (! preg_match('/^-?\d+(\.\d+)?$/', $value)) {
            return null;
        }

        // Bentuk `1.500` ambigu: dapat berarti seribu lima ratus dengan
        // pemisah ribuan, atau satu setengah. Untuk kolom harga berskala 4
        // keduanya berbeda jauh, sehingga nilainya tidak ditebak.
        //
        // Aturan ini hanya untuk kolom bernilai (harga, kuantitas). Faktor
        // konversi (`$scale === 0`) tidak memakai titik desimal sama sekali.
        if ($scale > 0 && preg_match('/^-?\d+\.\d{3}$/', $value) === 1) {
            return null;
        }

        [$integer, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        if ($fraction !== '' && strlen(rtrim($fraction, '0')) > $scale) {
            return null;
        }

        $negative = str_starts_with($integer, '-');
        $integer = ltrim($integer, '-');

        if ($integer === '') {
            $integer = '0';
        }

        // nol di depan dibuang, bukan dibatasi panjangnya: 000123 sah.
        $integer = ltrim($integer, '0');
        $integer = $integer === '' ? '0' : $integer;

        $fraction = str_pad(substr($fraction, 0, $scale), $scale, '0');
        $result = $integer.'.'.$fraction;

        if ($negative && bccomp($result, '0', $scale) !== 0) {
            $result = '-'.$result;
        }

        return $result;
    }

    /**
     * @param  array<int, array{line: int, column: ?string, value: ?string, code: string, message: string}>  $errors
     */
    private function parseMoney(int $line, string $raw, string $key, string $code, array &$errors): ?string
    {
        $value = trim($raw);

        if ($value === '') {
            return '0.0000';
        }

        $column = ProductImportColumns::headerFor($key);

        $parsed = self::parseDecimal($value, self::PRICE_SCALE);

        if ($parsed === null) {
            $errors[] = $this->error(
                $line,
                $column,
                $value,
                $code,
                'Nilai harus angka tanpa pemisah ribuan, maksimal '.self::PRICE_SCALE.' desimal.',
            );

            return null;
        }

        if (str_starts_with($parsed, '-')) {
            $errors[] = $this->error($line, $column, $value, $code, 'Nilai tidak boleh negatif.');

            return null;
        }

        return $parsed;
    }

    /**
     * Kategori dicari berdasarkan **nama**, bukan kode: tabel `categories`
     * FT-02 tidak memiliki kolom kode, dan unique index-nya
     * `(business_id, name)`.
     *
     * Soft delete dihormati: kategori terhapus bukan referensi yang sah,
     * karena produk baru tidak boleh menunjuk baris yang sudah dihapus.
     *
     * @return array<string, string> nama kategori ternormalisasi → id
     */
    private function categoryMap(User $actor): array
    {
        $map = [];

        Category::query()
            ->where('business_id', $actor->business_id)
            ->whereNull('deleted_at')
            ->select(['id', 'name'])
            ->orderBy('name')
            ->cursor()
            ->each(function (Category $category) use (&$map): void {
                $map[self::normalizeCode((string) $category->name)] = (string) $category->id;
            });

        return $map;
    }

    /**
     * @return array<string, array{id: string}>
     */
    private function unitMap(User $actor): array
    {
        $map = [];

        // Satuan punya `code`; soft delete dihormati seperti kategori.
        Unit::query()
            ->where('business_id', $actor->business_id)
            ->whereNull('deleted_at')
            ->select(['id', 'code'])
            ->orderBy('code')
            ->cursor()
            ->each(function (Unit $unit) use (&$map): void {
                $map[self::normalizeCode((string) $unit->code)] = ['id' => (string) $unit->id];
            });

        return $map;
    }

    /**
     * SKU yang sudah ada, termasuk produk nonaktif.
     *
     * Produk nonaktif tetap menempati SKU-nya: FT-02 tidak memakai soft delete
     * dan unique index mencakup baris nonaktif, jadi menerimanya pada preview
     * hanya akan gagal saat posting.
     *
     * @return array<string, int>
     */
    private function existingSkuSet(User $actor): array
    {
        $set = [];

        Product::query()
            ->where('business_id', $actor->business_id)
            ->select(['id', 'sku'])
            ->orderBy('id')
            ->cursor()
            ->each(function (Product $product) use (&$set): void {
                $set[self::normalizeSku((string) $product->sku)] = 1;
            });

        return $set;
    }

    /**
     * @return array{line: int, column: ?string, value: ?string, code: string, message: string}
     */
    private function error(int $line, ?string $column, ?string $value, string $code, string $message): array
    {
        return [
            'line' => $line,
            'column' => $column,
            // Nilai dikembalikan apa adanya tetapi dipotong agar pesan tidak
            // membawa sel sangat panjang ke UI.
            'value' => $value === null ? null : mb_substr($value, 0, 80, 'UTF-8'),
            'code' => $code,
            'message' => $message,
        ];
    }
}
