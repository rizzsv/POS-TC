<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\Expense;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\PurchaseDocument;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\Inventory\InventoryMath;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;

/**
 * Indikator dashboard FT-17.
 *
 * Sembilan indikator Handbook v2.0 §9. Seluruh angka berasal dari tabel
 * transaksi aktual, bukan master data terbaru:
 *
 * | Indikator          | Sumber                                              |
 * | ------------------ | --------------------------------------------------- |
 * | Penjualan kotor    | `sales.total_amount`                                 |
 * | Penjualan neto     | `sales.total_amount` (scope tanpa diskon/retur)      |
 * | HPP penjualan      | `sale_items.hpp_total_snapshot`                      |
 * | Laba kotor         | neto − HPP                                           |
 * | Biaya operasional  | `expenses.amount` yang sudah dibayar                 |
 * | Laba operasional   | laba kotor − biaya operasional                       |
 * | Pembelian          | `purchase_documents.gross_amount + shipping_cost`    |
 * | Nilai stok         | `inventory_balances.inventory_value`                 |
 * | Arus kas usaha     | `cash_movements` (sale − purchase − expense)         |
 * | Stok minimum       | saldo ≤ `products.minimum_stock`                     |
 *
 * **Penjualan kotor sama dengan penjualan neto.** Handbook menyatakan keduanya
 * identik dalam scope tanpa diskon dan retur, dan modul FT-10 memang tidak
 * menyimpan diskon. Karena itu keduanya dibaca dari kolom yang sama; tidak ada
 * perbedaan nominal yang dibuat-buat.
 *
 * **Arus kas usaha tidak memakai saldo awal.** `source_type = opening_balance`
 * bukan arus kas periode, jadi dikeluarkan. Transfer internal juga tidak ada
 * di scope ini; bila kelak ditambahkan, ia harus dikecualikan di sini.
 *
 * **Nilai stok adalah nilai saat ini.** `inventory_balances` tidak menyimpan
 * histori per tanggal, sehingga angka ini mencerminkan kondisi terkini, bukan
 * rekonstruksi pada akhir periode filter. Keterbatasan ini disadari dan
 * dilaporkan, bukan ditutupi dengan perhitungan mundur dari ledger yang tidak
 * dapat diverifikasi terhadap saldo tersimpan.
 *
 * Seluruh nilai uang dikembalikan sebagai string decimal lewat `InventoryMath`;
 * tidak ada float yang menyentuh nominal.
 */
class DashboardService
{
    /**
     * Judul indikator untuk halaman drill-down.
     *
     * @var array<string, array{title: string, note: string}>
     */
    public const LABELS = [
        'penjualan' => ['title' => 'Penjualan', 'note' => 'Penjualan kotor sama dengan neto dalam scope tanpa diskon dan retur.'],
        'hpp' => ['title' => 'HPP penjualan', 'note' => 'Dari snapshot HPP tiap item penjualan.'],
        'biaya' => ['title' => 'Biaya operasional', 'note' => 'Biaya tidak punya lokasi; angka ini selalu seluruh business.'],
        'pembelian' => ['title' => 'Pembelian', 'note' => 'Nilai barang masuk termasuk ongkir yang dialokasikan.'],
        'kas' => ['title' => 'Arus kas usaha', 'note' => 'Penjualan − pembelian − biaya. Saldo awal tidak termasuk.'],
        'stok' => ['title' => 'Stok minimum dan nilai stok', 'note' => 'Nilai stok adalah kondisi terkini, tidak mengikuti periode filter.'],
    ];

