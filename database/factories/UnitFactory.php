<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Unit>
 */
class UnitFactory extends Factory
{
    protected $model = Unit::class;

    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'code' => 'U-'.fake()->unique()->numerify('#####'),
            'name' => fake()->word(),
            'allows_decimal' => false,
        ];
    }
}
