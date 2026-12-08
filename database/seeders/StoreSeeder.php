<?php

namespace Database\Seeders;

use App\Models\Store;
use Illuminate\Database\Seeder;

class StoreSeeder extends Seeder
{
    public function run(): void
    {
        Store::factory()->active()->create([
            'name' => 'Demo Fresh Market',
            'description' => 'Sample grocery store for local development.',
        ]);
        $this->call(StoreCategorySeeder::class);
    }
}