    /**
     * Ringkasan seluruh indikator untuk satu periode dan lokasi.
     *
     * @param  string  $from  Tanggal awal (inklusif), format Y-m-d.
     * @param  string  $to  Tanggal akhir (eksklusif), format Y-m-d.
     * @param  string|null  $locationId  null berarti seluruh lokasi yang diizinkan.
     * @return array<string, mixed>
     */
    public function summary(User $actor, string $from, string $to, ?string $locationId): array
    {
        $sales = $this->salesQuery($actor, $from, $to, $locationId);

        $netSales = InventoryMath::value((clone $sales)->sum('total_amount') ?: '0');

        // HPP dari snapshot item, bukan dari master HPP saat ini.
        $salesHpp = InventoryMath::value(
            $this->saleItemsQuery($actor, $from, $to, $locationId)->sum('hpp_total_snapshot') ?: '0',
        );

        $grossProfit = InventoryMath::value($netSales->minus($salesHpp));

        $operationalCost = InventoryMath::value(
            $this->expensesQuery($actor, $from, $to)->sum('amount') ?: '0',
        );

        $operatingProfit = InventoryMath::value($grossProfit->minus($operationalCost));

        $purchaseValue = $this->purchaseValue($actor, $from, $to, $locationId);

        $stockValue = $this->stockValue($actor, $locationId);

        $cash = $this->cashFlow($actor, $from, $to);

        return [
            'period' => ['from' => $from, 'to' => $to],
            'location_id' => $locationId,
            'sales' => [
                'gross' => (string) $netSales,
                'net' => (string) $netSales,
                'count' => (clone $sales)->count(),
            ],
            'sales_hpp' => (string) $salesHpp,
            'gross_profit' => (string) $grossProfit,
            'operational_cost' => (string) $operationalCost,
            'operating_profit' => (string) $operatingProfit,
            'purchases' => (string) $purchaseValue,
            'stock_value' => (string) $stockValue,
            'cash_flow' => [
                'sales_in' => (string) $cash['sales_in'],
                'purchase_out' => (string) $cash['purchase_out'],
                'expense_out' => (string) $cash['expense_out'],
                'net' => (string) $cash['net'],
            ],
            'low_stock' => $this->lowStock($actor, $locationId),
        ];
    }

    /**
     * Penjualan pada periode, sudah dibatasi business dan lokasi.
     *
     * @return Builder<Sale>
     */
    public function salesQuery(User $actor, string $from, string $to, ?string $locationId): Builder
    {
        return Sale::query()
            ->where('business_id', $actor->business_id)
            ->whereDate('transaction_date', '>=', $from)
            ->whereDate('transaction_date', '<', $to)
            ->when($locationId !== null, fn (Builder $q) => $q->where('location_id', $locationId));
    }

    /**
     * Item penjualan pada periode yang sama dengan `salesQuery`.
     *
     * Subquery, bukan `pluck` lalu `whereIn`: jumlah ID penjualan pada satu
     * periode bisa melewati batas parameter PostgreSQL, dan melempar seluruh
     * ID hanya untuk memfilternya kembali membaca lebih banyak daripada
     * kebutuhan.
     *
     * @return Builder<SaleItem>
     */
    public function saleItemsQuery(User $actor, string $from, string $to, ?string $locationId): Builder
    {
        return SaleItem::query()->whereIn(
            'sale_id',
            $this->salesQuery($actor, $from, $to, $locationId)->select('id'),
        );
    }

    /**
     * Biaya yang sudah dibayar pada periode.
     *
     * Biaya tidak memiliki `location_id` di skemanya — ia dibayar dari akun
     * kas/bank, bukan dari lokasi stok. Karena itu filter lokasi tidak
     * diterapkan di sini, dan itu disadari: memaksakan filter lokasi pada
     * biaya akan memerlukan skema baru.
     *
     * @return Builder<Expense>
     */
    public function expensesQuery(User $actor, string $from, string $to): Builder
    {
        return Expense::query()
            ->where('business_id', $actor->business_id)
            ->whereDate('paid_at', '>=', $from)
            ->whereDate('paid_at', '<', $to);
    }

    /**
     * Nilai barang masuk termasuk ongkir yang dialokasikan.
     */
    private function purchaseValue(User $actor, string $from, string $to, ?string $locationId): BigDecimal
    {
        $rows = PurchaseDocument::query()
            ->where('business_id', $actor->business_id)
            ->whereDate('transaction_date', '>=', $from)
            ->whereDate('transaction_date', '<', $to)
            ->when($locationId !== null, fn (Builder $q) => $q->where('location_id', $locationId))
            ->get(['gross_amount', 'shipping_cost']);

        $total = InventoryMath::value('0');

        foreach ($rows as $row) {
            $total = InventoryMath::value(
                $total
                    ->plus(InventoryMath::value($row->gross_amount))
                    ->plus(InventoryMath::value($row->shipping_cost)),
            );
        }

        return $total;
    }

    /**
     * Nilai persediaan tersisa pada kondisi saat ini.
     *
     * `inventory_balances` tidak menyimpan histori per tanggal, jadi angka ini
     * tidak mengikuti filter periode. Itu disengaja: merekonstruksi valuasi
     * historis dari ledger tidak dapat diverifikasi terhadap saldo tersimpan.
     */
    private function stockValue(User $actor, ?string $locationId): BigDecimal
    {
        return InventoryMath::value(
            InventoryBalance::query()
                ->where('business_id', $actor->business_id)
                ->when($locationId !== null, fn (Builder $q) => $q->where('location_id', $locationId))
                ->sum('inventory_value') ?: '0',
        );
    }

