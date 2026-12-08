<?php

namespace Database\Seeders;

use App\Models\Store;
use App\Models\StoreCategory;
use Illuminate\Database\Seeder;

class StoreCategorySeeder extends Seeder
{
    public function run(): void
    {
        $store = Store::query()->latest('id')->firstOrFail();

        foreach (['Produce', 'Dairy', 'Bakery'] as $name) {
            StoreCategory::factory()->for($store)->create(['name' => $name]);
        }

        $this->call(StoreItemSeeder::class);
    }
}
