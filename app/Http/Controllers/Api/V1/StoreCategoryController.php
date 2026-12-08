<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BrowseCatalogRequest;
use App\Http\Resources\StoreCategoryResource;
use App\Models\Store;
use App\Models\StoreCategory;
use App\Services\CatalogService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StoreCategoryController extends Controller
{
    public function index(BrowseCatalogRequest $request, Store $store, CatalogService $catalog): AnonymousResourceCollection
    {
        abort_unless($store->status === 'active', 404);

        return StoreCategoryResource::collection($catalog->categories($store, $request->validated()));
    }

    public function show(Store $store, StoreCategory $category): StoreCategoryResource
    {
        abort_unless($store->status === 'active' && $category->is_active, 404);

        return new StoreCategoryResource($category);
    }
}
