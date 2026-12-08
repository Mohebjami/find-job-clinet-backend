<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BrowseCatalogRequest;
use App\Http\Resources\StoreResource;
use App\Models\Store;
use App\Services\CatalogService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StoreController extends Controller
{
    public function index(BrowseCatalogRequest $request, CatalogService $catalog): AnonymousResourceCollection
    {
        return StoreResource::collection($catalog->stores($request->validated()));
    }

    public function show(Store $store): StoreResource
    {
        abort_unless($store->status === 'active', 404);

        return new StoreResource($store->load(['categories' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('id')]));
    }
}
