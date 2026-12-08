<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreCategory;
use App\Models\StoreItem;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CatalogService
{
    /** @param array<string, mixed> $filters */
    public function stores(array $filters, bool $admin = false): LengthAwarePaginator
    {
        $query = Store::query();

        if (! $admin) {
            $query->published();
        } elseif (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['q'])) {
            $query->where(function (Builder $query) use ($filters): void {
                $query->whereLike('name', '%'.$filters['q'].'%')->orWhereLike('description', '%'.$filters['q'].'%');
            });
        }

        foreach (['city', 'delivery_enabled', 'pickup_enabled'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['featured'])) {
            $query->where('is_featured', $filters['featured']);
        }

        $this->sort($query, $filters['sort'] ?? 'featured');

        return $query->paginate($filters['per_page'] ?? 20)->withQueryString();
    }

    /** @param array<string, mixed> $filters */
    public function categories(Store $store, array $filters, bool $admin = false): LengthAwarePaginator
    {
        $query = $store->categories()->getQuery();

        if (! $admin) {
            $query->where('is_active', true);
        } elseif (isset($filters['is_active'])) {
            $query->where('is_active', $filters['is_active']);
        }

        if (! empty($filters['q'])) {
            $query->whereLike('name', '%'.$filters['q'].'%');
        }

        return $query->orderBy('sort_order')->orderBy('name')->orderBy('id')
            ->paginate($filters['per_page'] ?? 20)->withQueryString();
    }

    /** @param array<string, mixed> $filters */
    public function items(Store $store, array $filters, bool $admin = false): LengthAwarePaginator
    {
        $query = $store->items()->with(['category', 'store'])->getQuery();

        if (! $admin) {
            $query->published();
        } elseif (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['q'])) {
            $query->where(function (Builder $query) use ($filters): void {
                $query->whereLike('name', '%'.$filters['q'].'%')
                    ->orWhereLike('description', '%'.$filters['q'].'%')
                    ->orWhereLike('brand', '%'.$filters['q'].'%')
                    ->orWhere('barcode', $filters['q'])->orWhere('sku', $filters['q']);
            });
        }

        foreach (['category_id', 'brand'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['featured'])) {
            $query->where('is_featured', $filters['featured']);
        }

        if (isset($filters['in_stock'])) {
            if ((bool) $filters['in_stock']) {
                $query->inStock();
            } else {
                $query->where(function (Builder $query): void {
                    $query->where('is_available', false)->orWhere(function (Builder $query): void {
                        $query->where('track_inventory', true)->whereColumn('stock_quantity', '<', 'minimum_quantity');
                    });
                });
            }
        }

        $priceExpression = 'CASE WHEN sale_price_amount IS NOT NULL AND (sale_starts_at IS NULL OR sale_starts_at <= ?) AND (sale_ends_at IS NULL OR sale_ends_at > ?) THEN sale_price_amount ELSE price_amount END';
        $now = now()->toDateTimeString();

        foreach (['min_price_amount' => '>=', 'max_price_amount' => '<='] as $field => $operator) {
            if (isset($filters[$field])) {
                $query->whereRaw("($priceExpression) $operator ?", [$now, $now, (int) $filters[$field]]);
            }
        }

        $sort = $filters['sort'] ?? 'name';

        if (in_array($sort, ['price', '-price'], true)) {
            $query->orderByRaw($priceExpression.($sort === 'price' ? ' ASC' : ' DESC'), [$now, $now]);
            $query->orderBy('id');
        } else {
            $this->sort($query, $sort);
        }

        return $query->paginate($filters['per_page'] ?? 20)->withQueryString();
    }

    /** @param array<string, mixed> $data */
    public function saveStore(array $data, ?Store $store = null): Store
    {
        return $this->write(function () use ($data, $store): Store {
            $existingStore = $store ? Store::query()->lockForUpdate()->findOrFail($store->id) : null;

            if ($existingStore && isset($data['currency']) && $data['currency'] !== $existingStore->currency
                && $existingStore->items()->withTrashed()->exists()) {
                throw ValidationException::withMessages(['currency' => 'Currency cannot change after items have been added.']);
            }

            $store = $existingStore ?? new Store([
                'delivery_min_minutes' => 30, 'delivery_max_minutes' => 60,
            ]);
            $store->fill($data);

            if ($store->delivery_min_minutes > $store->delivery_max_minutes) {
                throw ValidationException::withMessages(['delivery_max_minutes' => 'Maximum delivery time must be at least the minimum delivery time.']);
            }

            if (($store->latitude === null) !== ($store->longitude === null)) {
                throw ValidationException::withMessages(['latitude' => 'Latitude and longitude must be supplied or cleared together.']);
            }

            $store->save();

            return $store->refresh();
        }, ['slug']);
    }

    /** @param array<string, mixed> $data */
    public function saveCategory(Store $store, array $data, ?StoreCategory $category = null): StoreCategory
    {
        return $this->write(function () use ($store, $data, $category): StoreCategory {
            $store = Store::query()->lockForUpdate()->findOrFail($store->id);
            $category = $category ? $store->categories()->lockForUpdate()->findOrFail($category->id) : new StoreCategory;
            $category->fill($data);
            $store->categories()->save($category);

            return $category->refresh();
        }, ['slug']);
    }

    /** @param array<string, mixed> $data */
    public function saveItem(Store $store, array $data, ?StoreItem $item = null): StoreItem
    {
        return $this->write(function () use ($store, $data, $item): StoreItem {
            $store = Store::query()->lockForUpdate()->findOrFail($store->id);
            $item = $item ? $store->items()->lockForUpdate()->findOrFail($item->id) : new StoreItem([
                'sold_by' => 'unit', 'unit' => 'each', 'quantity_increment' => '1', 'minimum_quantity' => '1', 'stock_quantity' => '0',
            ]);

            foreach (['sale_starts_at', 'sale_ends_at'] as $field) {
                if (isset($data[$field])) {
                    $data[$field] = CarbonImmutable::parse($data[$field])->utc()->startOfSecond();
                }
            }

            $item->fill($data);
            $this->validateItem($store, $item);
            $store->items()->save($item);

            return $item->refresh()->load(['category', 'store']);
        }, ['sku', 'slug']);
    }

    public function deleteStore(Store $store): void
    {
        DB::transaction(function () use ($store): void {
            Store::query()->lockForUpdate()->findOrFail($store->id)->delete();
        });
    }

    public function deleteCategory(Store $store, StoreCategory $category): void
    {
        DB::transaction(function () use ($store, $category): void {
            $store = Store::query()->lockForUpdate()->findOrFail($store->id);
            $category = $store->categories()->findOrFail($category->id);

            if ($category->items()->exists()) {
                throw ValidationException::withMessages(['category' => 'Move or delete this category’s items before deleting the category.']);
            }

            $category->delete();
        });
    }

    public function deleteItem(Store $store, StoreItem $item): void
    {
        DB::transaction(function () use ($store, $item): void {
            $store = Store::query()->lockForUpdate()->findOrFail($store->id);
            $store->items()->findOrFail($item->id)->delete();
        });
    }

    private function validateItem(Store $store, StoreItem $item): void
    {
        $errors = [];

        if ($item->category_id !== null && ! $store->categories()->whereKey($item->category_id)->exists()) {
            $errors['category_id'] = 'The selected category must belong to this store and must not be deleted.';
        }

        if ($item->sale_price_amount !== null && $item->sale_price_amount >= $item->price_amount) {
            $errors['sale_price_amount'] = 'Sale price must be less than the regular price.';
        }

        if ($item->sale_price_amount === null && ($item->sale_starts_at !== null || $item->sale_ends_at !== null)) {
            $errors['sale_price_amount'] = 'A sale price is required when scheduling a sale.';
        }

        if ($item->sale_starts_at !== null && $item->sale_ends_at !== null && $item->sale_ends_at->lte($item->sale_starts_at)) {
            $errors['sale_ends_at'] = 'Sale end time must be after its start time.';
        }

        $validUnits = ['unit' => ['each', 'pack'], 'weight' => ['kg', 'g', 'lb', 'oz'], 'volume' => ['l', 'ml']];

        if (! in_array($item->unit, $validUnits[$item->sold_by], true)) {
            $errors['unit'] = 'The measurement unit must match sold_by.';
        }

        if ($item->maximum_quantity !== null && $item->maximum_quantity < $item->minimum_quantity) {
            $errors['maximum_quantity'] = 'Maximum quantity must be at least the minimum quantity.';
        }

        $increment = $this->scaledQuantity($item->quantity_increment);

        foreach (['minimum_quantity', 'maximum_quantity'] as $field) {
            if ($item->$field !== null && $this->scaledQuantity($item->$field) % $increment !== 0) {
                $errors[$field] = 'Quantity limits must be multiples of quantity_increment.';
            }
        }

        if ($item->sold_by === 'unit') {
            foreach (['quantity_increment', 'minimum_quantity', 'maximum_quantity', 'stock_quantity'] as $field) {
                if ($item->$field !== null && $this->scaledQuantity($item->$field) % 1000 !== 0) {
                    $errors[$field] = 'Items sold by unit must use whole quantities.';
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function scaledQuantity(string $quantity): int
    {
        [$whole, $fraction] = array_pad(explode('.', $quantity, 2), 2, '');

        return ((int) $whole * 1000) + (int) str_pad($fraction, 3, '0');
    }

    private function sort(Builder $query, string $sort): void
    {
        match ($sort) {
            '-name' => $query->orderByDesc('name'),
            'newest' => $query->orderByDesc('created_at'),
            'featured' => $query->orderByDesc('is_featured')->orderBy('name'),
            default => $query->orderBy('name'),
        };
        $query->orderBy('id');
    }

    /**
     * @template T of Model
     *
     * @param  Closure(): T  $operation
     * @param  list<string>  $uniqueFields
     * @return T
     */
    private function write(Closure $operation, array $uniqueFields): Model
    {
        try {
            return DB::transaction($operation, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $errors = [];

            foreach ($uniqueFields as $field) {
                if (str_contains(strtolower($exception->getMessage()), $field)) {
                    $errors[$field] = 'This '.$field.' is already in use.';
                }
            }

            if ($errors === []) {
                throw $exception;
            }

            throw ValidationException::withMessages($errors);
        }
    }
}
