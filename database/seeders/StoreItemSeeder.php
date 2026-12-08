<?php

namespace Database\Seeders;

use App\Models\Store;
use App\Models\StoreItem;
use Illuminate\Database\Seeder;

class StoreItemSeeder extends Seeder
{
    public function run(): void
    {
        $store = Store::query()->latest('id')->firstOrFail();

        foreach ($store->categories()->get() as $category) {
            StoreItem::factory()->active()->for($store)->for($category, 'category')->count(3)->create();
        }
    }
}
