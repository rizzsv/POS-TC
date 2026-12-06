<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Http\Controllers\Concerns\MapsDomainErrors;
use App\Http\Requests\Purchases\StorePurchaseRequest;
use App\Models\Account;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseDocument;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\CashService;
use App\Services\PurchaseService;
use App\Services\RequestAccessContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pembelian satu langkah (FT-05).
 *
 * Satu form menghasilkan dokumen pembelian, barang masuk, perubahan HPP, dan
 * kas keluar dalam satu transaksi. Tidak ada PO, penerimaan terpisah, invoice
 * pemasok, utang, approval, retur, maupun reversal — Handbook v2.0 menghapus
 * semuanya.
 */
class PurchaseController extends Controller
{
    use MapsDomainErrors;

    public function __construct(
        private readonly PurchaseService $purchases,
        private readonly CashService $cash,
        private readonly RequestAccessContext $access,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $allowedIds = $this->access->allowedLocationIds($request, $actor);

        $locations = Location::query()
            ->where('business_id', $actor->business_id)
            ->whereIn('id', $allowedIds)
            ->orderBy('code')
            ->get(['id', 'code', 'name']);

        $accounts = Account::query()
            ->where('business_id', $actor->business_id)
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'account_type'])
            ->map(static fn (Account $a): array => [
                'id' => $a->id,
                'code' => $a->code,
                'name' => $a->name,
                'account_type' => $a->account_type,
            ]);

        $recent = PurchaseDocument::query()
            ->where('business_id', $actor->business_id)
            ->orderByDesc('transaction_date')
            ->orderByDesc('document_number')
            ->limit(20)
            ->get(['id', 'document_number', 'transaction_date', 'gross_amount', 'shipping_cost', 'total_amount', 'supplier_id', 'location_id'])
            ->map(static fn (PurchaseDocument $d): array => [
                'id' => $d->id,
                'document_number' => $d->document_number,
                'transaction_date' => (string) $d->getAttribute('transaction_date'),
                'gross_amount' => (string) $d->gross_amount,
                'shipping_cost' => (string) $d->shipping_cost,
                'total_amount' => (string) $d->total_amount,
            ]);

        // Satuan yang dapat dibeli: seluruh satuan aktif milik produk aktif.
        // Produk dan satuan dimuat terpisah (bukan `with()`) agar tipe hasilnya
        // tetap jelas bagi analisis statis.
        $productUnitRows = ProductUnit::query()
            ->whereHas('product', fn ($q) => $q->where('business_id', $actor->business_id)->where('is_active', true))
            ->where('is_active', true)
            ->get(['id', 'product_id', 'unit_id', 'conversion_factor']);

        $productLookup = Product::query()
            ->where('business_id', $actor->business_id)
            ->whereIn('id', $productUnitRows->pluck('product_id')->unique()->all())
            ->get(['id', 'sku', 'name'])
            ->keyBy('id');

        $unitLookup = Unit::query()
            ->whereIn('id', $productUnitRows->pluck('unit_id')->unique()->all())
            ->get(['id', 'code', 'name'])
            ->keyBy('id');

        $productUnits = $productUnitRows->map(static function (ProductUnit $pu) use ($productLookup, $unitLookup): array {
            $product = $productLookup->get($pu->product_id);
            $unit = $unitLookup->get($pu->unit_id);

            return [
                'id' => $pu->id,
                'label' => ($product?->getAttribute('sku') ?? '').' — '.($product?->getAttribute('name') ?? '').' ('.($unit?->getAttribute('name') ?? '').')',
                'conversion_factor' => (string) $pu->conversion_factor,
            ];
        });

        return Inertia::render('purchases/Index', [
            'locations' => $locations,
            'suppliers' => Supplier::query()
                ->where('business_id', $actor->business_id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'accounts' => $accounts,
            'productUnits' => $productUnits,
            'recent' => $recent,
            'accountBalances' => $accounts->map(fn (array $a): array => [
                'account_id' => $a['id'],
                'balance' => (string) $this->cash->balanceOf(
                    Account::query()->findOrFail($a['id']),
                ),
            ])->keyBy('account_id'),
        ]);
    }

    public function store(StorePurchaseRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $document = $this->purchases->create(
                $actor,
                $request->location(),
                $request->supplier(),
                $request->account(),
                $request->string('transaction_date')->value(),
                $request->string('shipping_cost')->value() ?: '0',
                $request->lines(),
                $request->input('notes') === null ? null : (string) $request->input('notes'),
                $request->string('idempotency_key')->value(),
            );
        } catch (DomainException $e) {
            $this->fail($e, [
                'PURCHASE_LINES_EMPTY' => 'lines',
                'PURCHASE_QUANTITY_INVALID' => 'lines',
                'PURCHASE_PRICE_INVALID' => 'lines',
                'PURCHASE_PRODUCT_INACTIVE' => 'lines',
                'PURCHASE_CONVERSION_INVALID' => 'lines',
                'PURCHASE_SHIPPING_INVALID' => 'shipping_cost',
                'PURCHASE_IDEMPOTENCY_MISMATCH' => 'idempotency_key',
                'PURCHASE_IN_PROGRESS' => 'idempotency_key',
            ]);
        }

        return redirect()->route('purchases.index')
            ->with('status', "Pembelian {$document->document_number} berhasil disimpan.")
            ->with('purchase', [
                'document_number' => $document->document_number,
                'gross_amount' => (string) $document->gross_amount,
                'shipping_cost' => (string) $document->shipping_cost,
                'total_amount' => (string) $document->total_amount,
                'item_count' => $document->items->count(),
            ]);
    }
}
