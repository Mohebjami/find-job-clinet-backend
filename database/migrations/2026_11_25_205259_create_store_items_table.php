<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('store_categories')->restrictOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->string('sku', 100);
            $table->string('barcode', 100)->nullable();
            $table->string('brand', 120)->nullable();
            $table->text('description')->nullable();
            $table->string('size', 120)->nullable();
            $table->unsignedInteger('price_amount');
            $table->unsignedInteger('sale_price_amount')->nullable();
            $table->dateTime('sale_starts_at')->nullable();
            $table->dateTime('sale_ends_at')->nullable();
            $table->string('sold_by', 20)->default('unit');
            $table->string('unit', 20)->default('each');
            $table->decimal('quantity_increment', 12, 3)->default(1);
            $table->decimal('minimum_quantity', 12, 3)->default(1);
            $table->decimal('maximum_quantity', 12, 3)->nullable();
            $table->boolean('track_inventory')->default(true);
            $table->decimal('stock_quantity', 12, 3)->default(0);
            $table->boolean('is_available')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->string('status', 20)->default('draft');
            $table->unsignedSmallInteger('tax_rate_basis_points')->default(0);
            $table->text('ingredients')->nullable();
            $table->text('storage_instructions')->nullable();
            $table->char('country_of_origin', 2)->nullable();
            $table->json('images')->nullable();
            $table->json('attributes')->nullable();
            $table->json('nutrition')->nullable();
            $table->json('dietary_tags')->nullable();
            $table->json('allergens')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['store_id', 'sku']);
            $table->unique(['store_id', 'slug']);
            $table->index(['store_id', 'status', 'deleted_at', 'id']);
            $table->index(['store_id', 'category_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_items');
    }
};
