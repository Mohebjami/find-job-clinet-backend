<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BrowseCatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:200'],
            'city' => ['sometimes', 'string', 'max:120'],
            'category_id' => ['sometimes', 'integer', 'min:1'],
            'brand' => ['sometimes', 'string', 'max:120'],
            'featured' => ['sometimes', 'boolean'],
            'in_stock' => ['sometimes', 'boolean'],
            'delivery_enabled' => ['sometimes', 'boolean'],
            'pickup_enabled' => ['sometimes', 'boolean'],
            'min_price_amount' => ['sometimes', 'integer', 'between:0,2000000000'],
            'max_price_amount' => ['sometimes', 'integer', 'between:0,2000000000', Rule::when($this->has('min_price_amount'), 'gte:min_price_amount')],
            'status' => ['sometimes', Rule::in(['draft', 'active', 'inactive', 'archived'])],
            'is_active' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', Rule::in(['name', '-name', 'price', '-price', 'newest', 'featured'])],
            'page' => ['sometimes', 'integer', 'between:1,1000000'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
