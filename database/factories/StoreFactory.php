<?php

namespace Database\Factories;

use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Store> */
class StoreFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'slug' => fake()->unique()->slug(3),
            'description' => fake()->sentence(),
            'address_line_1' => fake()->streetAddress(),
            'city' => fake()->city(),
            'country_code' => 'AF',
            'timezone' => 'Asia/Kabul',
            'currency' => 'AFN',
            'status' => 'draft',
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => 'active']);
    }
}
