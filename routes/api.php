<?php

use App\Http\Controllers\Api\V1\Admin\StoreCategoryController as AdminStoreCategoryController;
use App\Http\Controllers\Api\V1\Admin\StoreController as AdminStoreController;
use App\Http\Controllers\Api\V1\Admin\StoreItemController as AdminStoreItemController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogImageController;
use App\Http\Controllers\Api\V1\StoreCategoryController;
use App\Http\Controllers\Api\V1\StoreController;
use App\Http\Controllers\Api\V1\StoreItemController;
use App\Http\Middleware\PreventCatalogCaching;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/auth')->name('api.v1.auth.')->group(function (): void {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:auth-register')->name('register');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:auth-login')->name('login');
    Route::post('refresh', [AuthController::class, 'refresh'])->middleware('throttle:auth-refresh')->name('refresh');

    Route::middleware(['auth:api', 'cache.headers:no_store;private'])->group(function (): void {
        Route::get('me', [AuthController::class, 'me'])->name('me');
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    });
});

Route::prefix('v1')->name('api.v1.')->scopeBindings()->group(function (): void {
    Route::get('images/{image}', [CatalogImageController::class, 'show'])
        ->where('image', '[A-Za-z0-9]{40}\.(?:jpg|jpeg|png|webp)')
        ->name('images.show');

    Route::middleware('throttle:catalog-read')->group(function (): void {
        Route::apiResource('stores', StoreController::class)->only(['index', 'show']);
        Route::apiResource('stores.categories', StoreCategoryController::class)->only(['index', 'show']);
        Route::apiResource('stores.items', StoreItemController::class)->only(['index', 'show']);
        Route::apiResource('stores.products', StoreItemController::class)
            ->parameters(['products' => 'item'])->only(['index', 'show']);
    });

    Route::prefix('admin')->name('admin.')->middleware(['auth:api', 'can:manage-catalog', 'throttle:catalog-admin', PreventCatalogCaching::class])->group(function (): void {
        Route::post('images', [CatalogImageController::class, 'store'])->name('images.store');
        Route::apiResource('stores', AdminStoreController::class);
        Route::apiResource('stores.categories', AdminStoreCategoryController::class);
        Route::apiResource('stores.items', AdminStoreItemController::class);
        Route::apiResource('stores.products', AdminStoreItemController::class)
            ->parameters(['products' => 'item']);
    });
});
