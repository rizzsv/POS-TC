<?php

namespace App\Services\Reports;

use App\Models\Account;
use App\Models\CashMovement;
use App\Models\Category;
use App\Models\Expense;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\PurchaseDocument;
use App\Models\PurchaseItem;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CashService;
use App\Services\DashboardService;
use App\Services\Inventory\InventoryMath;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Data tujuh laporan FT-18.
 *
 * Dua prinsip yang dijaga di sini:
 *
 * 1. **Tidak ada definisi KPI kedua.** Nilai yang sudah didefinisikan FT-17
 *    (penjualan, HPP, laba kotor, biaya, laba operasional, pembelian, nilai
 *    stok, arus kas) selalu diambil lewat `DashboardService`, bukan dihitung
 *    ulang. Kalau definisinya berubah di FT-17, laporan ikut berubah; tidak ada
 *    dua sumber kebenaran yang dapat berselisih.
 *
 * 2. **Snapshot, bukan master.** Harga, satuan, dan HPP pada laporan penjualan
 *    dan pembelian dibaca dari kolom `*_snapshot`. Perubahan master hari ini
 *    tidak boleh mengubah laporan kemarin.
 *
 * Halaman dan pembuat berkas memakai kelas ini dengan filter yang sama, jadi
 * isi CSV/XLSX/PDF selalu identik dengan yang tampil di layar.
 */
