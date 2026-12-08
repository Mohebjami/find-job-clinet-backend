<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('logo_url', 2048)->nullable();
            $table->string('cover_url', 2048)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('address_line_1');
            $table->string('address_line_2')->nullable();
            $table->string('city', 120);
            $table->string('state', 120)->nullable();
            $table->string('postal_code', 30)->nullable();
            $table->char('country_code', 2);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('timezone', 100)->default('UTC');
            $table->char('currency', 3)->default('USD');
            $table->string('status', 20)->default('draft');
            $table->boolean('is_featured')->default(false);
            $table->boolean('delivery_enabled')->default(true);
            $table->boolean('pickup_enabled')->default(false);
            $table->unsignedInteger('minimum_order_amount')->default(0);
            $table->unsignedInteger('delivery_fee_amount')->default(0);
            $table->unsignedSmallInteger('delivery_min_minutes')->default(30);
            $table->unsignedSmallInteger('delivery_max_minutes')->default(60);
            $table->decimal('delivery_radius_km', 7, 2)->nullable();
            $table->json('opening_hours')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'deleted_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stores');
    }
};