    /**
     * Arus kas usaha: penerimaan penjualan − pembayaran pembelian − biaya.
     *
     * Saldo awal (`opening_balance`) bukan arus kas periode dan dikeluarkan.
     *
     * @return array{sales_in: BigDecimal, purchase_out: BigDecimal, expense_out: BigDecimal, net: BigDecimal}
     */
    private function cashFlow(User $actor, string $from, string $to): array
    {
        $base = fn (): Builder => CashMovement::query()
            ->where('business_id', $actor->business_id)
            ->whereDate('occurred_at', '>=', $from)
            ->whereDate('occurred_at', '<', $to);

        $salesIn = InventoryMath::value(
            (clone $base())->where('source_type', CashMovement::SOURCE_SALE)->sum('amount') ?: '0',
        );

        $purchaseOut = InventoryMath::value(
            (clone $base())->where('source_type', CashMovement::SOURCE_PURCHASE)->sum('amount') ?: '0',
        );

        $expenseOut = InventoryMath::value(
            (clone $base())->where('source_type', CashMovement::SOURCE_EXPENSE)->sum('amount') ?: '0',
        );

        $net = InventoryMath::value($salesIn->minus($purchaseOut)->minus($expenseOut));

        return [
            'sales_in' => $salesIn,
            'purchase_out' => $purchaseOut,
            'expense_out' => $expenseOut,
            'net' => $net,
        ];
    }

    /**
     * Barang dengan saldo mencapai atau di bawah batas minimum.
     *
     * Perbandingan `quantity <= minimum_stock` dikerjakan SQL lewat join,
     * bukan dengan menarik seluruh saldo business lalu memfilternya di PHP:
     * jumlah saldo tumbuh seiring lokasi × produk, sedangkan baris yang
     * dibutuhkan hanya yang di bawah batas.
     *
     * Produk yang tidak punya baris saldo di lokasi mana pun tidak dihitung:
     * tanpa saldo, tidak ada angka yang dapat dibandingkan. Itu sebabnya
     * `INNER JOIN` dipakai, bukan `LEFT JOIN`.
     *
     * Urutan `sku` lalu `location_id` dipertahankan dari perilaku sebelumnya,
     * sehingga daftar yang tampil tidak berubah.
     *
     * @return array<int, array<string, string>>
     */
    public function lowStock(User $actor, ?string $locationId, int $limit = 20): array
    {
        return InventoryBalance::query()
            ->join('products', 'products.id', '=', 'inventory_balances.product_id')
            ->where('inventory_balances.business_id', $actor->business_id)
            ->when(
                $locationId !== null,
                fn (Builder $q) => $q->where('inventory_balances.location_id', $locationId),
                fn (Builder $q) => $q->whereIn(
                    'inventory_balances.location_id',
                    Location::query()
                        ->where('business_id', $actor->business_id)
                        ->select('id'),
                ),
            )
            ->whereColumn('inventory_balances.quantity', '<=', 'products.minimum_stock')
            ->orderBy('products.sku')
            ->orderBy('inventory_balances.location_id')
            ->limit($limit)
            ->get([
                'inventory_balances.product_id',
                'inventory_balances.location_id',
                'inventory_balances.quantity',
                'products.sku',
                'products.name',
                'products.minimum_stock',
            ])
            ->map(static fn (InventoryBalance $row): array => [
                'product_id' => (string) $row->product_id,
                'location_id' => (string) $row->location_id,
                'sku' => (string) $row->getAttribute('sku'),
                'name' => (string) $row->getAttribute('name'),
                'quantity' => (string) InventoryMath::qty($row->quantity),
                'minimum_stock' => (string) InventoryMath::qty((string) $row->getAttribute('minimum_stock')),
            ])
            ->all();
    }

