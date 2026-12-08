<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StoreResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'logo_url' => $this->logo_url,
            'cover_url' => $this->cover_url,
            'phone' => $this->phone,
            'email' => $this->email,
            'address_line_1' => $this->address_line_1,
            'address_line_2' => $this->address_line_2,
            'city' => $this->city,
            'state' => $this->state,
            'postal_code' => $this->postal_code,
            'country_code' => $this->country_code,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'timezone' => $this->timezone,
            'currency' => $this->currency,
            'status' => $this->status,
            'is_featured' => $this->is_featured,
            'delivery_enabled' => $this->delivery_enabled,
            'pickup_enabled' => $this->pickup_enabled,
            'minimum_order_amount' => $this->minimum_order_amount,
            'delivery_fee_amount' => $this->delivery_fee_amount,
            'delivery_min_minutes' => $this->delivery_min_minutes,
            'delivery_max_minutes' => $this->delivery_max_minutes,
            'delivery_radius_km' => $this->delivery_radius_km,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'opening_hours' => $this->opening_hours ?? [],
            'categories' => StoreCategoryResource::collection($this->whenLoaded('categories')),
        ];
    }
}
