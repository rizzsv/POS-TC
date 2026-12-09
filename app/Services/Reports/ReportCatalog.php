<?php

namespace App\Services\Reports;

/**
 * Katalog tujuh laporan FT-18.
 *
 * Handbook v2.0 halaman 10 menetapkan tepat tujuh kategori laporan. Daftar ini
 * adalah satu-satunya sumber kebenaran untuk: kode rute, judul, kolom, dan
 * filter yang relevan. Tidak ada laporan lain yang boleh ditambahkan tanpa
 * keputusan Project Owner baru.
 *
 * Laporan yang **tidak** ada di sini dan tidak boleh dibuat: shift kasir,
 * opname, adjustment, transfer antarlokasi, piutang, utang, retur/void/refund,
 * approval, invoice pemasok, purchase order, goods receipt terpisah,
 * rekonsiliasi kas fisik. Semuanya dihapus dari scope v2.0.
 *
 * Kolom bertanda `hpp` adalah kolom HPP/laba. Kolom itu hanya dikirim kepada
 * pemegang izin baca laporan yang sah, dan dipotong di service — bukan
 * disembunyikan di frontend.
 */
final class ReportCatalog
{
    public const SALES = 'penjualan';

    public const PURCHASES = 'pembelian';

    public const STOCK_VALUE = 'stok';

    public const STOCK_CARD = 'kartu-stok';

    public const PROFIT = 'laba';

    public const EXPENSES = 'biaya';

    public const CASH = 'kas';

    /**
     * Tujuh kategori, berurutan sesuai Handbook v2.0.
     *
     * `filters` berisi kunci filter yang dipakai laporan. `hpp` true berarti
     * laporan memuat kolom HPP/margin yang harus dipotong bagi pengguna tanpa
     * hak. `location_wide_note` menjelaskan bahwa filter lokasi tidak
     * menyempitkan datanya (keputusan R2 untuk biaya).
     *
     * @var array<string, array{
     *     title: string,
     *     note: string,
     *     filters: array<int, string>,
     *     hpp: bool,
     *     location_wide_note: ?string
     * }>
     */
    public const REPORTS = [
        self::SALES => [
            'title' => 'Penjualan dan Rinciannya',
            'note' => 'Nilai dari transaksi tersimpan beserta snapshot harga dan satuan. Tanpa diskon, retur, atau pelanggan.',
            'filters' => ['location', 'product', 'category', 'cashier', 'payment_method'],
            'hpp' => true,
            'location_wide_note' => null,
        ],
        self::PURCHASES => [
            'title' => 'Pembelian / Barang Masuk',
            'note' => 'Nilai perolehan termasuk ongkir yang dialokasikan. Tanpa PO, invoice pemasok, atau utang.',
            'filters' => ['location', 'supplier', 'product', 'category'],
            'hpp' => true,
            'location_wide_note' => null,
        ],
        self::STOCK_VALUE => [
            'title' => 'Saldo dan Nilai Stok',
            'note' => 'Nilai Stok Saat Ini — kondisi persediaan saat ini, bukan nilai historis pada tanggal filter.',
            'filters' => ['location', 'product', 'category'],
            'hpp' => true,
            'location_wide_note' => null,
        ],
        self::STOCK_CARD => [
            'title' => 'Kartu Stok',
            'note' => 'Mutasi dari pembelian dan penjualan saja. Tanpa opname, adjustment, atau transfer.',
            'filters' => ['location', 'product'],
            'hpp' => true,
            'location_wide_note' => null,
        ],
        self::PROFIT => [
            'title' => 'Laba Kotor dan Laba Operasional',
            'note' => 'Penjualan neto − HPP; laba kotor − biaya operasional dibayar. Bukan laba setelah pajak.',
            'filters' => ['location'],
            'hpp' => true,
            // R2: biaya tidak punya location_id.
            'location_wide_note' => 'Biaya operasional belum dapat dipisahkan per lokasi. Nilai biaya dan laba operasional mencakup seluruh business, bukan hanya lokasi yang dipilih.',
        ],
        self::EXPENSES => [
            'title' => 'Biaya Operasional',
            'note' => 'Hanya biaya yang sudah dibayar. Pembelian barang dagang bukan biaya operasional.',
            'filters' => ['category', 'account'],
            'hpp' => false,
            'location_wide_note' => 'Biaya operasional tidak memiliki lokasi. Angka pada laporan ini selalu mencakup seluruh business.',
        ],
        self::CASH => [
            'title' => 'Mutasi Kas / Bank',
            'note' => 'Saldo awal, penerimaan penjualan, pembayaran pembelian, dan biaya dibayar. Transfer internal tidak ada dalam scope ini.',
            'filters' => ['account'],
            'hpp' => false,
            'location_wide_note' => null,
        ],
    ];

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_keys(self::REPORTS);
    }

    public static function has(string $report): bool
    {
        return isset(self::REPORTS[$report]);
    }

    /**
     * Judul laporan, atau kode mentah bila kode tidak dikenal.
     */
    public static function title(string $report): string
    {
        return self::REPORTS[$report]['title'] ?? $report;
    }

    /**
     * @return array{title: string, note: string, filters: array<int, string>, hpp: bool, location_wide_note: ?string}
     */
    public static function definition(string $report): array
    {
        return self::REPORTS[$report];
    }

    /**
     * Pemetaan kunci filter ke nama tampilan untuk metadata ekspor.
     *
     * @return array<string, string>
     */
    public static function filterLabels(): array
    {
        return [
            'location' => 'Lokasi',
            'product' => 'Barang',
            'category' => 'Kategori',
            'cashier' => 'Kasir',
            'payment_method' => 'Metode bayar',
            'supplier' => 'Pemasok',
            'account' => 'Akun kas/bank',
        ];
    }

    /**
     * Daftar katalog untuk halaman Inertia: kode, judul, dan catatan.
     *
     * @return array<int, array{key: string, title: string, note: string}>
     */
    public static function index(): array
    {
        $rows = [];

        foreach (self::REPORTS as $key => $definition) {
            $rows[] = [
                'key' => $key,
                'title' => $definition['title'],
                'note' => $definition['note'],
            ];
        }

        return $rows;
    }
}
