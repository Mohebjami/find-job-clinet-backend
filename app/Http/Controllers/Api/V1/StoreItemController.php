<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BrowseCatalogRequest;
use App\Http\Resources\StoreItemResource;
use App\Models\Store;
use App\Models\StoreItem;
use App\Services\CatalogService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StoreItemController extends Controller
{
    public function index(BrowseCatalogRequest $request, Store $store, CatalogService $catalog): AnonymousResourceCollection
    {
        abort_unless($store->status === 'active', 404);

        return StoreItemResource::collection($catalog->items($store, $request->validated()));
    }

    public function show(Store $store, StoreItem $item): StoreItemResource
    {
        abort_unless($store->status === 'active' && $store->items()->published()->whereKey($item->id)->exists(), 404);

        return new StoreItemResource($item->load(['category', 'store']));
    }
}
