<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Http\Controllers\Concerns\MapsDomainErrors;
use App\Http\Requests\Inventory\StoreOpeningStockRequest;
use App\Models\Category;
use App\Models\CostEvent;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Inventory\InventoryMath;
use App\Services\Inventory\InventoryService;
use App\Services\RequestAccessContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Persediaan FT-07: saldo per lokasi dan kartu stok.
 *
 * Seluruh query dibatasi business aktor dan lokasi yang diizinkan. Lokasi
 * di luar akses tidak dapat dibaca maupun diinisialisasi.
 *
 * Tidak ada halaman atau endpoint untuk menyesuaikan saldo: Handbook v2.0
 * menghapus opname, adjustment, dan transfer. Satu-satunya jalur tulis adalah
 * inisialisasi saldo awal sekali pakai.
 */
class InventoryController extends Controller
{
    use MapsDomainErrors;

    public function __construct(
        private readonly InventoryService $inventory,
        private readonly RequestAccessContext $access,
    ) {}

    /**
     * Daftar saldo persediaan per lokasi, dengan pencarian dan filter kategori.
     */
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $allowedIds = $this->access->allowedLocationIds($request, $actor);

        $locationId = $request->string('location')->value();
        $search = trim($request->string('search')->value());
        $categoryId = $request->string('category')->value();

        $locations = Location::query()
            ->where('business_id', $actor->business_id)
            ->whereIn('id', $allowedIds)
            ->orderBy('code')
            ->get(['id', 'code', 'name']);

        // Tanpa filter lokasi, tampilkan lokasi pertama yang diizinkan agar
        // halaman tetap punya konteks dan query tidak menarik semua lokasi.
        if ($locationId === '' || ! in_array($locationId, $allowedIds, true)) {
            $locationId = (string) ($locations->first()?->getAttribute('id') ?? '');
        }

        $balances = InventoryBalance::query()
            ->when($locationId !== '', fn ($q) => $q->where('location_id', $locationId))
            ->when($locationId === '', fn ($q) => $q->whereRaw('1 = 0'))
            ->where('business_id', $actor->business_id)
            ->when($search !== '', function ($q) use ($search): void {
                $q->whereHas('product', function ($p) use ($search): void {
                    $p->where('sku', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%");
                });
            })
            ->when($categoryId !== '', fn ($q) => $q->whereHas(
                'product',
                fn ($p) => $p->where('category_id', $categoryId),
            ))
            ->orderBy('product_id')
            ->get();

        // Produk diambil sekali untuk seluruh halaman, bukan per baris, agar
        // tidak ada N+1 dan tipe hasilnya tetap jelas bagi analisis statis.
        $products = Product::query()
            ->where('business_id', $actor->business_id)
            ->whereIn('id', $balances->pluck('product_id')->all())
            ->get(['id', 'sku', 'name', 'minimum_stock'])
            ->keyBy('id');

        // FT-08 / CRIT-01: akses HPP dan valuasi mengikuti permission existing `dashboard.view`.
        $canViewCost = $actor->hasPermission('dashboard.view');

        $rows = $balances->map(static function (InventoryBalance $b) use ($products, $canViewCost): array {
            $product = $products->get($b->product_id);

            $row = [
                'id' => $b->id,
                'product_id' => $b->product_id,
                'sku' => $product?->sku,
                'name' => $product?->name,
                'minimum_stock' => (string) ($product?->getAttribute('minimum_stock') ?? '0'),
                'quantity' => (string) $b->quantity,
                // Perbandingan memakai decimal: kuantitas dan batas minimum
                // tidak boleh melewati cast float.
                'is_low' => $product !== null && InventoryMath::qty($b->quantity)
                    ->isLessThanOrEqualTo(InventoryMath::qty($product->minimum_stock)),
            ];

            if ($canViewCost) {
                $row['inventory_value'] = (string) $b->inventory_value;
                $row['average_unit_cost'] = (string) $b->average_unit_cost;
            }

            return $row;
        });

        $valuation = [
            'total_quantity' => (string) InventoryMath::qty(
                $balances->sum(fn (InventoryBalance $b): string => (string) $b->quantity) ?: '0',
            ),
        ];

        if ($canViewCost) {
            // FT-08: total valuasi lokasi terpilih, dihitung dari nilai
            // persediaan otoritatif — bukan dari HPP yang sudah dibulatkan.
            $valuation['inventory_value'] = (string) InventoryMath::value(
                $balances->sum(fn (InventoryBalance $b): string => (string) $b->inventory_value) ?: '0',
            );
        }

        return Inertia::render('inventory/Index', [
            'balances' => $rows,
            'valuation' => $valuation,
            'locations' => $locations,
            'categories' => Category::query()
                ->where('business_id', $actor->business_id)
                ->orderBy('name')
                ->get(['id', 'name']),
            'filters' => [
                'location' => $locationId,
                'search' => $search,
                'category' => $categoryId,
            ],
            'can' => [
                'view' => true,
                'manage' => $actor->hasPermission('products.update'),
            ],
        ]);
    }

