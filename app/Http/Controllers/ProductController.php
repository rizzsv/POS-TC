<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Http\Requests\Products\StoreProductRequest;
use App\Http\Requests\Products\StoreProductUnitRequest;
use App\Http\Requests\Products\UpdateProductRequest;
use App\Http\Requests\Products\UpdateProductUnitPriceRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\ProductService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function __construct(private readonly ProductService $products) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        $search = trim((string) $request->query('search', ''));
        $categoryId = $request->query('category');
        $canViewPurchasePrice = $actor->hasPermission('dashboard.view');

        $productUnitColumns = [
            'id',
            'product_id',
            'unit_id',
            'conversion_factor',
            'is_base_unit',
            'allows_decimal',
            'sale_price',
        ];

        if ($canViewPurchasePrice) {
            $productUnitColumns[] = 'purchase_price';
        }

        // Business scope dari sesi, bukan input klien.
        // Eager load mencegah N+1 pada daftar. Kolom internal dan harga beli
        // tidak dikirim ke pengguna tanpa `dashboard.view` (AC-SEC-02).
        $products = Product::query()
            ->where('business_id', $actor->business_id)
            ->select(['id', 'sku', 'name', 'description', 'minimum_stock', 'is_active', 'category_id', 'base_unit_id'])
            ->with([
                'category:id,name',
                'baseUnit:id,code,name',
                'productUnits' => fn ($q) => $q
                    ->select($productUnitColumns)
                    ->orderByDesc('is_base_unit')
                    ->orderBy('created_at'),
                'productUnits.unit:id,code,name',
            ])
            ->when($search !== '', fn ($q) => $q->where(
                fn ($inner) => $inner
                    ->where('name', 'ilike', "%{$search}%")
                    ->orWhere('sku', 'ilike', "%{$search}%"),
            ))
            ->when(is_string($categoryId) && $categoryId !== '', fn ($q) => $q->where('category_id', $categoryId))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('products/Index', [
            'products' => $products,
            'categories' => Category::query()
                ->where('business_id', $actor->business_id)
                ->orderBy('name')
                ->get(['id', 'name']),
            'units' => Unit::query()
                ->where('business_id', $actor->business_id)
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'allows_decimal']),
            'filters' => ['search' => $search, 'category' => $categoryId],
            'can' => [
                'create' => $actor->hasPermission('products.create'),
                'update' => $actor->hasPermission('products.update'),
                'delete' => $actor->hasPermission('products.delete'),
                'manage_units' => $actor->hasPermission('units.manage'),
                'manage_categories' => $actor->hasPermission('categories.manage'),
                'view_cost' => $canViewPurchasePrice,
            ],
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->products->create($actor, $request->validated());
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('products.index')->with('status', 'Produk berhasil dibuat.');
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        // Business scope ditegakkan service; objek business lain menghasilkan 404.
        try {
            $this->products->update($actor, $product, $request->validated());
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('products.index')->with('status', 'Produk berhasil diperbarui.');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        // `stock_movements` adalah referensi transaksional pertama terhadap
        // produk (FT-07). Produk yang sudah punya histori stok tidak dapat
        // dihapus; koreksi dilakukan lewat mutasi baru, bukan menghapus jejak.
        // Sumber referensi modul pembelian/penjualan ditambahkan pada FT-05/FT-10.
        try {
            $this->products->delete($actor, $product, ['stock_movements']);
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('products.index')->with('status', 'Produk berhasil dihapus.');
    }

    public function storeUnit(StoreProductUnitRequest $request, Product $product): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validated();

        try {
            $this->products->addUnit(
                $actor,
                $product,
                $validated['unit_id'],
                $validated['conversion_factor'],
                [
                    'purchase_price' => $validated['purchase_price'] ?? 0,
                    'sale_price' => $validated['sale_price'] ?? 0,
                ],
            );
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('products.index')->with('status', 'Satuan berhasil ditambahkan.');
    }

    public function updateUnitPrice(
        UpdateProductUnitPriceRequest $request,
        Product $product,
        ProductUnit $productUnit,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->products->updateUnitPrices($actor, $product, $productUnit, $request->validated());
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('products.index')->with('status', 'Harga satuan berhasil diperbarui.');
    }

    public function destroyUnit(Request $request, Product $product, ProductUnit $productUnit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->products->removeUnit($actor, $product, $productUnit);
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('products.index')->with('status', 'Satuan berhasil dihapus.');
    }

    /**
     * Memetakan domain error ke field form yang tepat.
     *
     * `DomainException` FT-01 merender pesan lewat `back()->withErrors()`
     * pada key `authorization`. Key tersebut tidak di-share ke props Inertia,
     * sehingga pesan tidak pernah sampai ke form dan pengguna hanya melihat
     * HTTP 422 tanpa penjelasan. Mengubahnya menjadi `ValidationException`
     * memakai jalur validasi standar Laravel sekaligus menaruh pesan pada
     * field yang benar, tanpa mengubah kelas atau perilaku FT-01.
     */
    private function fail(DomainException $e): never
    {
        // Objek lintas business bukan kesalahan input: `DomainException::render()`
        // harus menghasilkan 404 agar keberadaan objek tidak bocor. Menerjemahkannya
        // menjadi ValidationException mengubahnya jadi 302 dengan pesan validasi.
        if ($e->errorCode === 'BUSINESS_SCOPE_DENIED') {
            throw $e;
        }

        $field = match ($e->errorCode) {
            'SKU_DUPLICATE' => 'sku',
            'CONVERSION_FACTOR_INVALID', 'CONVERSION_FACTOR_NOT_INTEGER', 'PRODUCT_UNIT_DUPLICATE' => 'conversion_factor',
            'BASE_UNIT_PROTECTED', 'UNIT_IN_USE' => 'unit_id',
            'CATEGORY_NAME_DUPLICATE' => 'name',
            'UNIT_CODE_DUPLICATE' => 'code',
            'PRODUCT_REFERENCED' => 'product',
            default => 'authorization',
        };

        throw ValidationException::withMessages([$field => $e->getMessage()]);
    }
}
