<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaveStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-catalog') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->route('store') ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'required', 'string', 'max:255'],
            'slug' => [$required, 'required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('stores')->ignore($this->route('store'))],
            'description' => ['nullable', 'string', 'max:10000'],
            'logo_url' => ['nullable', 'url:http,https', 'max:2048'],
            'cover_url' => ['nullable', 'url:http,https', 'max:2048'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'address_line_1' => [$required, 'required', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'city' => [$required, 'required', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:30'],
            'country_code' => [$required, 'required', 'string', 'regex:/^[A-Z]{2}$/'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'timezone' => ['sometimes', 'required', 'timezone:all', 'max:100'],
            'currency' => ['sometimes', 'required', 'string', 'regex:/^[A-Z]{3}$/'],
            'status' => ['sometimes', 'required', Rule::in(['draft', 'active', 'inactive'])],
            'is_featured' => ['sometimes', 'required', 'boolean'],
            'delivery_enabled' => ['sometimes', 'required', 'boolean'],
            'pickup_enabled' => ['sometimes', 'required', 'boolean'],
            'minimum_order_amount' => ['sometimes', 'required', 'integer', 'between:0,2000000000'],
            'delivery_fee_amount' => ['sometimes', 'required', 'integer', 'between:0,2000000000'],
            'delivery_min_minutes' => ['sometimes', 'required', 'integer', 'between:1,10080'],
            'delivery_max_minutes' => ['sometimes', 'required', 'integer', 'between:1,10080'],
            'delivery_radius_km' => ['nullable', 'numeric', 'decimal:0,2', 'between:0.01,99999.99'],
            'opening_hours' => ['nullable', 'array', 'list', 'max:7'],
            'opening_hours.*' => ['required', 'array:day,opens_at,closes_at'],
            'opening_hours.*.day' => ['required', 'integer', 'between:0,6', 'distinct'],
            'opening_hours.*.opens_at' => ['required', 'date_format:H:i'],
            'opening_hours.*.closes_at' => ['required', 'date_format:H:i', 'different:opening_hours.*.opens_at'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (! $this->route('store') && ! $this->has('slug') && is_string($this->input('name'))) {
            $this->merge(['slug' => Str::slug($this->input('name'))]);
        }

        foreach (['country_code', 'currency'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => Str::upper($this->input($field))]);
            }
        }
    }
}
