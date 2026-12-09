<?php

namespace App\Services\Import;

/**
 * Definisi kolom template impor master barang (FT-19).
 *
 * Satu definisi dipakai bersama oleh template unduhan, parser, validator, dan
 * penulis data. Tidak ada daftar kolom kedua di tempat lain: kalau ada,
 * template dan parser dapat menyimpang dan file yang diunduh sistem sendiri
 * akan ditolak.
 *
 * **Satu baris = satu produk beserta satuan dasarnya**, ditambah paling banyak
 * satu satuan kemasan. Model ini mengikuti FT-02, yang menolak faktor konversi
 * 1 untuk satuan kemasan dan menyimpan konversi per (produk, satuan).
 *
 * Setiap kolom punya tempat penyimpanan yang terbukti:
 *
 * | Kolom             | Tabel / kolom                          |
 * | ----------------- | -------------------------------------- |
 * | sku               | products.sku                           |
 * | nama              | products.name                          |
 * | kategori          | categories.name → products.category_id |
 * | satuan_dasar      | units.code → products.base_unit_id     |
 * | satuan_kemasan    | units.code → product_units.unit_id     |
 * | faktor_konversi   | product_units.conversion_factor        |
 * | harga_beli_acuan  | product_units.purchase_price           |
 * | harga_jual        | product_units.sale_price               |
 * | stok_minimum      | products.minimum_stock                 |
 *
 * Kolom yang **tidak** ada di template karena tidak punya tempat penyimpanan
 * atau di luar scope v2.0: barcode, pelanggan, pemasok, saldo stok, HPP,
 * nilai persediaan.
 */
final class ProductImportColumns
{
    /**
     * Urutan kolom kanonik pada template dan parser.
     *
     * @var array<int, array{key: string, header: string, required: bool, note: string}>
     */
    public const COLUMNS = [
        [
            'key' => 'sku',
            'header' => 'sku',
            'required' => true,
            'note' => 'Kode barang, maks 80 karakter, unik dalam satu business. Ditulis sebagai teks; awalan nol dipertahankan.',
        ],
        [
            'key' => 'nama',
            'header' => 'nama',
            'required' => true,
            'note' => 'Nama barang, maks 200 karakter.',
        ],
        [
            'key' => 'kategori',
            'header' => 'kategori',
            'required' => false,
            'note' => 'Nama kategori yang sudah ada, persis seperti pada daftar kategori. Kosong berarti tanpa kategori. Kategori baru tidak dibuat.',
        ],
        [
            'key' => 'satuan_dasar',
            'header' => 'satuan_dasar',
            'required' => true,
            'note' => 'Kode satuan dasar yang sudah ada, misalnya PCS.',
        ],
        [
            'key' => 'satuan_kemasan',
            'header' => 'satuan_kemasan',
            'required' => false,
            'note' => 'Kode satuan kemasan yang sudah ada, misalnya DUS. Kosong berarti tidak ada satuan kemasan.',
        ],
        [
            'key' => 'faktor_konversi',
            'header' => 'faktor_konversi',
            'required' => false,
            'note' => 'Jumlah satuan dasar dalam satu satuan kemasan, bilangan bulat > 1. Wajib bila satuan_kemasan diisi.',
        ],
        [
            'key' => 'harga_beli_acuan',
            'header' => 'harga_beli_acuan',
            'required' => false,
            'note' => 'Harga beli acuan satuan dasar. Format 1234.5678 tanpa pemisah ribuan. Kosong berarti 0.',
        ],
        [
            'key' => 'harga_jual',
            'header' => 'harga_jual',
            'required' => false,
            'note' => 'Harga jual satuan dasar. Format 1234.5678 tanpa pemisah ribuan. Kosong berarti 0.',
        ],
        [
            'key' => 'stok_minimum',
            'header' => 'stok_minimum',
            'required' => false,
            'note' => 'Batas minimum stok dalam satuan dasar, maks 6 desimal. Kosong berarti 0.',
        ],
    ];

    /**
     * Delimiter kanonik.
     *
     * Titik koma dipilih, bukan koma: Excel dengan wilayah Indonesia memakai
     * `;` sebagai pemisah daftar, sehingga file yang disimpan dari Excel akan
     * memakai titik koma. File berpemisah koma tetap diterima karena deteksi
     * berbasis header (lihat `detectDelimiter`).
     */
    public const DELIMITER = ';';

    /**
     * Delimiter alternatif yang dideteksi lewat header, bukan ditebak.
     */
    public const ALTERNATE_DELIMITER = ',';

    /**
     * @return array<int, string>
     */
    public static function headers(): array
    {
        return array_map(static fn (array $c): string => $c['header'], self::COLUMNS);
    }

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_map(static fn (array $c): string => $c['key'], self::COLUMNS);
    }

    /**
     * @return array<int, string>
     */
    public static function requiredHeaders(): array
    {
        $headers = [];

        foreach (self::COLUMNS as $column) {
            if ($column['required']) {
                $headers[] = $column['header'];
            }
        }

        return $headers;
    }

    /**
     * Header kanonik untuk key tertentu.
     */
    public static function headerFor(string $key): string
    {
        foreach (self::COLUMNS as $column) {
            if ($column['key'] === $key) {
                return $column['header'];
            }
        }

        return $key;
    }

    /**
     * Baris header tunggal untuk file template.
     */
    public static function templateLine(): string
    {
        return implode(self::DELIMITER, self::headers());
    }
}
