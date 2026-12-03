<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    protected $model = Role::class;

    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'name' => fake()->unique()->jobTitle(),
            'description' => null,
            'is_system_role' => false,
        ];
    }

    public function owner(): static
    {
        return $this->state(fn () => ['name' => Role::OWNER, 'is_system_role' => true]);
    }
}
