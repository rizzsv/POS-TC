<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aturan domain master produk dan satuan (FT-02).
 *
 * Tanggung jawab:
 * - Business scope: produk, kategori, dan satuan wajib milik business aktor.
 * - Produk dan satuan dasarnya dibuat dalam satu transaksi (atomik).
 * - Tepat satu satuan dasar per produk; faktor satuan dasar selalu 1.
 * - Faktor konversi satuan kemasan bilangan bulat positif (keputusan C2).
 * - Harga beli acuan dan harga jual aktif disimpan per satuan (keputusan C1).
 * - Konflik SKU dari request bersamaan dipetakan menjadi validasi, bukan 500.
 */
class ProductService
{
    /**
     * Membuat produk beserta satuan dasarnya dalam satu transaksi.
     *
     * @param  array{category_id?: string|null, base_unit_id: string, sku: string, name: string, description?: string|null, minimum_stock?: string|int|float, is_active?: bool, purchase_price?: string|int|float, sale_price?: string|int|float}  $data
     */
    public function create(User $actor, array $data): Product
    {
        $categoryId = $data['category_id'] ?? null;

        // Satuan dasar wajib milik business aktor.
        $baseUnit = $this->findUnitInBusiness($actor, $data['base_unit_id']);

        if ($categoryId !== null) {
            $this->assertCategoryInBusiness($actor, $categoryId);
        }

        try {
            return DB::transaction(function () use ($actor, $data, $categoryId, $baseUnit): Product {
                $product = Product::query()->create([
                    'id' => (string) Str::orderedUuid(),
                    'business_id' => $actor->business_id,
                    'category_id' => $categoryId,
                    'base_unit_id' => $baseUnit->id,
                    'sku' => $data['sku'],
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    'minimum_stock' => $data['minimum_stock'] ?? 0,
                    'is_active' => $data['is_active'] ?? true,
                ]);

                ProductUnit::query()->create([
                    'id' => (string) Str::orderedUuid(),
                    'product_id' => $product->id,
                    'unit_id' => $baseUnit->id,
                    'conversion_factor' => 1,
                    'is_base_unit' => true,
                    'allows_decimal' => $baseUnit->allows_decimal,
                    'is_active' => true,
                    'purchase_price' => $data['purchase_price'] ?? 0,
                    'sale_price' => $data['sale_price'] ?? 0,
                ]);

                return $product;
            });
        } catch (UniqueConstraintViolationException) {
            // Dua request bersamaan membuat SKU sama: satu kalah di database.
            // Jangan menghasilkan 500; laporkan sebagai kesalahan validasi.
            throw $this->duplicateSku($data['sku']);
        }
    }

