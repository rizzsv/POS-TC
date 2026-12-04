<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'category_id' => null,
            // Satuan dasar wajib satu business dengan produk; diisi lewat state.
            'base_unit_id' => Unit::factory(),
            'sku' => 'SKU-'.fake()->unique()->numerify('######'),
            'name' => fake()->words(3, true),
            'description' => null,
            'minimum_stock' => 0,
        ];
    }
}