    /**
     * Data sumber untuk drill-down satu indikator.
     *
     * Filter periode dan lokasi yang sama dipakai ulang agar angka drill-down
     * dapat dijumlahkan dan dibandingkan langsung dengan kartu dashboard.
     *
     * @return array<string, mixed>
     */
    public function drilldown(User $actor, string $indicator, string $from, string $to, ?string $locationId): array
    {
        return match ($indicator) {
            'penjualan' => [
                'rows' => $this->salesQuery($actor, $from, $to, $locationId)
                    ->orderBy('transaction_date')
                    ->orderBy('document_number')
                    ->limit(200)
                    ->get(['id', 'document_number', 'transaction_date', 'total_amount'])
                    ->map(static fn (Sale $s): array => [
                        'id' => (string) $s->getKey(),
                        'document_number' => (string) $s->document_number,
                        'date' => (string) $s->getAttribute('transaction_date'),
                        'amount' => (string) $s->total_amount,
                    ])->all(),
                'total' => (string) InventoryMath::value(
                    $this->salesQuery($actor, $from, $to, $locationId)->sum('total_amount') ?: '0',
                ),
            ],
            'hpp' => $this->saleItemDrilldown($actor, $from, $to, $locationId),
            'biaya' => [
                'rows' => $this->expensesQuery($actor, $from, $to)
                    ->orderBy('paid_at')
                    ->limit(200)
                    ->get(['id', 'document_number', 'paid_at', 'description', 'amount'])
                    ->map(static fn (Expense $e): array => [
                        'id' => (string) $e->getKey(),
                        'document_number' => (string) $e->document_number,
                        'date' => (string) $e->getAttribute('paid_at'),
                        'description' => (string) $e->description,
                        'amount' => (string) $e->amount,
                    ])->all(),
                'total' => (string) InventoryMath::value(
                    $this->expensesQuery($actor, $from, $to)->sum('amount') ?: '0',
                ),
                // R2: biaya tidak punya location_id, sehingga totalnya selalu
                // seluruh business walau filter lokasi aktif.
                'scoped_to_business' => $locationId !== null,
            ],
            'pembelian' => [
                'rows' => PurchaseDocument::query()
                    ->where('business_id', $actor->business_id)
                    ->whereDate('transaction_date', '>=', $from)
                    ->whereDate('transaction_date', '<', $to)
                    ->when($locationId !== null, fn (Builder $q) => $q->where('location_id', $locationId))
                    ->orderBy('transaction_date')
                    ->limit(200)
                    ->get(['id', 'document_number', 'transaction_date', 'gross_amount', 'shipping_cost'])
                    ->map(static fn (PurchaseDocument $d): array => [
                        'id' => (string) $d->getKey(),
                        'document_number' => (string) $d->document_number,
                        'date' => (string) $d->getAttribute('transaction_date'),
                        'amount' => (string) InventoryMath::value(
                            InventoryMath::value($d->gross_amount)->plus(InventoryMath::value($d->shipping_cost)),
                        ),
                    ])->all(),
                'total' => (string) $this->purchaseValue($actor, $from, $to, $locationId),
            ],
            'kas' => [
                'rows' => CashMovement::query()
                    ->where('business_id', $actor->business_id)
                    ->whereDate('occurred_at', '>=', $from)
                    ->whereDate('occurred_at', '<', $to)
                    ->whereIn('source_type', [
                        CashMovement::SOURCE_SALE,
                        CashMovement::SOURCE_PURCHASE,
                        CashMovement::SOURCE_EXPENSE,
                    ])
                    ->orderBy('occurred_at')
                    ->limit(200)
                    ->get(['id', 'direction', 'source_type', 'amount', 'occurred_at'])
                    ->map(static fn (CashMovement $m): array => [
                        'id' => (string) $m->getKey(),
                        'date' => (string) $m->getAttribute('occurred_at'),
                        'direction' => (string) $m->direction,
                        'source_type' => (string) $m->source_type,
                        'amount' => (string) $m->amount,
                    ])->all(),
                'total' => (string) $this->cashFlow($actor, $from, $to)['net'],
            ],
            'stok' => [
                'rows' => $this->lowStock($actor, $locationId),
                'total' => (string) $this->stockValue($actor, $locationId),
            ],
            default => throw new \InvalidArgumentException("Indikator tidak dikenal: {$indicator}"),
        };
    }

    /**
     * Rincian HPP per item penjualan pada periode dan lokasi yang sama.
     *
     * @return array{rows: array<int, array<string, string>>, total: string}
     */
    private function saleItemDrilldown(User $actor, string $from, string $to, ?string $locationId): array
    {
        $items = $this->saleItemsQuery($actor, $from, $to, $locationId);

        $rows = (clone $items)
            ->orderBy('sku_snapshot')
            ->limit(200)
            ->get(['id', 'sku_snapshot', 'product_name_snapshot', 'base_quantity', 'hpp_unit_cost_snapshot', 'hpp_total_snapshot'])
            ->map(static fn (SaleItem $i): array => [
                'id' => (string) $i->getKey(),
                'sku' => (string) $i->sku_snapshot,
                'name' => (string) $i->product_name_snapshot,
                'quantity' => (string) $i->base_quantity,
                'unit_cost' => (string) $i->hpp_unit_cost_snapshot,
                'amount' => (string) $i->hpp_total_snapshot,
            ])->all();

        return [
            'rows' => $rows,
            'total' => (string) InventoryMath::value($items->sum('hpp_total_snapshot') ?: '0'),
        ];
    }
}
