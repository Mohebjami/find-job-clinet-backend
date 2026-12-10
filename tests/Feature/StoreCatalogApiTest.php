<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreCategory;
use App\Models\StoreItem;
use App\Models\User;
use App\Services\JwtTokenService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class StoreCatalogApiTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['jwt.secret' => 'test-jwt-secret-at-least-32-bytes-long']);
    }

    #[DataProvider('adminEndpoints')]
    public function test_admin_endpoints_return_401_without_authentication(string $method, string $path): void
    {
        [$store, $category, $item] = $this->catalogRecords();
        $path = str_replace(['{store}', '{category}', '{item}'], [$store->id, $category->id, $item->id], $path);

        $this->json($method, '/api/v1/admin/'.$path)->assertUnauthorized();
        $this->assertDatabaseCount('stores', 1);
        $this->assertDatabaseCount('store_items', 1);
    }

    #[DataProvider('adminEndpoints')]
    public function test_admin_endpoints_return_403_for_customers(string $method, string $path): void
    {
        [$store, $category, $item] = $this->catalogRecords();
        $path = str_replace(['{store}', '{category}', '{item}'], [$store->id, $category->id, $item->id], $path);
        $this->actingAs(User::factory()->create(), 'api');

        $this->json($method, '/api/v1/admin/'.$path)->assertForbidden();
        $this->assertFalse($store->fresh()->trashed());
        $this->assertFalse($item->fresh()->trashed());
    }

    public static function adminEndpoints(): array
    {
        return [
            ['GET', 'stores'], ['POST', 'stores'], ['GET', 'stores/{store}'],
            ['PATCH', 'stores/{store}'], ['DELETE', 'stores/{store}'],
            ['GET', 'stores/{store}/categories'], ['POST', 'stores/{store}/categories'],
            ['GET', 'stores/{store}/categories/{category}'], ['PATCH', 'stores/{store}/categories/{category}'], ['DELETE', 'stores/{store}/categories/{category}'],
            ['GET', 'stores/{store}/items'], ['POST', 'stores/{store}/items'],
            ['GET', 'stores/{store}/items/{item}'], ['PATCH', 'stores/{store}/items/{item}'], ['DELETE', 'stores/{store}/items/{item}'],
            ['GET', 'stores/{store}/products'], ['POST', 'stores/{store}/products'],
            ['GET', 'stores/{store}/products/{item}'], ['PUT', 'stores/{store}/products/{item}'],
            ['PATCH', 'stores/{store}/products/{item}'], ['DELETE', 'stores/{store}/products/{item}'],
        ];
    }

    public function test_admin_can_create_a_store_with_all_details_and_safe_defaults(): void
    {
        $this->admin();
        $response = $this->postJson('/api/v1/admin/stores', $this->storePayload([
            'id' => 9999, 'is_admin' => true,
            'description' => 'Fresh groceries', 'logo_url' => 'https://example.com/logo.png',
            'cover_url' => 'https://example.com/cover.jpg', 'phone' => '+93700000000', 'email' => 'shop@example.com',
            'address_line_2' => 'Floor 1', 'state' => 'Kabul', 'postal_code' => '1001',
            'latitude' => '34.5553000', 'longitude' => '69.2075000',
            'is_featured' => true, 'delivery_enabled' => true, 'pickup_enabled' => true,
            'minimum_order_amount' => 50000, 'delivery_fee_amount' => 2500,
            'delivery_min_minutes' => 20, 'delivery_max_minutes' => 50, 'delivery_radius_km' => '12.50',
            'opening_hours' => [['day' => 1, 'opens_at' => '08:00', 'closes_at' => '22:00']],
        ]))->assertCreated()->assertJsonPath('data.slug', 'fresh-market')
            ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.currency', 'AFN')
            ->assertJsonPath('data.latitude', '34.5553000')->assertJsonPath('data.delivery_radius_km', '12.50')
            ->assertJsonPath('data.opening_hours.0.opens_at', '08:00')->assertJsonMissingPath('data.is_admin')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertNotSame(9999, $response->json('data.id'));
        $this->assertDatabaseHas('stores', ['id' => $response->json('data.id'), 'name' => 'Fresh Market', 'minimum_order_amount' => 50000]);
    }

    public function test_admin_bearer_token_uses_existing_authentication_and_revocation_takes_effect(): void
    {
        $admin = User::factory()->admin()->create();
        $token = app(JwtTokenService::class)->issue($admin)->accessToken;
        $this->withToken($token)->postJson('/api/v1/admin/stores', $this->storePayload())->assertCreated();
        $admin->is_admin = false;
        $admin->save();
        Auth::forgetGuards();

        $this->withToken($token)->getJson('/api/v1/admin/stores')->assertForbidden();
        $this->assertDatabaseCount('stores', 1);
    }

    public function test_partial_store_update_preserves_fields_and_admin_can_list_drafts(): void
    {
        $this->admin();
        $store = Store::factory()->create(['name' => 'Original', 'slug' => 'original']);

        $this->patchJson('/api/v1/admin/stores/'.$store->id, ['name' => 'Updated', 'status' => 'active'])
            ->assertOk()->assertJsonPath('data.name', 'Updated')->assertJsonPath('data.slug', 'original');
        $this->assertDatabaseHas('stores', ['id' => $store->id, 'name' => 'Updated', 'status' => 'active']);
        Store::factory()->create();
        $this->getJson('/api/v1/admin/stores?status=draft')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_store_delete_hides_its_categories_and_items_from_public_and_admin_routes(): void
    {
        $this->admin();
        [$store, $category, $item] = $this->catalogRecords();

        $this->deleteJson('/api/v1/admin/stores/'.$store->id)->assertNoContent();
        $this->assertSoftDeleted($store);
        $this->getJson('/api/v1/stores/'.$store->id)->assertNotFound();
        $this->getJson('/api/v1/stores/'.$store->id.'/categories')->assertNotFound();
        $this->getJson('/api/v1/stores/'.$store->id.'/items/'.$item->id)->assertNotFound();
        $this->getJson('/api/v1/admin/stores/'.$store->id.'/items')->assertNotFound();
        $this->getJson('/api/v1/stores')->assertJsonCount(0, 'data');
    }

    public function test_admin_can_create_update_read_and_delete_an_empty_category(): void
    {
        $this->admin();
        $store = Store::factory()->create();
        $path = '/api/v1/admin/stores/'.$store->id.'/categories';
        $response = $this->postJson($path, [
            'name' => 'Fruit & Vegetables', 'description' => 'Fresh produce', 'sort_order' => 2,
            'image_url' => 'https://example.com/produce.png', 'store_id' => 9999,
        ])->assertCreated()->assertJsonPath('data.slug', 'fruit-vegetables')->assertJsonPath('data.store_id', $store->id);
        $categoryId = $response->json('data.id');
        $this->assertDatabaseHas('store_categories', ['id' => $categoryId, 'store_id' => $store->id]);
        $this->patchJson($path.'/'.$categoryId, ['name' => 'Produce', 'is_active' => false])
            ->assertOk()->assertJsonPath('data.is_active', false)->assertJsonPath('data.slug', 'fruit-vegetables');
        $this->getJson($path.'/'.$categoryId)->assertOk()->assertJsonPath('data.name', 'Produce');
        $this->getJson($path.'?is_active=0')->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson($path.'/'.$categoryId)->assertNoContent();
        $this->assertSoftDeleted('store_categories', ['id' => $categoryId]);
    }

    public function test_admin_can_define_weighted_items_with_price_inventory_and_all_attributes(): void
    {
        $this->admin();
        $store = Store::factory()->active()->create();
        $category = StoreCategory::factory()->for($store)->create();
        $response = $this->postJson('/api/v1/admin/stores/'.$store->id.'/items', $this->itemPayload([
            'category_id' => $category->id, 'barcode' => '1234567890123', 'brand' => 'Farm Fresh',
            'description' => 'Fresh organic apples', 'size' => '1 kg', 'sold_by' => 'weight', 'unit' => 'kg',
            'quantity_increment' => '0.250', 'minimum_quantity' => '0.500', 'maximum_quantity' => '10.000',
            'stock_quantity' => '25.750', 'sale_price_amount' => 899, 'tax_rate_basis_points' => 500,
            'ingredients' => 'Apples', 'storage_instructions' => 'Keep refrigerated', 'country_of_origin' => 'af',
            'images' => [['url' => 'https://example.com/apple.jpg', 'alt' => 'Red apple']],
            'attributes' => [['name' => 'Color', 'value' => 'Red'], ['name' => 'Organic', 'value' => 'Yes']],
            'nutrition' => [['name' => 'Energy per 100 g', 'amount' => 52, 'unit' => 'kcal']],
            'dietary_tags' => ['vegan', 'organic'], 'allergens' => [],
            'status' => 'active', 'is_featured' => true, 'store_id' => 9999,
        ]))->assertCreated()->assertJsonPath('data.store_id', $store->id)->assertJsonPath('data.currency', 'AFN')
            ->assertJsonPath('data.category.id', $category->id)->assertJsonPath('data.stock_quantity', '25.750')
            ->assertJsonPath('data.effective_price_amount', 899)->assertJsonPath('data.is_on_sale', true)
            ->assertJsonPath('data.is_in_stock', true)->assertJsonPath('data.attributes.0.value', 'Red')
            ->assertJsonPath('data.country_of_origin', 'AF')->assertJsonPath('data.tax_rate_basis_points', 500);

        $item = StoreItem::query()->findOrFail($response->json('data.id'));
        $this->assertSame('25.750', $item->stock_quantity);
        $this->assertSame('Energy per 100 g', $item->nutrition[0]['name']);
        $this->assertSame(52, $item->nutrition[0]['amount']);
        $this->assertSame('kcal', $item->nutrition[0]['unit']);
        $this->getJson('/api/v1/stores/'.$store->id.'/items/'.$item->id)->assertOk()->assertJsonPath('data.images.0.alt', 'Red apple');
    }

    public function test_partial_item_update_preserves_fields_and_supports_clearing_nullable_attributes(): void
    {
        $this->admin();
        $store = Store::factory()->create();
        $item = StoreItem::factory()->for($store)->create(['description' => 'Original', 'brand' => 'Brand', 'attributes' => [['name' => 'Color', 'value' => 'Red']]]);

        $this->patchJson('/api/v1/admin/stores/'.$store->id.'/items/'.$item->id, [
            'description' => null, 'price_amount' => 2500, 'attributes' => [], 'is_available' => false,
        ])->assertOk()->assertJsonPath('data.description', null)->assertJsonPath('data.brand', 'Brand')
            ->assertJsonPath('data.attributes', [])->assertJsonPath('data.is_in_stock', false);
        $this->assertDatabaseHas('store_items', ['id' => $item->id, 'price_amount' => 2500, 'description' => null, 'is_available' => false]);
    }

    #[DataProvider('crossStoreEndpoints')]
    public function test_cross_store_nested_resources_return_404(string $method, string $prefix, string $resource): void
    {
        $this->admin();
        [$store, $category, $item] = $this->catalogRecords();
        $otherStore = Store::factory()->active()->create();
        $id = $resource === 'categories' ? $category->id : $item->id;

        $this->json($method, '/api/v1/'.$prefix.'stores/'.$otherStore->id.'/'.$resource.'/'.$id, ['name' => 'Changed'])
            ->assertNotFound();
        $this->assertSame($store->id, $item->fresh()->store_id);
        $this->assertFalse($category->fresh()->trashed());
    }

    public static function crossStoreEndpoints(): array
    {
        return [
            ['GET', '', 'items'], ['GET', '', 'categories'], ['GET', 'admin/', 'items'], ['GET', 'admin/', 'categories'],
            ['PATCH', 'admin/', 'items'], ['PATCH', 'admin/', 'categories'], ['DELETE', 'admin/', 'items'], ['DELETE', 'admin/', 'categories'],
            ['GET', '', 'products'], ['GET', 'admin/', 'products'], ['PUT', 'admin/', 'products'],
            ['PATCH', 'admin/', 'products'], ['DELETE', 'admin/', 'products'],
        ];
    }

    public function test_item_category_must_belong_to_the_same_store_and_not_be_deleted(): void
    {
        $this->admin();
        $store = Store::factory()->create();
        $foreignCategory = StoreCategory::factory()->create();
        $path = '/api/v1/admin/stores/'.$store->id.'/items';
        $this->postJson($path, $this->itemPayload(['category_id' => $foreignCategory->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $category = StoreCategory::factory()->for($store)->create();
        $category->delete();
        $this->postJson($path, $this->itemPayload(['category_id' => $category->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->assertDatabaseCount('store_items', 0);
    }

    public function test_nonempty_category_cannot_be_deleted_until_items_are_moved_or_deleted(): void
    {
        $this->admin();
        [$store, $category, $item] = $this->catalogRecords();
        $path = '/api/v1/admin/stores/'.$store->id;
        $this->deleteJson($path.'/categories/'.$category->id)->assertUnprocessable()->assertJsonValidationErrors('category');
        $this->assertFalse($category->fresh()->trashed());
        $this->patchJson($path.'/items/'.$item->id, ['category_id' => null])->assertOk()->assertJsonPath('data.category_id', null);
        $this->deleteJson($path.'/categories/'.$category->id)->assertNoContent();
        $this->assertSoftDeleted($category);
    }

    public function test_deleted_item_is_hidden_and_its_sku_remains_reserved_in_its_store(): void
    {
        $this->admin();
        [$store, $category, $item] = $this->catalogRecords();
        $path = '/api/v1/admin/stores/'.$store->id.'/items';
        $this->deleteJson($path.'/'.$item->id)->assertNoContent();
        $this->assertSoftDeleted($item);
        $this->getJson('/api/v1/stores/'.$store->id.'/items/'.$item->id)->assertNotFound();
        $this->getJson($path)->assertJsonCount(0, 'data');
        $this->postJson($path, $this->itemPayload(['sku' => $item->sku]))->assertUnprocessable()->assertJsonValidationErrors('sku');
    }

    public function test_item_skus_and_slugs_are_unique_per_store_and_can_be_reused_in_other_stores(): void
    {
        $this->admin();
        $store = Store::factory()->create();
        StoreItem::factory()->for($store)->create(['sku' => 'APPLE-1', 'slug' => 'red-apples']);
        $this->postJson('/api/v1/admin/stores/'.$store->id.'/items', $this->itemPayload())
            ->assertUnprocessable()->assertJsonValidationErrors(['sku', 'slug']);
        $other = Store::factory()->create();
        $this->postJson('/api/v1/admin/stores/'.$other->id.'/items', $this->itemPayload())->assertCreated();
        $this->assertDatabaseCount('store_items', 2);
    }

    public function test_public_catalog_hides_drafts_inactive_categories_and_archived_items_even_with_status_override(): void
    {
        [$store, $category, $item] = $this->catalogRecords();
        $draftStore = Store::factory()->create();
        StoreItem::factory()->for($store)->create();
        StoreItem::factory()->for($store)->create(['status' => 'archived']);
        $inactive = StoreCategory::factory()->for($store)->create(['is_active' => false]);
        $hidden = StoreItem::factory()->active()->for($store)->for($inactive, 'category')->create();
        $this->getJson('/api/v1/stores?status=draft')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $store->id);
        $this->getJson('/api/v1/stores/'.$draftStore->id)->assertNotFound();
        $this->getJson('/api/v1/stores/'.$draftStore->id.'/items')->assertNotFound();
        $this->getJson('/api/v1/stores/'.$store->id)->assertOk()->assertJsonCount(1, 'data.categories');
        $this->getJson('/api/v1/stores/'.$store->id.'/categories/'.$category->id)->assertOk();
        $this->getJson('/api/v1/stores/'.$store->id.'/categories/'.$inactive->id)->assertNotFound();
        $this->getJson('/api/v1/stores/'.$store->id.'/items?status=draft')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $item->id);
        $this->getJson('/api/v1/stores/'.$store->id.'/items/'.$hidden->id)->assertNotFound();
        $this->admin();
        $this->getJson('/api/v1/admin/stores/'.$store->id.'/items?status=draft')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/stores/'.$store->id.'/items/'.$hidden->id)->assertOk();
    }

    public function test_item_search_price_filters_sorting_and_pagination_use_current_sale_prices(): void
    {
        $this->freezeTime();
        $store = Store::factory()->active()->create();
        $category = StoreCategory::factory()->for($store)->create();
        StoreItem::factory()->active()->for($store)->for($category, 'category')->create(['name' => 'Apple Premium', 'price_amount' => 2000, 'sale_price_amount' => 500, 'sale_ends_at' => now()->addDay()]);
        StoreItem::factory()->active()->for($store)->for($category, 'category')->create(['name' => 'Apple Basic', 'price_amount' => 1000]);
        StoreItem::factory()->active()->for($store)->create(['name' => 'Bananas', 'price_amount' => 300]);
        $query = '?q=Apple&category_id='.$category->id.'&min_price_amount=400&max_price_amount=1500&sort=price&per_page=1';
        $path = '/api/v1/stores/'.$store->id.'/items';
        $this->getJson($path.$query)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.name', 'Apple Premium')->assertJsonPath('data.0.effective_price_amount', 500);
        $this->getJson($path.$query.'&page=2')->assertOk()->assertJsonPath('data.0.name', 'Apple Basic');
        $this->getJson($path.'?max_price_amount=500')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_store_search_and_fulfillment_filters_are_paginated(): void
    {
        Store::factory()->active()->create(['name' => 'Kabul Fresh', 'city' => 'Kabul', 'pickup_enabled' => true]);
        Store::factory()->active()->create(['name' => 'Kabul Other', 'city' => 'Kabul', 'pickup_enabled' => false]);
        $this->getJson('/api/v1/stores?q=Fresh&city=Kabul&pickup_enabled=1&per_page=1')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.name', 'Kabul Fresh');
    }

    #[TestWith([null, null, true, 500])]
    #[TestWith(['2026-12-01T00:00:00Z', null, false, 1000])]
    #[TestWith([null, '2026-11-25T00:00:00Z', false, 1000])]
    #[TestWith(['2026-11-26T00:00:00Z', '2026-11-27T00:00:00Z', true, 500])]
    #[TestWith([null, '2026-11-26T12:00:00Z', false, 1000])]
    public function test_sale_schedule_returns_expected_effective_prices(?string $starts, ?string $ends, bool $onSale, int $price): void
    {
        $this->travelTo('2026-11-26 12:00:00');
        $store = Store::factory()->active()->create();
        $item = StoreItem::factory()->active()->for($store)->create([
            'price_amount' => 1000, 'sale_price_amount' => 500, 'sale_starts_at' => $starts, 'sale_ends_at' => $ends,
        ]);
        $this->getJson('/api/v1/stores/'.$store->id.'/items/'.$item->id)->assertOk()
            ->assertJsonPath('data.is_on_sale', $onSale)->assertJsonPath('data.effective_price_amount', $price);
    }

    public function test_sale_dates_are_saved_and_returned_in_utc(): void
    {
        $this->admin();
        $store = Store::factory()->create();
        $this->postJson('/api/v1/admin/stores/'.$store->id.'/items', $this->itemPayload([
            'sale_price_amount' => 500, 'sale_starts_at' => '2026-11-26T12:00:00+04:30', 'sale_ends_at' => '2026-11-27T12:00:00+04:30',
        ]))->assertCreated()->assertJsonPath('data.sale_starts_at', '2026-11-26T07:30:00.000000Z');
        $this->assertDatabaseHas('store_items', ['sale_starts_at' => '2026-11-26 07:30:00']);
    }

    public function test_inventory_filters_account_for_minimum_order_quantity_and_untracked_inventory(): void
    {
        $store = Store::factory()->active()->create();
        StoreItem::factory()->active()->for($store)->create(['name' => 'Insufficient', 'minimum_quantity' => 3, 'stock_quantity' => 2]);
        StoreItem::factory()->active()->for($store)->create(['name' => 'Unlimited', 'track_inventory' => false, 'stock_quantity' => 0]);
        StoreItem::factory()->active()->for($store)->create(['name' => 'Unavailable', 'is_available' => false]);
        $path = '/api/v1/stores/'.$store->id.'/items';
        $this->getJson($path.'?in_stock=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Unlimited')->assertJsonPath('data.0.is_in_stock', true);
        $this->getJson($path.'?in_stock=0')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.is_in_stock', false);
    }

    public function test_sale_schedules_support_dates_beyond_the_mysql_timestamp_range(): void
    {
        $this->admin();
        $store = Store::factory()->create();

        $this->postJson('/api/v1/admin/stores/'.$store->id.'/items', $this->itemPayload([
            'sale_price_amount' => 500, 'sale_starts_at' => '2099-01-01T00:00:00Z', 'sale_ends_at' => '2099-01-02T00:00:00Z',
        ]))->assertCreated()->assertJsonPath('data.sale_starts_at', '2099-01-01T00:00:00.000000Z');
        $this->assertDatabaseHas('store_items', ['sale_starts_at' => '2099-01-01 00:00:00']);
    }

    public function test_partial_updates_validate_against_existing_prices_quantities_and_sale_windows(): void
    {
        $this->admin();
        $store = Store::factory()->create();
        $item = StoreItem::factory()->for($store)->create(['price_amount' => 1000, 'sale_price_amount' => 800]);
        $path = '/api/v1/admin/stores/'.$store->id.'/items/'.$item->id;
        $this->patchJson($path, ['price_amount' => 700])->assertUnprocessable()->assertJsonValidationErrors('sale_price_amount');
        $this->assertSame(1000, $item->fresh()->price_amount);
        $this->patchJson($path, ['minimum_quantity' => 5, 'maximum_quantity' => 3])->assertUnprocessable()->assertJsonValidationErrors('maximum_quantity');
        $this->assertSame('1.000', $item->fresh()->minimum_quantity);
        $this->patchJson($path, ['sale_price_amount' => null])->assertOk()->assertJsonPath('data.is_on_sale', false);
    }

    public function test_currency_change_is_rejected_after_items_exist_including_deleted_items(): void
    {
        $this->admin();
        $store = Store::factory()->create();
        $item = StoreItem::factory()->for($store)->create();
        $item->delete();
        $this->patchJson('/api/v1/admin/stores/'.$store->id, ['currency' => 'USD'])
            ->assertUnprocessable()->assertJsonValidationErrors('currency')
            ->assertJsonPath('errors.currency.0', 'Currency cannot change after items have been added.');
        $this->assertSame('AFN', $store->fresh()->currency);
    }

    #[DataProvider('invalidItems')]
    public function test_invalid_item_data_returns_422_without_saving(array $overrides, string $field): void
    {
        $this->admin();
        $store = Store::factory()->create();
        $this->postJson('/api/v1/admin/stores/'.$store->id.'/items', $this->itemPayload($overrides))
            ->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('store_items', 0);
    }

    public static function invalidItems(): array
    {
        return [
            'negative price' => [['price_amount' => -1], 'price_amount'],
            'fractional money' => [['price_amount' => 12.99], 'price_amount'],
            'overflow money' => [['price_amount' => 2000000001], 'price_amount'],
            'sale above regular' => [['sale_price_amount' => 1500], 'sale_price_amount'],
            'sale equal regular' => [['sale_price_amount' => 1299], 'sale_price_amount'],
            'sale without price' => [['sale_starts_at' => '2026-12-01'], 'sale_price_amount'],
            'sale outside supported calendar' => [['sale_price_amount' => 500, 'sale_starts_at' => '0999-01-01T00:00:00Z'], 'sale_starts_at'],
            'reversed sale dates' => [['sale_price_amount' => 500, 'sale_starts_at' => '2026-12-02', 'sale_ends_at' => '2026-12-01'], 'sale_ends_at'],
            'wrong measurement unit' => [['sold_by' => 'weight', 'unit' => 'ml'], 'unit'],
            'zero increment' => [['quantity_increment' => 0], 'quantity_increment'],
            'fractional unit stock' => [['stock_quantity' => '1.250'], 'stock_quantity'],
            'negative stock' => [['stock_quantity' => -1], 'stock_quantity'],
            'excess precision' => [['quantity_increment' => '0.0001'], 'quantity_increment'],
            'misaligned minimum' => [['sold_by' => 'weight', 'unit' => 'kg', 'quantity_increment' => '0.250', 'minimum_quantity' => '0.300'], 'minimum_quantity'],
            'invalid status' => [['status' => 'published'], 'status'],
            'invalid tax' => [['tax_rate_basis_points' => 10001], 'tax_rate_basis_points'],
            'nested unexpected key' => [['attributes' => [['name' => 'Color', 'value' => 'Red', 'is_admin' => true]]], 'attributes.0'],
            'nested value missing' => [['attributes' => [['name' => 'Color']]], 'attributes.0.value'],
            'duplicate attributes' => [['attributes' => [['name' => 'Color', 'value' => 'Red'], ['name' => 'Color', 'value' => 'Blue']]], 'attributes.0.name'],
            'non-http image' => [['images' => [['url' => 'file:///etc/passwd']]], 'images.0.url'],
            'negative nutrition' => [['nutrition' => [['name' => 'Energy', 'amount' => -1, 'unit' => 'kcal']]], 'nutrition.0.amount'],
            'non-list tags' => [['dietary_tags' => ['key' => 'vegan']], 'dietary_tags'],
            'invalid boolean' => [['track_inventory' => 'yes'], 'track_inventory'],
        ];
    }

    #[DataProvider('invalidStores')]
    public function test_invalid_store_data_returns_422_without_saving(array $overrides, string $field): void
    {
        $this->admin();
        $this->postJson('/api/v1/admin/stores', $this->storePayload($overrides))->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('stores', 0);
    }

    public static function invalidStores(): array
    {
        return [
            'invalid timezone' => [['timezone' => 'Unknown/City'], 'timezone'],
            'bad latitude' => [['latitude' => 91, 'longitude' => 70], 'latitude'],
            'coordinate missing' => [['latitude' => 34], 'latitude'],
            'invalid currency' => [['currency' => 'ABCD'], 'currency'],
            'negative fee' => [['delivery_fee_amount' => -1], 'delivery_fee_amount'],
            'reversed delivery window' => [['delivery_min_minutes' => 60, 'delivery_max_minutes' => 30], 'delivery_max_minutes'],
            'invalid hours' => [['opening_hours' => [['day' => 1, 'opens_at' => '25:00', 'closes_at' => '22:00']]], 'opening_hours.0.opens_at'],
            'duplicate day' => [['opening_hours' => [['day' => 1, 'opens_at' => '08:00', 'closes_at' => '22:00'], ['day' => 1, 'opens_at' => '09:00', 'closes_at' => '23:00']]], 'opening_hours.0.day'],
            'unsafe slug' => [['slug' => '../admin'], 'slug'],
            'null status' => [['status' => null], 'status'],
        ];
    }

    public function test_missing_required_fields_return_422_and_store_slug_remains_reserved_after_deletion(): void
    {
        $this->admin();
        $this->postJson('/api/v1/admin/stores')->assertUnprocessable()->assertJsonValidationErrors(['name', 'address_line_1', 'city', 'country_code']);
        $store = Store::factory()->create(['slug' => 'fresh-market']);
        $this->postJson('/api/v1/admin/stores/'.$store->id.'/items')->assertUnprocessable()->assertJsonValidationErrors(['name', 'sku', 'price_amount']);
        $store->delete();
        $this->postJson('/api/v1/admin/stores', $this->storePayload())->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->assertDatabaseCount('store_items', 0);
    }

    #[TestWith(['per_page=101', 'per_page'])]
    #[TestWith(['sort=name;DROP%20TABLE%20stores', 'sort'])]
    #[TestWith(['min_price_amount=200&max_price_amount=100', 'max_price_amount'])]
    #[TestWith(['page=0', 'page'])]
    public function test_invalid_catalog_filters_return_422(string $query, string $field): void
    {
        $this->getJson('/api/v1/stores?'.$query)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public function test_catalog_admin_command_grants_revokes_and_rejects_unknown_accounts(): void
    {
        $user = User::factory()->create(['email' => 'operator@example.com']);
        $this->artisan('catalog:admin', ['email' => ' OPERATOR@EXAMPLE.COM '])->assertSuccessful();
        $this->assertTrue($user->fresh()->is_admin);
        $this->artisan('catalog:admin', ['email' => $user->email, '--revoke' => true])->assertSuccessful();
        $this->assertFalse($user->fresh()->is_admin);
        $this->artisan('catalog:admin', ['email' => 'missing@example.com'])->assertFailed();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_cannot_grant_administrator_access(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Customer', 'email' => 'customer@example.com', 'password' => 'password123',
            'password_confirmation' => 'password123', 'is_admin' => true, 'role' => 'admin',
        ])->assertCreated();
        $user = User::query()->sole();
        $this->assertFalse($user->is_admin);
        $this->assertFalse(Gate::forUser($user)->allows('manage-catalog'));
        $this->assertTrue(Gate::forUser(User::factory()->admin()->create())->allows('manage-catalog'));
    }

    private function admin(): User
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user, 'api');

        return $user;
    }

    /** @return array{Store, StoreCategory, StoreItem} */
    private function catalogRecords(): array
    {
        $store = Store::factory()->active()->create();
        $category = StoreCategory::factory()->for($store)->create();
        $item = StoreItem::factory()->active()->for($store)->for($category, 'category')->create();

        return [$store, $category, $item];
    }

    /** @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function storePayload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Fresh Market', 'address_line_1' => 'Street 1', 'city' => 'Kabul',
            'country_code' => 'af', 'currency' => 'afn', 'timezone' => 'Asia/Kabul',
        ], $overrides);
    }

    /** @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function itemPayload(array $overrides = []): array
    {
        return array_replace(['name' => 'Red Apples', 'sku' => 'APPLE-1', 'price_amount' => 1299], $overrides);
    }
}