    /**
     * Kartu stok satu produk pada satu lokasi.
     */
    public function card(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $allowedIds = $this->access->allowedLocationIds($request, $actor);

        $locationId = $request->string('location')->value();
        $productId = $request->string('product')->value();

        $locations = Location::query()
            ->where('business_id', $actor->business_id)
            ->whereIn('id', $allowedIds)
            ->orderBy('code')
            ->get(['id', 'code', 'name']);

        if ($locationId === '' || ! in_array($locationId, $allowedIds, true)) {
            $locationId = (string) ($locations->first()?->getKey() ?? '');
        }

        $product = $productId === '' ? null : Product::query()
            ->where('business_id', $actor->business_id)
            ->where('id', $productId)
            ->first(['id', 'sku', 'name']);

        // FT-08 / CRIT-01: data HPP, valuasi, dan histori HPP hanya dikirim
        // untuk pengguna yang memiliki permission existing `dashboard.view`.
        $canViewCost = $actor->hasPermission('dashboard.view');

        $movements = [];

        if ($product !== null && $locationId !== '') {
            $movements = StockMovement::query()
                ->where('business_id', $actor->business_id)
                ->where('location_id', $locationId)
                ->where('product_id', $product->id)
                ->orderBy('posted_at')
                ->orderBy('id')
                ->get()
                ->map(static function (StockMovement $m) use ($canViewCost): array {
                    $row = [
                        'id' => (string) $m->getKey(),
                        'movement_type' => (string) $m->getAttribute('movement_type'),
                        'source_reference' => (string) $m->getAttribute('source_reference'),
                        // `date` dan `datetime` pada cast mengembalikan string saat
                        // diserialisasi, jadi nilai dibaca apa adanya.
                        'physical_date' => (string) $m->getAttribute('physical_date'),
                        'posted_at' => (string) $m->getAttribute('posted_at'),
                        'quantity_delta' => (string) $m->getAttribute('quantity_delta'),
                        'quantity_after' => (string) $m->getAttribute('quantity_after'),
                    ];

                    if ($canViewCost) {
                        $row['value_delta'] = (string) $m->getAttribute('value_delta');
                        $row['inventory_value_after'] = (string) $m->getAttribute('inventory_value_after');
                        $row['average_cost_after'] = (string) $m->getAttribute('average_cost_after');
                    }

                    return $row;
                })
                ->all();
        }

        $costEvents = [];

        if ($canViewCost && $product !== null && $locationId !== '') {
            $costEvents = CostEvent::query()
                ->where('business_id', $actor->business_id)
                ->where('location_id', $locationId)
                ->where('product_id', $product->id)
                ->orderBy('posted_at')
                ->orderBy('id')
                ->get()
                ->map(static fn (CostEvent $e): array => [
                    'id' => (string) $e->getKey(),
                    'event_type' => (string) $e->getAttribute('event_type'),
                    'posted_at' => (string) $e->getAttribute('posted_at'),
                    'average_cost_before' => (string) $e->getAttribute('average_cost_before'),
                    'unit_cost_snapshot' => (string) $e->getAttribute('unit_cost_snapshot'),
                    'inventory_value_before' => (string) $e->getAttribute('inventory_value_before'),
                    'inventory_value_after' => (string) $e->getAttribute('inventory_value_after'),
                    'value_delta' => (string) $e->getAttribute('value_delta'),
                ])
                ->all();
        }

        $balance = $product !== null && $locationId !== ''
            ? InventoryBalance::query()
                ->where('business_id', $actor->business_id)
                ->where('location_id', $locationId)
                ->where('product_id', $product->id)
                ->first()
            : null;

        $balancePayload = null;

        if ($balance !== null) {
            $balancePayload = [
                'quantity' => (string) $balance->quantity,
            ];

            if ($canViewCost) {
                $balancePayload['inventory_value'] = (string) $balance->inventory_value;
                $balancePayload['average_unit_cost'] = (string) $balance->average_unit_cost;
            }
        }

        return Inertia::render('inventory/Card', [
            'locations' => $locations,
            'products' => Product::query()
                ->where('business_id', $actor->business_id)
                ->orderBy('sku')
                ->get(['id', 'sku', 'name']),
            'filters' => [
                'location' => $locationId,
                'product' => (string) ($product?->getKey() ?? ''),
            ],
            'product' => $product === null ? null : [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
            ],
            'balance' => $balancePayload,
            'movements' => $movements,
            'costEvents' => $costEvents,
        ]);
    }

    /**
     * Inisialisasi saldo awal (sekali pakai, idempotent).
     */
    public function storeOpening(StoreOpeningStockRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->inventory->initializeOpeningStock(
                $actor,
                $request->location(),
                $request->lines(),
                $request->string('idempotency_key')->value(),
            );
        } catch (DomainException $e) {
            $this->fail($e, [
                'INVENTORY_OPENING_ALREADY_SET' => 'lines',
                'INVENTORY_QUANTITY_INVALID' => 'lines',
                'INVENTORY_VALUE_INVALID' => 'lines',
                'INVENTORY_IDEMPOTENCY_MISMATCH' => 'idempotency_key',
                'INVENTORY_OPENING_IN_PROGRESS' => 'idempotency_key',
                'INVENTORY_OPENING_EMPTY' => 'lines',
            ]);
        }

        return redirect()->route('inventory.index', ['location' => $request->string('location_id')->value()])
            ->with('status', 'Saldo awal persediaan berhasil disimpan.');
    }
}
