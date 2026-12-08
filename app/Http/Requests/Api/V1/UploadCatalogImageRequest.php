<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UploadCatalogImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-catalog') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'image.required' => 'Choose an image to upload.',
            'image.image' => 'Choose a valid JPG, PNG, or WebP image.',
            'image.mimes' => 'Choose a JPG, PNG, or WebP image.',
            'image.max' => 'The image must be 2 MB or smaller.',
        ];
    }
}