    /**
     * Memperbarui produk beserta harga satuan dasarnya.
     *
     * Satuan dasar tidak diubah di sini: mengubahnya berarti mengubah arti
     * histori kuantitas. Harga satuan kemasan dikelola lewat `updateUnitPrices`.
     *
     * @param  array{category_id?: string|null, sku?: string, name?: string, description?: string|null, minimum_stock?: string|int|float, is_active?: bool, purchase_price?: string|int|float, sale_price?: string|int|float}  $data
     */
    public function update(User $actor, Product $product, array $data): Product
    {
        $this->assertProductInBusiness($actor, $product);

        if (array_key_exists('category_id', $data) && $data['category_id'] !== null) {
            $this->assertCategoryInBusiness($actor, $data['category_id']);
        }

        try {
            return DB::transaction(function () use ($product, $data): Product {
                $product->fill([
                    'category_id' => array_key_exists('category_id', $data) ? $data['category_id'] : $product->category_id,
                    'sku' => $data['sku'] ?? $product->sku,
                    'name' => $data['name'] ?? $product->name,
                    'description' => array_key_exists('description', $data) ? $data['description'] : $product->description,
                    'minimum_stock' => array_key_exists('minimum_stock', $data) ? $data['minimum_stock'] : $product->minimum_stock,
                    'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $product->is_active,
                ])->save();

                $baseUnitRow = $product->productUnits()->where('is_base_unit', true)->first();

                if ($baseUnitRow !== null) {
                    $priceChanges = [];

                    if (array_key_exists('purchase_price', $data)) {
                        $priceChanges['purchase_price'] = $data['purchase_price'];
                    }

                    if (array_key_exists('sale_price', $data)) {
                        $priceChanges['sale_price'] = $data['sale_price'];
                    }

                    if ($priceChanges !== []) {
                        $baseUnitRow->fill($priceChanges)->save();
                    }
                }

                return $product;
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicateSku($data['sku'] ?? $product->sku);
        }
    }

    /**
     * Menghapus produk secara permanen.
     *
     * Produk yang belum direferensikan transaksi boleh dihapus. FT-02 belum
     * memiliki tabel transaksi, sehingga sumber referensi wajib diserahkan
     * pemanggil lewat `$referenceSources`. Daftar kosong berarti sudah
     * dipastikan tidak ada referensi — bukan nilai default, agar pemanggil
     * tidak dapat menghapus produk berhistori karena lupa memeriksa.
     *
     * @param  array<int, string>  $referenceSources  Tabel yang diperiksa sebagai sumber referensi.
     */
    public function delete(User $actor, Product $product, array $referenceSources): void
    {
        $this->assertProductInBusiness($actor, $product);

        foreach ($referenceSources as $source) {
            if (DB::table($source)->where('product_id', $product->id)->exists()) {
                throw new DomainException(
                    'Produk tidak dapat dihapus karena sudah direferensikan transaksi.',
                    'PRODUCT_REFERENCED',
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }
        }

        DB::transaction(function () use ($product): void {
            // Baris satuan ikut dihapus; tidak ada arti produk tanpa satuannya.
            ProductUnit::query()->where('product_id', $product->id)->delete();

            $product->delete();
        });
    }

    /**
     * Menambahkan satuan kemasan pada produk.
     *
     * Keputusan C2: faktor konversi wajib bilangan bulat positif. Nilai
     * pecahan ditolak di service agar klien mendapat pesan validasi, bukan
     * error constraint database.
     *
     * Faktor 1 hanya sah untuk satuan dasar, yang sudah dibuat saat produk
     * dibuat. Satuan kemasan dengan faktor 1 berarti identik dengan satuan
     * dasar, sehingga ditolak.
     *
     * @param  array{purchase_price?: string|int|float, sale_price?: string|int|float}  $prices
     */
    public function addUnit(
        User $actor,
        Product $product,
        string $unitId,
        int|float|string $conversionFactor,
        array $prices = [],
    ): ProductUnit {
        $this->assertProductInBusiness($actor, $product);

        $unit = $this->findUnitInBusiness($actor, $unitId);

        $factor = $this->assertIntegerFactor($conversionFactor);

        if ($factor <= 0) {
            throw new DomainException(
                'Faktor konversi harus lebih besar dari nol.',
                'CONVERSION_FACTOR_INVALID',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        if ($factor === 1) {
            throw new DomainException(
                'Faktor konversi satuan kemasan harus lebih besar dari 1.',
                'CONVERSION_FACTOR_INVALID',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        if ($product->productUnits()->where('unit_id', $unit->id)->exists()) {
            throw new DomainException(
                'Satuan tersebut sudah terdaftar pada produk ini.',
                'PRODUCT_UNIT_DUPLICATE',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        try {
            return ProductUnit::query()->create([
                'id' => (string) Str::orderedUuid(),
                'product_id' => $product->id,
                'unit_id' => $unit->id,
                'conversion_factor' => $factor,
                'is_base_unit' => false,
                'allows_decimal' => $unit->allows_decimal,
                'is_active' => true,
                'purchase_price' => $prices['purchase_price'] ?? 0,
                'sale_price' => $prices['sale_price'] ?? 0,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new DomainException(
                'Satuan tersebut sudah terdaftar pada produk ini.',
                'PRODUCT_UNIT_DUPLICATE',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }
    }

    /**
     * Menghapus satuan dari produk.
     *
     * Satuan dasar tidak boleh dihapus: produk wajib memiliki satu satuan
     * dasar. Perubahan faktor konversi yang sudah dipakai transaksi tidak
     * ditangani FT-02 karena belum ada transaksi.
     */
    public function removeUnit(User $actor, Product $product, ProductUnit $productUnit): void
    {
        $this->assertProductInBusiness($actor, $product);

        if ($productUnit->product_id !== $product->id) {
            throw DomainException::crossBusiness();
        }

        if ($productUnit->is_base_unit) {
            throw new DomainException(
                'Satuan dasar tidak dapat dihapus dari produk.',
                'BASE_UNIT_PROTECTED',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        $productUnit->delete();
    }

    /**
     * Memperbarui harga pada satu satuan produk.
     *
     * Keputusan C1: satu harga tetap per satuan, tanpa tier atau histori.
     * Faktor konversi tidak diubah di sini — mengubahnya akan mengubah arti
     * histori transaksi.
     *
     * @param  array{purchase_price?: string|int|float, sale_price?: string|int|float}  $prices
     */
    public function updateUnitPrices(User $actor, Product $product, ProductUnit $productUnit, array $prices): ProductUnit
    {
        $this->assertProductInBusiness($actor, $product);

        if ($productUnit->product_id !== $product->id) {
            throw DomainException::crossBusiness();
        }

        $changes = [];

        if (array_key_exists('purchase_price', $prices)) {
            $changes['purchase_price'] = $prices['purchase_price'];
        }

        if (array_key_exists('sale_price', $prices)) {
            $changes['sale_price'] = $prices['sale_price'];
        }

        if ($changes !== []) {
            $productUnit->fill($changes)->save();
        }

        return $productUnit;
    }

    /**
     * Memastikan faktor konversi berupa bilangan bulat.
     *
     * Nilai desimal ditolak, bukan dibulatkan: pembulatan diam-diam akan
     * mengubah arti konversi yang tersimpan.
     */
    private function assertIntegerFactor(int|float|string $conversionFactor): int
    {
        $raw = trim((string) $conversionFactor);

        if (preg_match('/^-?\d+$/', $raw) !== 1) {
            throw new DomainException(
                'Faktor konversi harus bilangan bulat.',
                'CONVERSION_FACTOR_NOT_INTEGER',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        return (int) $raw;
    }

    private function findUnitInBusiness(User $actor, string $unitId): Unit
    {
        $unit = Unit::query()
            ->where('business_id', $actor->business_id)
            ->whereKey($unitId)
            ->first();

        if ($unit === null) {
            throw DomainException::crossBusiness();
        }

        return $unit;
    }

    private function assertCategoryInBusiness(User $actor, string $categoryId): void
    {
        $exists = Category::query()
            ->where('business_id', $actor->business_id)
            ->whereKey($categoryId)
            ->exists();

        if (! $exists) {
            throw DomainException::crossBusiness();
        }
    }

    private function assertProductInBusiness(User $actor, Product $product): void
    {
        if ($product->business_id !== $actor->business_id) {
            throw DomainException::crossBusiness();
        }
    }

    private function duplicateSku(string $sku): DomainException
    {
        return new DomainException(
            "SKU \"{$sku}\" sudah dipakai produk lain pada business ini.",
            'SKU_DUPLICATE',
            Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
