<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BrowseCatalogRequest;
use App\Http\Requests\Api\V1\SaveStoreRequest;
use App\Http\Resources\StoreResource;
use App\Models\Store;
use App\Services\CatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class StoreController extends Controller
{
    public function index(BrowseCatalogRequest $request, CatalogService $catalog): AnonymousResourceCollection
    {
        return StoreResource::collection($catalog->stores($request->validated(), admin: true));
    }

    public function store(SaveStoreRequest $request, CatalogService $catalog): JsonResponse
    {
        return (new StoreResource($catalog->saveStore($request->validated())))->response()->setStatusCode(201);
    }

    public function show(Store $store): StoreResource
    {
        return new StoreResource($store);
    }

    public function update(SaveStoreRequest $request, Store $store, CatalogService $catalog): StoreResource
    {
        return new StoreResource($catalog->saveStore($request->validated(), $store));
    }

    public function destroy(Store $store, CatalogService $catalog): Response
    {
        $catalog->deleteStore($store);

        return response()->noContent();
    }
}
