<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaveStoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-catalog') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->route('category') ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'required', 'string', 'max:120'],
            'slug' => [$required, 'required', 'string', 'max:160', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('store_categories')->where('store_id', $this->route('store')->id)->ignore($this->route('category'))],
            'description' => ['nullable', 'string', 'max:10000'],
            'image_url' => ['nullable', 'url:http,https', 'max:2048'],
            'sort_order' => ['sometimes', 'required', 'integer', 'between:0,1000000'],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (! $this->route('category') && ! $this->has('slug') && is_string($this->input('name'))) {
            $this->merge(['slug' => Str::slug($this->input('name'))]);
        }
    }
}
