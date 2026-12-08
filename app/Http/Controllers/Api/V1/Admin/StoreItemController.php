<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BrowseCatalogRequest;
use App\Http\Requests\Api\V1\SaveStoreItemRequest;
use App\Http\Resources\StoreItemResource;
use App\Models\Store;
use App\Models\StoreItem;
use App\Services\CatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class StoreItemController extends Controller
{
    public function index(BrowseCatalogRequest $request, Store $store, CatalogService $catalog): AnonymousResourceCollection
    {
        return StoreItemResource::collection($catalog->items($store, $request->validated(), admin: true));
    }

    public function store(SaveStoreItemRequest $request, Store $store, CatalogService $catalog): JsonResponse
    {
        return (new StoreItemResource($catalog->saveItem($store, $request->validated())))->response()->setStatusCode(201);
    }

    public function show(Store $store, StoreItem $item): StoreItemResource
    {
        return new StoreItemResource($item->load(['category', 'store']));
    }

    public function update(SaveStoreItemRequest $request, Store $store, StoreItem $item, CatalogService $catalog): StoreItemResource
    {
        return new StoreItemResource($catalog->saveItem($store, $request->validated(), $item));
    }

    public function destroy(Store $store, StoreItem $item, CatalogService $catalog): Response
    {
        $catalog->deleteItem($store, $item);

        return response()->noContent();
    }
}
