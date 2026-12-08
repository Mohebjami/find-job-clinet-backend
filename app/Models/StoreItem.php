<?php

namespace App\Models;

use Database\Factories\StoreItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['category_id', 'name', 'slug', 'sku', 'barcode', 'brand', 'description', 'size', 'price_amount', 'sale_price_amount', 'sale_starts_at', 'sale_ends_at', 'sold_by', 'unit', 'quantity_increment', 'minimum_quantity', 'maximum_quantity', 'track_inventory', 'stock_quantity', 'is_available', 'is_featured', 'status', 'tax_rate_basis_points', 'ingredients', 'storage_instructions', 'country_of_origin', 'images', 'attributes', 'nutrition', 'dietary_tags', 'allergens'])]
class StoreItem extends Model
{
    /** @use HasFactory<StoreItemFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'price_amount' => 'integer',
            'sale_price_amount' => 'integer',
            'sale_starts_at' => 'immutable_datetime',
            'sale_ends_at' => 'immutable_datetime',
            'quantity_increment' => 'decimal:3',
            'minimum_quantity' => 'decimal:3',
            'maximum_quantity' => 'decimal:3',
            'stock_quantity' => 'decimal:3',
            'track_inventory' => 'boolean',
            'is_available' => 'boolean',
            'is_featured' => 'boolean',
            'tax_rate_basis_points' => 'integer',
            'images' => 'array',
            'attributes' => 'array',
            'nutrition' => 'array',
            'dietary_tags' => 'array',
            'allergens' => 'array',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(StoreCategory::class);
    }

    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', 'active')->where(function (Builder $query): void {
            $query->whereNull('category_id')->orWhereHas('category', fn (Builder $category) => $category->where('is_active', true));
        });
    }

    #[Scope]
    protected function inStock(Builder $query): void
    {
        $query->where('is_available', true)->where(function (Builder $query): void {
            $query->where('track_inventory', false)->orWhereColumn('stock_quantity', '>=', 'minimum_quantity');
        });
    }

    public function isOnSale(): bool
    {
        return $this->sale_price_amount !== null
            && ($this->sale_starts_at === null || $this->sale_starts_at->lte(now()))
            && ($this->sale_ends_at === null || $this->sale_ends_at->gt(now()));
    }

    public function isInStock(): bool
    {
        return $this->is_available && (! $this->track_inventory || $this->stock_quantity >= $this->minimum_quantity);
    }

    public function effectivePriceAmount(): int
    {
        return $this->isOnSale() ? $this->sale_price_amount : $this->price_amount;
    }
}
