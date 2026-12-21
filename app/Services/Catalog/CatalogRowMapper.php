<?php

namespace App\Services\Catalog;

use Illuminate\Support\Carbon;

/**
 * Turns raw Neotech feed items into rows for the categories and products
 * tables, applying the category fixes from config/catalog.php.
 */
class CatalogRowMapper
{
    /**
     * Product columns owned by the feed; compared for change logging.
     */
    public const TRACKED_PRODUCT_FIELDS = [
        'product_code',
        'category_id',
        'name_ka',
        'short_description_ka',
        'description_ka',
        'price',
        'in_stock',
        'stock_level',
        'brand',
        'features',
        'images',
        'in_feed',
    ];

    /**
     * @param  list<mixed>  $items
     * @return array{rows: list<array<string, mixed>>, skipped: int}
     */
    public function categories(array $items, Carbon $syncedAt): array
    {
        $overrides = config('catalog.category_parent_overrides', []);
        $rows = [];
        $skipped = 0;

        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['category_id'])) {
                $skipped++;

                continue;
            }

            $id = (int) $item['category_id'];
            $parentId = (string) ($item['parent_id'] ?? '0');
            $parent = $parentId === '0' || $parentId === '' ? null : (int) $parentId;
            if (array_key_exists($id, $overrides)) {
                $mapped = $overrides[$id];
                $parent = $mapped === null || $mapped === 0 || $mapped === '0' ? null : (int) $mapped;
            }

            $rows[] = [
                'id' => $id,
                'parent_id' => $parent,
                'name_ka' => (string) ($item['category'] ?? ''),
                'synced_at' => $syncedAt,
                'updated_at' => $syncedAt,
                'created_at' => $syncedAt,
            ];
        }

        return ['rows' => $rows, 'skipped' => $skipped];
    }

    /**
     * @param  list<mixed>  $items
     * @param  array<int, mixed>  $knownCategoryIds  category id => anything
     * @return array{rows: list<array<string, mixed>>, skipped: int, brands: int, without_category: int, category_fallbacks: array<int, int>, unmapped_category_ids: array<int, int>}
     */
    public function products(array $items, array $knownCategoryIds, Carbon $syncedAt): array
    {
        $brandKey = (string) config('catalog.brand_feature_key');
        $fallbacks = config('catalog.category_fallbacks', []);
        $rows = [];
        $brands = [];
        $skipped = 0;
        $withoutCategory = 0;
        $fallbackCounts = [];
        $unmappedCounts = [];

        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['product_id'])) {
                $skipped++;

                continue;
            }

            $features = is_array($item['features'] ?? null) ? $item['features'] : [];
            $brand = $features[$brandKey] ?? null;
            $brand = is_string($brand) && $brand !== '' ? $brand : null;
            if ($brand) {
                $brands[$brand] = true;
            }

            $categoryId = isset($item['category_id']) && $item['category_id'] !== '' ? (int) $item['category_id'] : null;
            if ($categoryId === null) {
                $withoutCategory++;
            } elseif (! isset($knownCategoryIds[$categoryId])) {
                $source = $categoryId;
                if (isset($fallbacks[$source])) {
                    $categoryId = (int) $fallbacks[$source];
                    $fallbackCounts[$source] = ($fallbackCounts[$source] ?? 0) + 1;
                } else {
                    $unmappedCounts[$source] = ($unmappedCounts[$source] ?? 0) + 1;
                }
            }

            $short = isset($item['short_description']) ? (string) $item['short_description'] : '';
            $full = isset($item['full_description']) ? (string) $item['full_description'] : '';
            $images = $item['images'] ?? [];
            $inStock = $item['in_stock'] ?? null;

            $rows[] = [
                'id' => (int) $item['product_id'],
                'product_code' => (string) ($item['product_code'] ?? ''),
                'category_id' => $categoryId,
                'name_ka' => (string) ($item['product'] ?? ''),
                'short_description_ka' => $short === '' ? null : $short,
                'description_ka' => $full === '' ? null : $full,
                'price' => (float) ($item['price'] ?? 0),
                'in_stock' => $inStock === '1' || $inStock === 1 || $inStock === true,
                'stock_level' => isset($item['amount']) ? (string) $item['amount'] : null,
                'brand' => $brand,
                'features' => json_encode($features, JSON_UNESCAPED_UNICODE),
                'images' => json_encode(is_array($images) ? array_values($images) : [], JSON_UNESCAPED_UNICODE),
                'in_feed' => true,
                'first_seen_at' => $syncedAt,
                'synced_at' => $syncedAt,
                'updated_at' => $syncedAt,
                'created_at' => $syncedAt,
            ];
        }

        return [
            'rows' => $rows,
            'skipped' => $skipped,
            'brands' => count($brands),
            'without_category' => $withoutCategory,
            'category_fallbacks' => $fallbackCounts,
            'unmapped_category_ids' => $unmappedCounts,
        ];
    }

    /**
     * Comparable snapshot of the tracked fields of a row or model attributes.
     *
     * @param  array<string, mixed>|\ArrayAccess<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function snapshot(array|\ArrayAccess $values): array
    {
        $snapshot = [];
        foreach (self::TRACKED_PRODUCT_FIELDS as $field) {
            $snapshot[$field] = $this->normalize($field, $values[$field] ?? null);
        }

        return $snapshot;
    }

    private function normalize(string $field, mixed $value): mixed
    {
        if ($field === 'features' || $field === 'images') {
            if (is_string($value)) {
                $value = json_decode($value, true);
            }

            return is_array($value) ? $this->sortKeys($value) : null;
        }

        return match ($field) {
            'category_id' => $value === null ? null : (int) $value,
            'price' => number_format((float) $value, 2, '.', ''),
            'in_stock', 'in_feed' => (bool) $value,
            'product_code', 'name_ka', 'short_description_ka', 'description_ka', 'stock_level', 'brand' => $value === null ? null : (string) $value,
            default => $value,
        };
    }

    private function sortKeys(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->sortKeys($item);
            }
        }

        return $value;
    }
}
