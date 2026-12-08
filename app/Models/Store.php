<?php

namespace App\Models;

use Database\Factories\StoreFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'slug', 'description', 'logo_url', 'cover_url', 'phone', 'email', 'address_line_1', 'address_line_2', 'city', 'state', 'postal_code', 'country_code', 'latitude', 'longitude', 'timezone', 'currency', 'status', 'is_featured', 'delivery_enabled', 'pickup_enabled', 'minimum_order_amount', 'delivery_fee_amount', 'delivery_min_minutes', 'delivery_max_minutes', 'delivery_radius_km', 'opening_hours'])]
class Store extends Model
{
    /** @use HasFactory<StoreFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'delivery_radius_km' => 'decimal:2',
            'is_featured' => 'boolean',
            'delivery_enabled' => 'boolean',
            'pickup_enabled' => 'boolean',
            'opening_hours' => 'array',
        ];
    }

    public function categories(): HasMany
    {
        return $this->hasMany(StoreCategory::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(StoreItem::class);
    }

    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', 'active');
    }
}
