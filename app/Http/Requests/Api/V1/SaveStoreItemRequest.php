<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaveStoreItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-catalog') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->route('item') ? 'sometimes' : 'required';
        $storeId = $this->route('store')->id;

        return [
            'category_id' => ['nullable', 'integer', Rule::exists('store_categories', 'id')->where('store_id', $storeId)->whereNull('deleted_at')],
            'name' => [$required, 'required', 'string', 'max:255'],
            'slug' => [$required, 'required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('store_items')->where('store_id', $storeId)->ignore($this->route('item'))],
            'sku' => [$required, 'required', 'string', 'max:100', Rule::unique('store_items')->where('store_id', $storeId)->ignore($this->route('item'))],
            'barcode' => ['nullable', 'string', 'max:100'],
            'brand' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:10000'],
            'size' => ['nullable', 'string', 'max:120'],
            'price_amount' => [$required, 'required', 'integer', 'between:0,2000000000'],
            'sale_price_amount' => ['nullable', 'integer', 'between:0,2000000000'],
            'sale_starts_at' => ['nullable', 'date', 'after_or_equal:1000-01-01T00:00:00Z', 'before_or_equal:9999-12-31T23:59:59Z'],
            'sale_ends_at' => ['nullable', 'date', 'after_or_equal:1000-01-01T00:00:00Z', 'before_or_equal:9999-12-31T23:59:59Z'],
            'sold_by' => ['sometimes', 'required', Rule::in(['unit', 'weight', 'volume'])],
            'unit' => ['sometimes', 'required', Rule::in(['each', 'pack', 'kg', 'g', 'lb', 'oz', 'l', 'ml'])],
            'quantity_increment' => ['sometimes', 'required', 'numeric', 'decimal:0,3', 'between:0.001,999999999.999'],
            'minimum_quantity' => ['sometimes', 'required', 'numeric', 'decimal:0,3', 'between:0.001,999999999.999'],
            'maximum_quantity' => ['nullable', 'numeric', 'decimal:0,3', 'between:0.001,999999999.999'],
            'track_inventory' => ['sometimes', 'required', 'boolean'],
            'stock_quantity' => ['sometimes', 'required', 'numeric', 'decimal:0,3', 'between:0,999999999.999'],
            'is_available' => ['sometimes', 'required', 'boolean'],
            'is_featured' => ['sometimes', 'required', 'boolean'],
            'status' => ['sometimes', 'required', Rule::in(['draft', 'active', 'archived'])],
            'tax_rate_basis_points' => ['sometimes', 'required', 'integer', 'between:0,10000'],
            'ingredients' => ['nullable', 'string', 'max:10000'],
            'storage_instructions' => ['nullable', 'string', 'max:10000'],
            'country_of_origin' => ['nullable', 'string', 'regex:/^[A-Z]{2}$/'],
            'images' => ['nullable', 'array', 'list', 'max:10'],
            'images.*' => ['required', 'array:url,alt'],
            'images.*.url' => ['required', 'url:http,https', 'max:2048', 'distinct'],
            'images.*.alt' => ['nullable', 'string', 'max:255'],
            'attributes' => ['nullable', 'array', 'list', 'max:50'],
            'attributes.*' => ['required', 'array:name,value'],
            'attributes.*.name' => ['required', 'string', 'max:100', 'distinct'],
            'attributes.*.value' => ['required', 'string', 'max:500'],
            'nutrition' => ['nullable', 'array', 'list', 'max:50'],
            'nutrition.*' => ['required', 'array:name,amount,unit'],
            'nutrition.*.name' => ['required', 'string', 'max:100', 'distinct'],
            'nutrition.*.amount' => ['required', 'numeric', 'decimal:0,3', 'between:0,1000000'],
            'nutrition.*.unit' => ['required', 'string', 'max:30'],
            'dietary_tags' => ['nullable', 'array', 'list', 'max:30'],
            'dietary_tags.*' => ['required', 'string', 'max:60', 'distinct'],
            'allergens' => ['nullable', 'array', 'list', 'max:30'],
            'allergens.*' => ['required', 'string', 'max:60', 'distinct'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (! $this->route('item') && ! $this->has('slug') && is_string($this->input('name'))) {
            $this->merge(['slug' => Str::slug($this->input('name'))]);
        }

        if (is_string($this->input('country_of_origin'))) {
            $this->merge(['country_of_origin' => Str::upper($this->input('country_of_origin'))]);
        }
    }
}
