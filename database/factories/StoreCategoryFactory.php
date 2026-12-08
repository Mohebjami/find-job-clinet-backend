<?php

namespace Database\Factories;

use App\Models\Store;
use App\Models\StoreCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StoreCategory> */
class StoreCategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'name' => fake()->words(2, true),
            'slug' => fake()->unique()->slug(2),
            'is_active' => true,
        ];
    }
}
