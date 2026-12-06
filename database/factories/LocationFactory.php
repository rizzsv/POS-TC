<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Location>
 */
class LocationFactory extends Factory
{
    protected $model = Location::class;

    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'code' => 'LOC-'.fake()->unique()->numerify('####'),
            'name' => 'Gudang '.fake()->city(),
            'address' => fake()->address(),
            'is_active' => true,
            'is_locked' => false,
        ];
    }
}
