<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UploadCatalogImageRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CatalogImageController extends Controller
{
    public function store(UploadCatalogImageRequest $request): JsonResponse
    {
        $path = $request->file('image')->store('catalog-images', 'local');

        abort_if($path === false, 503, 'The image could not be uploaded. Please try again.');

        return response()->json([
            'data' => ['url' => route('api.v1.images.show', ['image' => basename($path)])],
        ], 201);
    }

    public function show(string $image): StreamedResponse
    {
        $disk = Storage::disk('local');
        $path = 'catalog-images/'.$image;

        abort_unless($disk->exists($path), 404);

        return $disk->response($path, headers: [
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