class ReportService
{
    public function __construct(
        private readonly DashboardService $dashboard,
        private readonly CashService $cash,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function run(string $report, User $actor, ReportFilters $filters): array
    {
        $data = match ($report) {
            ReportCatalog::SALES => $this->sales($actor, $filters),
            ReportCatalog::PURCHASES => $this->purchases($actor, $filters),
            ReportCatalog::STOCK_VALUE => $this->stockValue($actor, $filters),
            ReportCatalog::STOCK_CARD => $this->stockCard($actor, $filters),
            ReportCatalog::PROFIT => $this->profit($actor, $filters),
            ReportCatalog::EXPENSES => $this->expenses($actor, $filters),
            ReportCatalog::CASH => $this->cashMovements($actor, $filters),
            default => throw new \InvalidArgumentException("Laporan tidak dikenal: {$report}"),
        };

        // Saldo berjalan butuh seluruh baris berurutan, jadi dihitung setelah
        // query selesai — bukan per baris di dalam loop query.
        if ($report === ReportCatalog::CASH) {
            $data['rows'] = $this->withRunningBalance($data['rows'], $actor, $filters);
        }

        return $data;
    }

    /**
     * Kolom tabel per laporan.
     *
     * @return array<int, array{key: string, label: string, align: string, hpp: bool}>
     */
    public function columns(string $report): array
    {
        $columns = match ($report) {
            ReportCatalog::SALES => [
                ['key' => 'document_number', 'label' => 'Nomor', 'align' => 'left', 'hpp' => false],
                ['key' => 'transaction_date', 'label' => 'Tanggal', 'align' => 'left', 'hpp' => false],
                ['key' => 'cashier', 'label' => 'Kasir', 'align' => 'left', 'hpp' => false],
                ['key' => 'sku', 'label' => 'SKU', 'align' => 'left', 'hpp' => false],
                ['key' => 'product_name', 'label' => 'Barang', 'align' => 'left', 'hpp' => false],
                ['key' => 'unit_name', 'label' => 'Satuan', 'align' => 'left', 'hpp' => false],
                ['key' => 'quantity', 'label' => 'Qty', 'align' => 'right', 'hpp' => false],
                ['key' => 'unit_price', 'label' => 'Harga', 'align' => 'right', 'hpp' => false],
                ['key' => 'line_total', 'label' => 'Nilai baris', 'align' => 'right', 'hpp' => false],
                ['key' => 'payment_method', 'label' => 'Metode bayar', 'align' => 'left', 'hpp' => false],
                ['key' => 'hpp_total', 'label' => 'HPP', 'align' => 'right', 'hpp' => true],
                ['key' => 'margin', 'label' => 'Margin', 'align' => 'right', 'hpp' => true],
            ],
            ReportCatalog::PURCHASES => [
                ['key' => 'document_number', 'label' => 'Nomor', 'align' => 'left', 'hpp' => false],
                ['key' => 'transaction_date', 'label' => 'Tanggal', 'align' => 'left', 'hpp' => false],
                ['key' => 'supplier', 'label' => 'Pemasok', 'align' => 'left', 'hpp' => false],
                ['key' => 'location', 'label' => 'Lokasi', 'align' => 'left', 'hpp' => false],
                ['key' => 'sku', 'label' => 'SKU', 'align' => 'left', 'hpp' => false],
                ['key' => 'product_name', 'label' => 'Barang', 'align' => 'left', 'hpp' => false],
                ['key' => 'unit_name', 'label' => 'Satuan', 'align' => 'left', 'hpp' => false],
                ['key' => 'quantity', 'label' => 'Qty', 'align' => 'right', 'hpp' => false],
                ['key' => 'unit_cost', 'label' => 'Harga beli', 'align' => 'right', 'hpp' => false],
                ['key' => 'shipping_allocated', 'label' => 'Ongkir alokasi', 'align' => 'right', 'hpp' => true],
                ['key' => 'acquisition_value', 'label' => 'Nilai perolehan', 'align' => 'right', 'hpp' => true],
            ],
            ReportCatalog::STOCK_VALUE => [
                ['key' => 'sku', 'label' => 'SKU', 'align' => 'left', 'hpp' => false],
                ['key' => 'product_name', 'label' => 'Barang', 'align' => 'left', 'hpp' => false],
                ['key' => 'category', 'label' => 'Kategori', 'align' => 'left', 'hpp' => false],
                ['key' => 'location', 'label' => 'Lokasi', 'align' => 'left', 'hpp' => false],
                ['key' => 'quantity', 'label' => 'Saldo', 'align' => 'right', 'hpp' => false],
                ['key' => 'unit_name', 'label' => 'Satuan', 'align' => 'left', 'hpp' => false],
                ['key' => 'average_unit_cost', 'label' => 'HPP rata-rata', 'align' => 'right', 'hpp' => true],
                ['key' => 'inventory_value', 'label' => 'Nilai Stok Saat Ini', 'align' => 'right', 'hpp' => true],
            ],
            ReportCatalog::STOCK_CARD => [
                ['key' => 'posted_at', 'label' => 'Waktu', 'align' => 'left', 'hpp' => false],
                ['key' => 'source_reference', 'label' => 'Sumber', 'align' => 'left', 'hpp' => false],
                ['key' => 'movement_type', 'label' => 'Jenis', 'align' => 'left', 'hpp' => false],
                ['key' => 'quantity_in', 'label' => 'Masuk', 'align' => 'right', 'hpp' => false],
                ['key' => 'quantity_out', 'label' => 'Keluar', 'align' => 'right', 'hpp' => false],
                ['key' => 'quantity_after', 'label' => 'Saldo', 'align' => 'right', 'hpp' => false],
                ['key' => 'inventory_value_after', 'label' => 'Nilai setelah', 'align' => 'right', 'hpp' => true],
            ],
            ReportCatalog::PROFIT => [
                // Seluruh baris laporan ini adalah HPP dan laba. Kedua kolom
                // ditandai HPP agar laporan terpotong habis bagi pemohon yang
                // tidak berhak.
                ['key' => 'label', 'label' => 'Komponen', 'align' => 'left', 'hpp' => true],
                ['key' => 'amount', 'label' => 'Nilai', 'align' => 'right', 'hpp' => true],
            ],
            ReportCatalog::EXPENSES => [
                ['key' => 'document_number', 'label' => 'Nomor', 'align' => 'left', 'hpp' => false],
                ['key' => 'paid_at', 'label' => 'Dibayar', 'align' => 'left', 'hpp' => false],
                ['key' => 'category', 'label' => 'Kategori', 'align' => 'left', 'hpp' => false],
                ['key' => 'description', 'label' => 'Keterangan', 'align' => 'left', 'hpp' => false],
                ['key' => 'account', 'label' => 'Akun kas/bank', 'align' => 'left', 'hpp' => false],
                ['key' => 'amount', 'label' => 'Nominal', 'align' => 'right', 'hpp' => false],
            ],
            ReportCatalog::CASH => [
                ['key' => 'occurred_at', 'label' => 'Waktu', 'align' => 'left', 'hpp' => false],
                ['key' => 'account', 'label' => 'Akun', 'align' => 'left', 'hpp' => false],
                ['key' => 'source_type', 'label' => 'Sumber', 'align' => 'left', 'hpp' => false],
                ['key' => 'notes', 'label' => 'Keterangan', 'align' => 'left', 'hpp' => false],
                ['key' => 'inflow', 'label' => 'Masuk', 'align' => 'right', 'hpp' => false],
                ['key' => 'outflow', 'label' => 'Keluar', 'align' => 'right', 'hpp' => false],
                ['key' => 'balance_after', 'label' => 'Saldo akun', 'align' => 'right', 'hpp' => false],
            ],
            default => throw new \InvalidArgumentException("Laporan tidak dikenal: {$report}"),
        };

        return $columns;
    }

    /**
     * Total yang ditampilkan di bawah tabel.
     *
     * @param  array<int, array<string, string>>  $rows
     * @return array<int, array{label: string, value: string}>
     */
    public function totals(string $report, array $rows, User $actor, ReportFilters $filters): array
    {
        $summary = $this->dashboard->summary($actor, $filters->from, $filters->to, $filters->locationId);

        return match ($report) {
            ReportCatalog::SALES => [
                ['label' => 'Total penjualan', 'value' => $summary['sales']['net']],
                ['label' => 'Total HPP', 'value' => $summary['sales_hpp']],
                ['label' => 'Laba kotor', 'value' => $summary['gross_profit']],
            ],
            ReportCatalog::PURCHASES => [
                ['label' => 'Total pembelian', 'value' => $summary['purchases']],
            ],
            ReportCatalog::STOCK_VALUE => [
                ['label' => 'Nilai Stok Saat Ini', 'value' => $summary['stock_value']],
            ],
            ReportCatalog::STOCK_CARD => [
                ['label' => 'Jumlah mutasi', 'value' => (string) count($rows)],
            ],
            ReportCatalog::PROFIT => [
                ['label' => 'Laba operasional', 'value' => $summary['operating_profit']],
            ],
            ReportCatalog::EXPENSES => [
                ['label' => 'Total biaya operasional', 'value' => $summary['operational_cost']],
            ],
            ReportCatalog::CASH => [
                ['label' => 'Arus kas usaha (neto)', 'value' => $summary['cash_flow']['net']],
            ],
            default => throw new \InvalidArgumentException("Laporan tidak dikenal: {$report}"),
        };
    }

    /**
     * Jumlah baris tanpa memuat datanya. Dipakai untuk memilih jalur ekspor
     * sinkron atau antrean.
     */
    public function rowCount(string $report, User $actor, ReportFilters $filters): int
    {
        return match ($report) {
            ReportCatalog::SALES => $this->salesRows($actor, $filters)->count(),
            ReportCatalog::PURCHASES => $this->purchaseRows($actor, $filters)->count(),
            ReportCatalog::STOCK_VALUE => $this->stockValueRows($actor, $filters)->count(),
            ReportCatalog::STOCK_CARD => $this->stockCardRows($actor, $filters)->count(),
            ReportCatalog::PROFIT => 5,
            ReportCatalog::EXPENSES => $this->expenseRows($actor, $filters)->count(),
            ReportCatalog::CASH => $this->cashRows($actor, $filters)->count(),
            default => throw new \InvalidArgumentException("Laporan tidak dikenal: {$report}"),
        };
    }

    /**
     * Baris laporan sebagai generator, dibaca lewat cursor.
     *
     * Cursor dipakai, bukan `get()`: pembuat berkas CSV berhenti di sekitar satu
     * model pada satu waktu, sehingga ekspor puluhan ribu baris tidak memuat
     * seluruh hasil ke memori.
     *
     * @return \Generator<int, array<string, string>>
     */
    public function rowsCursor(string $report, User $actor, ReportFilters $filters): \Generator
    {
        $query = $this->rowQuery($report, $actor, $filters);

        if ($query === null) {
            throw new \InvalidArgumentException("Laporan {$report} tidak punya daftar baris.");
        }

        foreach ($query->cursor() as $model) {
            yield $this->mapModels($report, [$model])[0];
        }
    }

    /**
     * Query baris untuk laporan berbentuk daftar. Null untuk laporan agregat.
     */
    private function rowQuery(string $report, User $actor, ReportFilters $filters): ?Builder
    {
        return match ($report) {
            ReportCatalog::SALES => $this->salesRows($actor, $filters),
            ReportCatalog::PURCHASES => $this->purchaseRows($actor, $filters),
            ReportCatalog::STOCK_VALUE => $this->stockValueRows($actor, $filters),
            ReportCatalog::STOCK_CARD => $this->stockCardRows($actor, $filters),
            ReportCatalog::EXPENSES => $this->expenseRows($actor, $filters),
            ReportCatalog::CASH => $this->cashRows($actor, $filters),
            default => null,
        };
    }

    // ------------------------------------------------------- laporan 1

    /**
     * @return array<string, mixed>
     */
    private function sales(User $actor, ReportFilters $filters): array
    {
        $rows = $this->mapModels(ReportCatalog::SALES, $this->salesRows($actor, $filters)->get()->all());

        return ['rows' => $rows];
    }

    /**
     * Baris penjualan = baris item, karena satu baris laporan mewakili satu
     * barang terjual: nomor, kasir, produk, satuan, qty, harga.
     *
     * Harga dan HPP dibaca dari snapshot item; nomor, tanggal, dan kasir dari
     * dokumen penjualan. Metode bayar diambil dari pembayaran pertama karena
     * laporan ringkas hanya butuh satu label per penjualan.
     *
     * @return Builder<SaleItem>
     */
    private function salesRows(User $actor, ReportFilters $filters): Builder
    {
        $saleIds = $this->dashboard
            ->salesQuery($actor, $filters->from, $filters->to, $filters->locationId)
            ->when($filters->extra('cashier') !== null, fn (Builder $q) => $q->where('created_by', $filters->extra('cashier')))
            ->select('id');

        $query = SaleItem::query()
            ->whereIn('sale_items.sale_id', $saleIds)
            ->when($filters->extra('product') !== null, fn (Builder $q) => $q->where('sale_items.product_id', $filters->extra('product')))
            ->when($filters->extra('category') !== null, fn (Builder $q) => $q->whereIn(
                'sale_items.product_id',
                Product::query()->where('category_id', $filters->extra('category'))->select('id'),
            ))
            ->when($filters->extra('payment_method') !== null, fn (Builder $q) => $q->whereIn(
                'sale_items.sale_id',
                SalePayment::query()
                    ->where('payment_method_id', $filters->extra('payment_method'))
                    ->select('sale_id'),
            ));

        return $this->withSaleContext($query);
    }

    /**
     * Menambahkan kolom dari dokumen penjualan induknya agar satu baris sudah
     * lengkap tanpa query per baris (N+1).
     *
     * @param  Builder<SaleItem>  $query
     * @return Builder<SaleItem>
     */
    private function withSaleContext(Builder $query): Builder
    {
        return $query
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->leftJoin('users', 'users.id', '=', 'sales.created_by')
            // Satu label metode bayar per penjualan. `min()` tidak tersedia
            // untuk uuid pada PostgreSQL, jadi pembayaran pertama diambil lewat
            // subquery NOT EXISTS — hanya pembayaran tanpa pendahulu.
            ->leftJoin('sale_payments', function ($join): void {
                $join->on('sale_payments.sale_id', '=', 'sales.id')
                    ->whereNotExists(function ($sub): void {
                        $sub->select(\DB::raw(1))
                            ->from('sale_payments as earlier')
                            ->whereColumn('earlier.sale_id', 'sales.id')
                            ->whereColumn('earlier.id', '<', 'sale_payments.id');
                    });
            })
            ->leftJoin('payment_methods', 'payment_methods.id', '=', 'sale_payments.payment_method_id')
            ->select([
                'sale_items.id as row_id',
                'sales.document_number as document_number',
                'sales.transaction_date as transaction_date',
                'users.name as cashier',
                'sale_items.sku_snapshot as sku',
                'sale_items.product_name_snapshot as product_name',
                'sale_items.unit_name_snapshot as unit_name',
                'sale_items.quantity as quantity',
                'sale_items.unit_price_snapshot as unit_price',
                'sale_items.line_total as line_total',
                'sale_items.hpp_total_snapshot as hpp_total',
                'payment_methods.name as payment_method',
            ])
            ->orderBy('sales.transaction_date')
            ->orderBy('sales.document_number');
    }

    // ------------------------------------------------------- laporan 2

    /**
     * @return array<string, mixed>
     */
    private function purchases(User $actor, ReportFilters $filters): array
    {
        return ['rows' => $this->mapModels(ReportCatalog::PURCHASES, $this->purchaseRows($actor, $filters)->get()->all())];
    }

    /**
     * Ongkir dialokasikan proporsional terhadap nilai beli baris, memakai
     * aturan yang sama dengan FT-05: sisa pembulatan ditempatkan pada baris
     * terakhir sehingga jumlah alokasi tepat sama dengan ongkir dokumen.
     *
     * @return Builder<PurchaseItem>
     */
    private function purchaseRows(User $actor, ReportFilters $filters): Builder
    {
        $documents = PurchaseDocument::query()
            ->where('business_id', $actor->business_id)
            ->whereDate('transaction_date', '>=', $filters->from)
            ->whereDate('transaction_date', '<', $filters->to)
            ->when($filters->locationId !== null, fn (Builder $q) => $q->where('location_id', $filters->locationId))
            ->when($filters->extra('supplier') !== null, fn (Builder $q) => $q->where('supplier_id', $filters->extra('supplier')))
            ->select('id');

        return PurchaseItem::query()
            ->whereIn('purchase_document_id', $documents)
            ->when($filters->extra('product') !== null, fn (Builder $q) => $q->where('product_id', $filters->extra('product')))
            ->when($filters->extra('category') !== null, fn (Builder $q) => $q->whereIn(
                'product_id',
                Product::query()->where('category_id', $filters->extra('category'))->select('id'),
            ))
            ->join('purchase_documents', 'purchase_documents.id', '=', 'purchase_items.purchase_document_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'purchase_documents.supplier_id')
            ->leftJoin('locations', 'locations.id', '=', 'purchase_documents.location_id')
            ->select([
                'purchase_items.id as row_id',
                'purchase_documents.document_number as document_number',
                'purchase_documents.transaction_date as transaction_date',
                'suppliers.name as supplier',
                'locations.name as location',
                'purchase_items.sku_snapshot as sku',
                'purchase_items.product_name_snapshot as product_name',
                'purchase_items.unit_name_snapshot as unit_name',
                'purchase_items.quantity as quantity',
                'purchase_items.unit_price as unit_price',
                'purchase_items.allocated_shipping_cost as shipping_allocated',
                'purchase_items.acquisition_value as acquisition_value',
            ])
            ->orderBy('purchase_documents.transaction_date')
            ->orderBy('purchase_documents.document_number');
    }

    // ------------------------------------------------------- laporan 3

    /**
     * @return array<string, mixed>
     */
    private function stockValue(User $actor, ReportFilters $filters): array
    {
        return ['rows' => $this->mapModels(ReportCatalog::STOCK_VALUE, $this->stockValueRows($actor, $filters)->get()->all())];
    }

    /**
     * Saldo persediaan per barang per lokasi. Nilai `inventory_value` adalah
     * kondisi saat ini (keputusan R3); laporan ini sengaja tidak memakai
     * filter periode untuk nominalnya.
     *
     * @return Builder<InventoryBalance>
     */
    private function stockValueRows(User $actor, ReportFilters $filters): Builder
    {
        return InventoryBalance::query()
            ->where('inventory_balances.business_id', $actor->business_id)
            ->when($filters->locationId !== null, fn (Builder $q) => $q->where('inventory_balances.location_id', $filters->locationId))
            ->when($filters->extra('product') !== null, fn (Builder $q) => $q->where('inventory_balances.product_id', $filters->extra('product')))
            ->join('products', 'products.id', '=', 'inventory_balances.product_id')
            ->when($filters->extra('category') !== null, fn (Builder $q) => $q->where('products.category_id', $filters->extra('category')))
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->leftJoin('units', 'units.id', '=', 'products.base_unit_id')
            ->leftJoin('locations', 'locations.id', '=', 'inventory_balances.location_id')
            ->select([
                'inventory_balances.id as row_id',
                'products.sku as sku',
                'products.name as product_name',
                'categories.name as category',
                'locations.name as location',
                'inventory_balances.quantity as quantity',
                'units.name as unit_name',
                'inventory_balances.average_unit_cost as average_unit_cost',
                'inventory_balances.inventory_value as inventory_value',
            ])
            ->orderBy('products.sku')
            ->orderBy('locations.code');
    }

    // ------------------------------------------------------- laporan 4

    /**
     * @return array<string, mixed>
     */
    private function stockCard(User $actor, ReportFilters $filters): array
    {
        return [
            'rows' => $this->mapModels(ReportCatalog::STOCK_CARD, $this->stockCardRows($actor, $filters)->get()->all()),
            'requires_product' => $filters->extra('product') === null,
        ];
    }

    /**
     * Mutasi ledger pada rentang tanggal. Hanya mutasi yang didukung scope
     * v2.0: `opening`, `receipt` (pembelian), `issue` (penjualan). Tidak ada
     * `adjustment`, opname, atau transfer di ledger ini.
     *
     * @return Builder<StockMovement>
     */
    private function stockCardRows(User $actor, ReportFilters $filters): Builder
    {
        return StockMovement::query()
            ->where('stock_movements.business_id', $actor->business_id)
            ->when($filters->locationId !== null, fn (Builder $q) => $q->where('stock_movements.location_id', $filters->locationId))
            ->when($filters->extra('product') !== null, fn (Builder $q) => $q->where('stock_movements.product_id', $filters->extra('product')))
            ->whereBetween('stock_movements.physical_date', [$filters->from, $this->dayBefore($filters->to)])
            ->join('products', 'products.id', '=', 'stock_movements.product_id')
            ->leftJoin('locations', 'locations.id', '=', 'stock_movements.location_id')
            ->select([
                'stock_movements.id as row_id',
                'stock_movements.posted_at as posted_at',
                'stock_movements.source_reference as source_reference',
                'stock_movements.movement_type as movement_type',
                'stock_movements.quantity_delta as quantity_delta',
                'stock_movements.quantity_after as quantity_after',
                'stock_movements.inventory_value_after as inventory_value_after',
                'products.sku as sku',
                'products.name as product_name',
                'locations.name as location',
            ])
            ->orderBy('stock_movements.posted_at')
            ->orderBy('stock_movements.id');
    }

    // ------------------------------------------------------- laporan 5

    /**
     * @return array<string, mixed>
     */
    private function profit(User $actor, ReportFilters $filters): array
    {
        $summary = $this->dashboard->summary($actor, $filters->from, $filters->to, $filters->locationId);

        $rows = [
            ['label' => 'Penjualan neto', 'amount' => $summary['sales']['net']],
            ['label' => 'HPP penjualan', 'amount' => $summary['sales_hpp']],
            ['label' => 'Laba kotor', 'amount' => $summary['gross_profit']],
            ['label' => 'Biaya operasional dibayar', 'amount' => $summary['operational_cost']],
            ['label' => 'Laba operasional', 'amount' => $summary['operating_profit']],
        ];

        return [
            'rows' => $rows,
            // R2: saat lokasi dipilih, biaya tetap seluruh business.
            'location_wide_note' => $filters->hasLocation()
                ? 'Biaya operasional belum dapat dipisahkan per lokasi; nilai biaya dan laba operasional mencakup seluruh business.'
                : null,
        ];
    }

    // ------------------------------------------------------- laporan 6

    /**
     * @return array<string, mixed>
     */
    private function expenses(User $actor, ReportFilters $filters): array
    {
        return ['rows' => $this->mapModels(ReportCatalog::EXPENSES, $this->expenseRows($actor, $filters)->get()->all())];
    }

    /**
     * Biaya dibayar. Tidak ada filter lokasi: skemanya tidak punya
     * `location_id` (keputusan R2), dan laporan menjelaskannya.
     *
     * @return Builder<Expense>
     */
    private function expenseRows(User $actor, ReportFilters $filters): Builder
    {
        return Expense::query()
            ->where('expenses.business_id', $actor->business_id)
            ->whereDate('expenses.paid_at', '>=', $filters->from)
            ->whereDate('expenses.paid_at', '<', $filters->to)
            ->when($filters->extra('category') !== null, fn (Builder $q) => $q->where('expenses.expense_category_id', $filters->extra('category')))
            ->when($filters->extra('account') !== null, fn (Builder $q) => $q->where('expenses.account_id', $filters->extra('account')))
            ->leftJoin('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->leftJoin('accounts', 'accounts.id', '=', 'expenses.account_id')
            ->select([
                'expenses.id as row_id',
                'expenses.document_number as document_number',
                'expenses.paid_at as paid_at',
                'expense_categories.name as category',
                'expenses.description as description',
                'accounts.name as account',
                'expenses.amount as amount',
            ])
            ->orderBy('expenses.paid_at')
            ->orderBy('expenses.document_number');
    }

    // ------------------------------------------------------- laporan 7

    /**
     * @return array<string, mixed>
     */
    private function cashMovements(User $actor, ReportFilters $filters): array
    {
        return ['rows' => $this->mapModels(ReportCatalog::CASH, $this->cashRows($actor, $filters)->get()->all())];
    }

    /**
     * Mutasi kas/bank pada rentang tanggal, termasuk saldo awal.
     *
     * Saldo berjalan dihitung dari mutasi sebelum periode ditambah mutasi di
     * dalam periode, sehingga baris pertama sudah menunjukkan saldo nyata akun
     * — bukan saldo nol yang menyesatkan.
     *
     * @return Builder<CashMovement>
     */
    private function cashRows(User $actor, ReportFilters $filters): Builder
    {
        return CashMovement::query()
            ->where('cash_movements.business_id', $actor->business_id)
            ->whereDate('cash_movements.occurred_at', '>=', $filters->from)
            ->whereDate('cash_movements.occurred_at', '<', $filters->to)
            ->when($filters->extra('account') !== null, fn (Builder $q) => $q->where('cash_movements.account_id', $filters->extra('account')))
            ->leftJoin('accounts', 'accounts.id', '=', 'cash_movements.account_id')
            ->select([
                'cash_movements.id as row_id',
                'cash_movements.account_id as account_id',
                'cash_movements.occurred_at as occurred_at',
                'cash_movements.direction as direction',
                'cash_movements.source_type as source_type',
                'cash_movements.amount as amount',
                'cash_movements.notes as notes',
                'accounts.name as account',
            ])
            ->orderBy('cash_movements.occurred_at')
            ->orderBy('cash_movements.created_at');
    }

    // ------------------------------------------------------- pemetaan

    /**
     * Mengubah model hasil query menjadi baris siap tampil/ekspor.
     *
     * Semua nilai uang dan kuantitas keluar sebagai string decimal lewat
     * `InventoryMath`; tidak ada float yang menyentuh nominal.
     *
     * @param  array<int, mixed>  $models
     * @return array<int, array<string, string>>
     */
    private function mapModels(string $report, array $models): array
    {
        $rows = [];

        foreach ($models as $model) {
            $rows[] = match ($report) {
                ReportCatalog::SALES => $this->mapSaleRow($model),
                ReportCatalog::PURCHASES => $this->mapPurchaseRow($model),
                ReportCatalog::STOCK_VALUE => [
                    'id' => (string) $model->row_id,
                    'sku' => (string) $model->sku,
                    'product_name' => (string) $model->product_name,
                    'category' => (string) ($model->category ?? ''),
                    'location' => (string) ($model->location ?? ''),
                    'quantity' => (string) InventoryMath::qty((string) $model->quantity),
                    'unit_name' => (string) ($model->unit_name ?? ''),
                    'average_unit_cost' => (string) InventoryMath::unitCost((string) $model->average_unit_cost),
                    'inventory_value' => (string) InventoryMath::value((string) $model->inventory_value),
                ],
                ReportCatalog::STOCK_CARD => $this->mapStockCardRow($model),
                ReportCatalog::EXPENSES => [
                    'id' => (string) $model->row_id,
                    'document_number' => (string) $model->document_number,
                    'paid_at' => (string) $model->paid_at,
                    'category' => (string) ($model->category ?? ''),
                    'description' => (string) $model->description,
                    'account' => (string) ($model->account ?? ''),
                    'amount' => (string) InventoryMath::value((string) $model->amount),
                ],
                ReportCatalog::CASH => $this->mapCashRow($model),
                default => [],
            };
        }

        return $rows;
    }

    /**
     * @return array<string, string>
     */
    private function mapSaleRow(object $model): array
    {
        $lineTotal = InventoryMath::value((string) $model->line_total);
        $hpp = InventoryMath::value((string) $model->hpp_total);

        return [
            'id' => (string) $model->row_id,
            'document_number' => (string) $model->document_number,
            'transaction_date' => (string) $model->transaction_date,
            'cashier' => (string) ($model->cashier ?? ''),
            'sku' => (string) $model->sku,
            'product_name' => (string) $model->product_name,
            'unit_name' => (string) $model->unit_name,
            'quantity' => (string) InventoryMath::qty((string) $model->quantity),
            'unit_price' => (string) InventoryMath::value((string) $model->unit_price),
            'line_total' => (string) $lineTotal,
            'payment_method' => (string) ($model->payment_method ?? ''),
            'hpp_total' => (string) $hpp,
            'margin' => (string) InventoryMath::value($lineTotal->minus($hpp)),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function mapPurchaseRow(object $model): array
    {
        // Ongkir dan nilai perolehan dibaca dari kolom yang sudah dihitung
        // FT-05 saat transaksi disimpan — bukan dihitung ulang di sini.
        return [
            'id' => (string) $model->row_id,
            'document_number' => (string) $model->document_number,
            'transaction_date' => (string) $model->transaction_date,
            'supplier' => (string) ($model->supplier ?? ''),
            'location' => (string) ($model->location ?? ''),
            'sku' => (string) $model->sku,
            'product_name' => (string) $model->product_name,
            'unit_name' => (string) $model->unit_name,
            'quantity' => (string) InventoryMath::qty((string) $model->quantity),
            'unit_cost' => (string) InventoryMath::value((string) $model->unit_price),
            'shipping_allocated' => (string) InventoryMath::value((string) $model->shipping_allocated),
            'acquisition_value' => (string) InventoryMath::value((string) $model->acquisition_value),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function mapStockCardRow(object $model): array
    {
        $delta = InventoryMath::qty((string) $model->quantity_delta);
        $zero = InventoryMath::qty('0');

        return [
            'id' => (string) $model->row_id,
            'posted_at' => (string) $model->posted_at,
            'source_reference' => (string) $model->source_reference,
            'movement_type' => (string) $model->movement_type,
            'sku' => (string) $model->sku,
            'product_name' => (string) $model->product_name,
            'location' => (string) ($model->location ?? ''),
            'quantity_in' => (string) ($delta->isGreaterThan($zero) ? $delta : $zero),
            'quantity_out' => (string) ($delta->isLessThan($zero) ? $delta->abs() : $zero),
            'quantity_after' => (string) InventoryMath::qty((string) $model->quantity_after),
            'inventory_value_after' => (string) InventoryMath::value((string) $model->inventory_value_after),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function mapCashRow(object $model): array
    {
        $amount = InventoryMath::value((string) $model->amount);
        $inbound = $model->direction === CashMovement::DIRECTION_INBOUND;

        return [
            'id' => (string) $model->row_id,
            'account_id' => (string) $model->account_id,
            'occurred_at' => (string) $model->occurred_at,
            'account' => (string) ($model->account ?? ''),
            'source_type' => (string) $model->source_type,
            'notes' => (string) ($model->notes ?? ''),
            'inflow' => (string) ($inbound ? $amount : InventoryMath::value('0')),
            'outflow' => (string) ($inbound ? InventoryMath::value('0') : $amount),
        ];
    }

    /**
     * Saldo berjalan per akun untuk laporan kas.
     *
     * Saldo awal dihitung dari ledger sebelum periode, lalu setiap baris
     * menambah/mengurangi. Hasilnya baris pertama sudah menunjukkan saldo akun
     * yang nyata, bukan nol.
     *
     * @param  array<int, array<string, string>>  $rows
     * @return array<int, array<string, string>>
     */
    public function withRunningBalance(array $rows, User $actor, ReportFilters $filters): array
    {
        $balances = [];

        foreach ($rows as $index => $row) {
            $accountId = $row['account_id'];

            if (! array_key_exists($accountId, $balances)) {
                $balances[$accountId] = InventoryMath::value(
                    $this->openingBalanceOf($actor, $accountId, $filters->from),
                );
            }

            $balances[$accountId] = $balances[$accountId]
                ->plus(InventoryMath::value($row['inflow']))
                ->minus(InventoryMath::value($row['outflow']));

            $rows[$index]['balance_after'] = (string) InventoryMath::value($balances[$accountId]);
        }

        return $rows;
    }

    /**
     * Saldo akun sebelum tanggal tertentu, dari ledger yang sama dengan
     * `CashService::balanceOf` — hanya dibatasi tanggal, bukan akun saja.
     */
    public function openingBalanceOf(User $actor, string $accountId, string $before): string
    {
        $account = Account::query()
            ->where('business_id', $actor->business_id)
            ->find($accountId);

        if ($account === null) {
            return '0';
        }

        $inbound = (string) CashMovement::query()
            ->where('account_id', $account->id)
            ->where('direction', CashMovement::DIRECTION_INBOUND)
            ->whereDate('occurred_at', '<', $before)
            ->sum('amount');

        $outbound = (string) CashMovement::query()
            ->where('account_id', $account->id)
            ->where('direction', CashMovement::DIRECTION_OUTBOUND)
            ->whereDate('occurred_at', '<', $before)
            ->sum('amount');

        return (string) InventoryMath::value(InventoryMath::of($inbound)->minus(InventoryMath::of($outbound)));
    }

    /**
     * Hari sebelum tanggal `to` (eksklusif) untuk kolom `date` yang dibanding
     * between. Dipakai hanya oleh kartu stok yang menyimpan `physical_date`.
     */
    private function dayBefore(string $to): string
    {
        return CarbonImmutable::parse($to)->subDay()->toDateString();
    }

    /**
     * Label untuk filter yang membawa ID, supaya halaman dan berkas ekspor
     * menampilkan nama, bukan UUID.
     *
     * @return array<string, string>
     */
    public function filterValues(User $actor, ReportFilters $filters): array
    {
        $values = [];

        if ($filters->locationId !== null) {
            $values['location'] = (string) Location::query()
                ->where('business_id', $actor->business_id)
                ->whereKey($filters->locationId)
                ->value('name');
        }

        if (($product = $filters->extra('product')) !== null) {
            $values['product'] = (string) Product::query()
                ->where('business_id', $actor->business_id)
                ->whereKey($product)
                ->value('name');
        }

        if (($category = $filters->extra('category')) !== null) {
            $values['category'] = (string) Category::query()
                ->where('business_id', $actor->business_id)
                ->whereKey($category)
                ->value('name');
        }

        if (($supplier = $filters->extra('supplier')) !== null) {
            $values['supplier'] = (string) Supplier::query()
                ->where('business_id', $actor->business_id)
                ->whereKey($supplier)
                ->value('name');
        }

        if (($account = $filters->extra('account')) !== null) {
            $values['account'] = (string) Account::query()
                ->where('business_id', $actor->business_id)
                ->whereKey($account)
                ->value('name');
        }

        if (($cashier = $filters->extra('cashier')) !== null) {
            $values['cashier'] = (string) User::query()
                ->where('business_id', $actor->business_id)
                ->whereKey($cashier)
                ->value('name');
        }

        if (($method = $filters->extra('payment_method')) !== null) {
            $values['payment_method'] = (string) PaymentMethod::query()
                ->where('business_id', $actor->business_id)
                ->whereKey($method)
                ->value('name');
        }

        return array_filter($values, static fn (string $v): bool => $v !== '');
    }
}
