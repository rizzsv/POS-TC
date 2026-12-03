<?php

namespace Database\Factories;

use App\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Business>
 */
class BusinessFactory extends Factory
{
    protected $model = Business::class;

    public function definition(): array
    {
        return [
            'code' => 'BIZ-'.fake()->unique()->numerify('#####'),
            'name' => fake()->company(),
            'legal_name' => fake()->company(),
            'tax_number' => fake()->optional()->numerify('##.##.###.#-###.###'),
            'currency_code' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'address' => fake()->address(),
            'phone' => fake()->numerify('02########'),
            'email' => fake()->unique()->companyEmail(),
            'is_active' => true,
        ];
    }
}
