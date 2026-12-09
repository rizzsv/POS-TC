<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Http\Controllers\Concerns\MapsDomainErrors;
use App\Http\Requests\Sales\StoreSaleRequest;
use App\Models\Account;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use App\Services\RequestAccessContext;
use App\Services\SaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Penjualan POS (FT-10).
 *
 * Tanpa shift: pengguna berizin langsung bertransaksi. Kasir tidak pernah
 * menerima nilai HPP — snapshot HPP disimpan pada item tetapi tidak dikirim
 * ke halaman kasir.
 */
class SaleController extends Controller
{
    use MapsDomainErrors;

    public function __construct(
        private readonly SaleService $sales,
        private readonly RequestAccessContext $access,
    ) {}

    /**
     * Halaman kasir: pencarian produk, keranjang, dan histori terakhir.
     */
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

        // Produk yang dapat dijual: produk aktif dengan satuan aktif dan harga
        // jual lebih dari nol. Barang tanpa harga tidak boleh muncul di kasir.
        $sellable = ProductUnit::query()
            ->where('is_active', true)
            ->where('sale_price', '>', 0)
            ->get(['id', 'product_id', 'unit_id', 'conversion_factor', 'sale_price']);

        $productLookup = Product::query()
            ->where('business_id', $actor->business_id)
            ->where('is_active', true)
            ->whereIn('id', $sellable->pluck('product_id')->unique()->all())
            ->orderBy('sku')
            ->get(['id', 'sku', 'name'])
            ->keyBy('id');

        $unitLookup = Unit::query()
            ->whereIn('id', $sellable->pluck('unit_id')->unique()->all())
            ->get(['id', 'code', 'name'])
            ->keyBy('id');

        $catalog = $sellable
            ->filter(fn (ProductUnit $pu): bool => $productLookup->has($pu->product_id))
            ->map(static function (ProductUnit $pu) use ($productLookup, $unitLookup): array {
                $product = $productLookup->get($pu->product_id);
                $unit = $unitLookup->get($pu->unit_id);

                return [
                    'product_unit_id' => $pu->id,
                    'product_id' => $pu->product_id,
                    'sku' => (string) ($product?->getAttribute('sku') ?? ''),
                    'name' => (string) ($product?->getAttribute('name') ?? ''),
                    'unit' => (string) ($unit?->getAttribute('name') ?? ''),
                    'conversion_factor' => (string) $pu->conversion_factor,
                    // Harga jual dikirim agar kasir dapat menghitung preview.
                    // Backend tetap menghitung ulang dan menolak bila berbeda.
                    'sale_price' => (string) $pu->sale_price,
                ];
            })
            ->values();

        // GAP-02-B: kirim hanya kuantitas stok tersedia per lokasi yang diizinkan
        // (tanpa HPP atau nilai persediaan). Backend tetap otoritas final saat checkout.
        $stockByLocation = [];

        if ($allowedIds !== [] && $productLookup->isNotEmpty()) {
            $balances = InventoryBalance::query()
                ->where('business_id', $actor->business_id)
                ->whereIn('location_id', $allowedIds)
                ->whereIn('product_id', $productLookup->keys()->all())
                ->get(['location_id', 'product_id', 'quantity']);

            foreach ($balances as $balance) {
                $locId = (string) $balance->location_id;
                $prodId = (string) $balance->product_id;
                $stockByLocation[$locId][$prodId] = (string) $balance->quantity;
            }
        }

