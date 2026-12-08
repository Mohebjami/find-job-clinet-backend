<?php

namespace Database\Factories;

use App\Models\Store;
use App\Models\StoreItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StoreItem> */
class StoreItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'name' => fake()->words(3, true),
            'slug' => fake()->unique()->slug(3),
            'sku' => fake()->unique()->bothify('SKU-########'),
            'price_amount' => 1299,
            'stock_quantity' => '20.000',
            'status' => 'draft',
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => 'active']);
    }

    public function byWeight(): static
    {
        return $this->state(fn (array $attributes): array => [
            'sold_by' => 'weight', 'unit' => 'kg', 'quantity_increment' => '0.250', 'minimum_quantity' => '0.250',
        ]);
    }
}
