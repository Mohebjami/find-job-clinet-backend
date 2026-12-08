<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StoreItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'store_id' => $this->store_id,
            'category_id' => $this->category_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'brand' => $this->brand,
            'description' => $this->description,
            'size' => $this->size,
            'price_amount' => $this->price_amount,
            'sale_price_amount' => $this->sale_price_amount,
            'sold_by' => $this->sold_by,
            'unit' => $this->unit,
            'quantity_increment' => $this->quantity_increment,
            'minimum_quantity' => $this->minimum_quantity,
            'maximum_quantity' => $this->maximum_quantity,
            'track_inventory' => $this->track_inventory,
            'stock_quantity' => $this->stock_quantity,
            'is_available' => $this->is_available,
            'is_featured' => $this->is_featured,
            'status' => $this->status,
            'tax_rate_basis_points' => $this->tax_rate_basis_points,
            'ingredients' => $this->ingredients,
            'storage_instructions' => $this->storage_instructions,
            'country_of_origin' => $this->country_of_origin,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'currency' => $this->store->currency,
            'category' => new StoreCategoryResource($this->whenLoaded('category')),
            'effective_price_amount' => $this->effectivePriceAmount(),
            'is_on_sale' => $this->isOnSale(),
            'is_in_stock' => $this->isInStock(),
            'sale_starts_at' => $this->sale_starts_at?->toISOString(),
            'sale_ends_at' => $this->sale_ends_at?->toISOString(),
            'images' => $this->images ?? [],
            'attributes' => $this->attributes ?? [],
            'nutrition' => $this->nutrition ?? [],
            'dietary_tags' => $this->dietary_tags ?? [],
            'allergens' => $this->allergens ?? [],
        ];
    }
}
