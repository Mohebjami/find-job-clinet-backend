<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BrowseCatalogRequest;
use App\Http\Requests\Api\V1\SaveStoreCategoryRequest;
use App\Http\Resources\StoreCategoryResource;
use App\Models\Store;
use App\Models\StoreCategory;
use App\Services\CatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class StoreCategoryController extends Controller
{
    public function index(BrowseCatalogRequest $request, Store $store, CatalogService $catalog): AnonymousResourceCollection
    {
        return StoreCategoryResource::collection($catalog->categories($store, $request->validated(), admin: true));
    }

    public function store(SaveStoreCategoryRequest $request, Store $store, CatalogService $catalog): JsonResponse
    {
        return (new StoreCategoryResource($catalog->saveCategory($store, $request->validated())))->response()->setStatusCode(201);
    }

    public function show(Store $store, StoreCategory $category): StoreCategoryResource
    {
        return new StoreCategoryResource($category);
    }

    public function update(SaveStoreCategoryRequest $request, Store $store, StoreCategory $category, CatalogService $catalog): StoreCategoryResource
    {
        return new StoreCategoryResource($catalog->saveCategory($store, $request->validated(), $category));
    }

    public function destroy(Store $store, StoreCategory $category, CatalogService $catalog): Response
    {
        $catalog->deleteCategory($store, $category);

        return response()->noContent();
    }
}
