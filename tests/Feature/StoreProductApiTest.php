<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreCategory;
use App\Models\StoreItem;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class StoreProductApiTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admin_can_create_a_product_with_store_pricing_inventory_and_details(): void
    {
        $this->actingAs(User::factory()->admin()->create(), 'api');
        $store = Store::factory()->create(['currency' => 'AFN']);
        $otherStore = Store::factory()->create();
        $category = StoreCategory::factory()->for($store)->create();

        $response = $this->postJson('/api/v1/admin/stores/'.$store->id.'/products', [
            'name' => 'Red Apples', 'sku' => 'APPLE-1', 'price_amount' => 1299,
            'category_id' => $category->id, 'brand' => 'Farm Fresh', 'description' => 'Fresh apples',
            'stock_quantity' => 20, 'sale_price_amount' => 999,
            'images' => [['url' => 'https://example.com/apple.jpg', 'alt' => 'Red apples']],
            'store_id' => $otherStore->id,
        ]);

        $response->assertCreated()->assertJsonPath('data.store_id', $store->id)
            ->assertJsonPath('data.slug', 'red-apples')->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.category.id', $category->id)->assertJsonPath('data.currency', 'AFN')
            ->assertJsonPath('data.stock_quantity', '20.000')->assertJsonPath('data.is_in_stock', true)
            ->assertJsonPath('data.effective_price_amount', 999)->assertJsonPath('data.is_on_sale', true)
            ->assertJsonPath('data.images.0.alt', 'Red apples')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseHas('store_items', [
            'id' => $response->json('data.id'), 'store_id' => $store->id,
            'sku' => 'APPLE-1', 'price_amount' => 1299, 'brand' => 'Farm Fresh', 'description' => 'Fresh apples',
        ]);
        $this->getJson('/api/v1/admin/stores/'.$store->id.'/items/'.$response->json('data.id'))
            ->assertOk()->assertJsonPath('data.name', 'Red Apples');
    }

    public function test_admin_can_filter_and_paginate_products_with_product_page_links(): void
    {
        $this->actingAs(User::factory()->admin()->create(), 'api');
        $store = Store::factory()->create();
        $first = StoreItem::factory()->active()->for($store)->create(['name' => 'Apple A']);
        StoreItem::factory()->active()->for($store)->create(['name' => 'Apple B']);
        StoreItem::factory()->for($store)->create(['name' => 'Apple Draft']);
        StoreItem::factory()->active()->for($store)->create(['name' => 'Banana']);
        StoreItem::factory()->active()->create(['name' => 'Apple Other Store']);

        $response = $this->getJson('/api/v1/admin/stores/'.$store->id.'/products?status=active&q=Apple&per_page=1&sort=name');

        $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('meta.total', 2)->assertJsonPath('meta.last_page', 2);
        $this->assertStringContainsString('/products?', $response->json('links.next'));
        $this->assertStringContainsString('page=2', $response->json('links.next'));
    }

    public function test_admin_can_read_draft_product_details(): void
    {
        $this->actingAs(User::factory()->admin()->create(), 'api');
        $product = StoreItem::factory()->create();

        $this->getJson('/api/v1/admin/stores/'.$product->store_id.'/products/'.$product->id)
            ->assertOk()->assertJsonPath('data.id', $product->id)->assertJsonPath('data.status', 'draft')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    #[TestWith(['PATCH'])]
    #[TestWith(['PUT'])]
    public function test_admin_can_update_product_fields_without_changing_its_store_or_sku(string $method): void
    {
        $this->actingAs(User::factory()->admin()->create(), 'api');
        $product = StoreItem::factory()->create(['name' => 'Original', 'sku' => 'APPLE-1']);
        $otherStore = Store::factory()->create();

        $this->json($method, '/api/v1/admin/stores/'.$product->store_id.'/products/'.$product->id, [
            'name' => 'Updated', 'price_amount' => 2500, 'status' => 'active', 'store_id' => $otherStore->id,
        ])->assertOk()->assertJsonPath('data.name', 'Updated')->assertJsonPath('data.sku', 'APPLE-1');

        $this->assertDatabaseHas('store_items', [
            'id' => $product->id, 'store_id' => $product->store_id,
            'name' => 'Updated', 'sku' => 'APPLE-1', 'price_amount' => 2500, 'status' => 'active',
        ]);
    }

    public function test_admin_can_soft_delete_a_product_and_it_becomes_inaccessible(): void
    {
        $this->actingAs(User::factory()->admin()->create(), 'api');
        $store = Store::factory()->active()->create();
        $product = StoreItem::factory()->active()->for($store)->create();

        $this->deleteJson('/api/v1/admin/stores/'.$store->id.'/products/'.$product->id)->assertNoContent();

        $this->assertSoftDeleted($product);
        $this->getJson('/api/v1/admin/stores/'.$store->id.'/products/'.$product->id)->assertNotFound();
        $this->getJson('/api/v1/stores/'.$store->id.'/products/'.$product->id)->assertNotFound();
    }

    public function test_product_creation_returns_422_when_required_fields_are_missing(): void
    {
        $this->actingAs(User::factory()->admin()->create(), 'api');
        $store = Store::factory()->create();

        $this->postJson('/api/v1/admin/stores/'.$store->id.'/products')
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'sku', 'price_amount']);

        $this->assertDatabaseCount('store_items', 0);
    }

    public function test_product_creation_returns_422_for_a_category_from_another_store(): void
    {
        $this->actingAs(User::factory()->admin()->create(), 'api');
        $store = Store::factory()->create();
        $otherCategory = StoreCategory::factory()->create();

        $this->postJson('/api/v1/admin/stores/'.$store->id.'/products', [
            'name' => 'Red Apples', 'sku' => 'APPLE-1', 'price_amount' => 1299, 'category_id' => $otherCategory->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('category_id');

        $this->assertDatabaseCount('store_items', 0);
    }

    public function test_public_product_list_only_includes_published_products_from_the_selected_store(): void
    {
        $store = Store::factory()->active()->create();
        $visible = StoreItem::factory()->active()->for($store)->create();
        StoreItem::factory()->for($store)->create();
        StoreItem::factory()->for($store)->create(['status' => 'archived']);
        $inactiveCategory = StoreCategory::factory()->for($store)->create(['is_active' => false]);
        StoreItem::factory()->active()->for($store)->for($inactiveCategory, 'category')->create();
        $deleted = StoreItem::factory()->active()->for($store)->create();
        $deleted->delete();
        StoreItem::factory()->active()->create();

        $this->getJson('/api/v1/stores/'.$store->id.'/products?status=draft')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $visible->id);
    }

    public function test_public_can_read_published_product_details(): void
    {
        $store = Store::factory()->active()->create();
        $product = StoreItem::factory()->active()->for($store)->create();

        $this->getJson('/api/v1/stores/'.$store->id.'/products/'.$product->id)
            ->assertOk()->assertJsonPath('data.id', $product->id)->assertJsonPath('data.store_id', $store->id);
    }

    #[TestWith(['draft'])]
    #[TestWith(['archived'])]
    public function test_public_product_details_return_404_for_unpublished_products(string $status): void
    {
        $store = Store::factory()->active()->create();
        $product = StoreItem::factory()->for($store)->create(['status' => $status]);

        $this->getJson('/api/v1/stores/'.$store->id.'/products/'.$product->id)->assertNotFound();
    }

    #[TestWith(['draft'])]
    #[TestWith(['inactive'])]
    public function test_public_product_routes_return_404_for_unpublished_stores(string $status): void
    {
        $store = Store::factory()->create(['status' => $status]);
        $product = StoreItem::factory()->active()->for($store)->create();

        $this->getJson('/api/v1/stores/'.$store->id.'/products')->assertNotFound();
        $this->getJson('/api/v1/stores/'.$store->id.'/products/'.$product->id)->assertNotFound();
    }
}