        $methods = PaymentMethod::query()
            ->where('business_id', $actor->business_id)
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'method_type'])
            ->map(static fn (PaymentMethod $m): array => [
                'id' => $m->id,
                'code' => $m->code,
                'name' => $m->name,
                'method_type' => $m->method_type,
                'is_cash' => $m->method_type === PaymentMethod::TYPE_CASH,
            ]);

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

        $recent = Sale::query()
            ->where('business_id', $actor->business_id)
            ->orderByDesc('transaction_date')
            ->orderByDesc('document_number')
            ->limit(20)
            ->get(['id', 'document_number', 'transaction_date', 'total_amount', 'change_amount'])
            ->map(static fn (Sale $s): array => [
                'id' => $s->id,
                'document_number' => $s->document_number,
                'transaction_date' => (string) $s->getAttribute('transaction_date'),
                'total_amount' => (string) $s->total_amount,
                'change_amount' => (string) $s->change_amount,
            ]);

        return Inertia::render('sales/Index', [
            'locations' => $locations,
            'catalog' => $catalog,
            'stockByLocation' => $stockByLocation,
            'paymentMethods' => $methods,
            'accounts' => $accounts,
            'recent' => $recent,
        ]);
    }

    /**
     * CRIT-02-B: lookup read-only hasil checkout berdasarkan `idempotency_key`
     * yang sudah tersimpan di tabel `sales` (dibatasi business & lokasi aktor).
     */
    public function lookupIdempotency(Request $request, string $key): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $allowedIds = $this->access->allowedLocationIds($request, $actor);

        $trimmedKey = trim($key);

        if ($trimmedKey === '' || strlen($trimmedKey) > 120 || $allowedIds === []) {
            return response()->json(['found' => false, 'status' => 'not_found']);
        }

        $sale = Sale::query()
            ->where('business_id', $actor->business_id)
            ->where('idempotency_key', $trimmedKey)
            ->whereIn('location_id', $allowedIds)
            ->first(['id', 'document_number', 'transaction_date', 'total_amount', 'change_amount', 'status']);

        if ($sale === null) {
            return response()->json(['found' => false, 'status' => 'not_found']);
        }

        return response()->json([
            'found' => true,
            'status' => 'completed',
            'sale' => [
                'id' => $sale->id,
                'document_number' => $sale->document_number,
                'transaction_date' => (string) $sale->getAttribute('transaction_date'),
                'total_amount' => (string) $sale->total_amount,
                'change_amount' => (string) $sale->change_amount,
                'receipt_url' => route('sales.show', $sale->id, false),
            ],
        ]);
    }

    public function store(StoreSaleRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $sale = $this->sales->create(
                $actor,
                $request->location(),
                $request->string('transaction_date')->value(),
                $request->lines(),
                $request->payments(),
                $request->string('idempotency_key')->value(),
            );
        } catch (DomainException $e) {
            $this->fail($e, [
                'SALE_CART_EMPTY' => 'lines',
                'SALE_QUANTITY_INVALID' => 'lines',
                'SALE_UNIT_INVALID' => 'lines',
                'SALE_PRODUCT_INACTIVE' => 'lines',
                'SALE_PRICE_MISSING' => 'lines',
                'SALE_PRICE_CHANGED' => 'lines',
                'SALE_PAYMENT_EMPTY' => 'payments',
                'SALE_PAYMENT_METHOD_INVALID' => 'payments',
                'SALE_ACCOUNT_INVALID' => 'payments',
                'SALE_PAYMENT_AMOUNT_INVALID' => 'payments',
                'SALE_CASH_INSUFFICIENT' => 'payments',
                'SALE_PAYMENT_MISMATCH' => 'payments',
                'SALE_IDEMPOTENCY_MISMATCH' => 'idempotency_key',
                'SALE_IN_PROGRESS' => 'idempotency_key',
                'INVENTORY_INSUFFICIENT_STOCK' => 'lines',
            ]);
        }

        return redirect()->route('sales.show', $sale->id)
            ->with('status', "Penjualan {$sale->document_number} berhasil.");
    }

    /**
     * Struk penjualan.
     */
    public function show(Request $request, Sale $sale): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($sale->business_id !== $actor->business_id) {
            abort(404);
        }

        $sale->load(['items', 'payments.paymentMethod', 'payments.account', 'createdBy:id,name']);

        return Inertia::render('sales/Receipt', [
            'sale' => [
                'id' => $sale->id,
                'document_number' => $sale->document_number,
                'transaction_date' => (string) $sale->getAttribute('transaction_date'),
                'total_amount' => (string) $sale->total_amount,
                'paid_amount' => (string) $sale->paid_amount,
                'change_amount' => (string) $sale->change_amount,
                'cashier' => (string) ($sale->createdBy?->getAttribute('name') ?? ''),
                // Snapshot dikirim apa adanya; HPP tidak pernah masuk ke sini,
                // sehingga nilai HPP tidak bocor ke pengguna kasir.
                'items' => $sale->items->map(static fn ($item): array => [
                    'sku' => (string) $item->sku_snapshot,
                    'name' => (string) $item->product_name_snapshot,
                    'unit' => (string) $item->unit_name_snapshot,
                    'quantity' => (string) $item->quantity,
                    'unit_price' => (string) $item->unit_price_snapshot,
                    'line_total' => (string) $item->line_total,
                ])->all(),
                'payments' => $sale->payments->map(static fn ($p): array => [
                    'method' => (string) ($p->paymentMethod?->getAttribute('name') ?? ''),
                    'method_type' => (string) ($p->paymentMethod?->getAttribute('method_type') ?? ''),
                    'account' => (string) ($p->account?->getAttribute('name') ?? ''),
                    'amount' => (string) $p->amount,
                    'cash_received' => $p->cash_received === null ? null : (string) $p->cash_received,
                    'change_amount' => (string) $p->change_amount,
                ])->all(),
            ],
        ]);
    }

    /**
     * Histori penjualan dengan pencarian nomor transaksi.
     */
    public function history(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $search = trim($request->string('search')->value());

        $sales = Sale::query()
            ->where('business_id', $actor->business_id)
            ->when($search !== '', fn ($q) => $q->where('document_number', 'like', "%{$search}%"))
            ->orderByDesc('transaction_date')
            ->orderByDesc('document_number')
            ->limit(100)
            ->get(['id', 'document_number', 'transaction_date', 'gross_amount', 'total_amount', 'change_amount'])
            ->map(static fn (Sale $s): array => [
                'id' => $s->id,
                'document_number' => $s->document_number,
                'transaction_date' => (string) $s->getAttribute('transaction_date'),
                'gross_amount' => (string) $s->gross_amount,
                'total_amount' => (string) $s->total_amount,
                'change_amount' => (string) $s->change_amount,
            ]);

        return Inertia::render('sales/History', [
            'sales' => $sales,
            'filters' => ['search' => $search],
        ]);
    }
}
