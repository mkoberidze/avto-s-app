<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SyncCatalog extends Command
{
    protected $signature = 'catalog:sync';

    protected $description = 'Upsert the Neotech category and product feeds into local tables';

    public function handle(): int
    {
        ini_set('memory_limit', '512M');

        $wallStart = microtime(true);
        $startedAt = Carbon::now();
        $runId = (string) Str::uuid();
        $timeout = (int) config('catalog.timeout', 60);
        $brandKey = (string) config('catalog.brand_feature_key');

        Log::channel('catalog_sync')->info('Catalog sync started.', [
            'run_id' => $runId,
            'started_at' => $startedAt->toIso8601String(),
            'timeout_seconds' => $timeout,
            'categories_source' => $this->sourceName((string) config('catalog.categories_url')),
            'products_source' => $this->sourceName((string) config('catalog.products_url')),
        ]);

        $categoriesStarted = microtime(true);
        $categoriesPayload = $this->fetchList((string) config('catalog.categories_url'), $timeout, 'categories', $runId);
        if ($categoriesPayload === null) {
            Log::channel('catalog_sync')->error('Catalog sync stopped: category feed unavailable or invalid.', [
                'run_id' => $runId,
                'duration_seconds' => round(microtime(true) - $wallStart, 3),
            ]);

            return self::FAILURE;
        }
        Log::channel('catalog_sync')->info('Category feed loaded.', [
            'run_id' => $runId,
            'records' => count($categoriesPayload),
            'duration_seconds' => round(microtime(true) - $categoriesStarted, 3),
        ]);

        $productsStarted = microtime(true);
        $productsPayload = $this->fetchList((string) config('catalog.products_url'), $timeout, 'products', $runId);
        if ($productsPayload === null) {
            Log::channel('catalog_sync')->error('Catalog sync stopped: product feed unavailable or invalid.', [
                'run_id' => $runId,
                'categories_received' => count($categoriesPayload),
                'duration_seconds' => round(microtime(true) - $wallStart, 3),
            ]);

            return self::FAILURE;
        }
        Log::channel('catalog_sync')->info('Product feed loaded.', [
            'run_id' => $runId,
            'records' => count($productsPayload),
            'duration_seconds' => round(microtime(true) - $productsStarted, 3),
        ]);

        $categoryRows = [];
        $skippedCategoryRows = 0;
        $overrides = config('catalog.category_parent_overrides', []);
        foreach ($categoriesPayload as $item) {
            if (! is_array($item) || ! isset($item['category_id'])) {
                $skippedCategoryRows++;
                continue;
            }
            $id = (int) $item['category_id'];
            $parentId = (string) ($item['parent_id'] ?? '0');
            $parent = $parentId === '0' || $parentId === '' ? null : (int) $parentId;
            if (array_key_exists($id, $overrides)) {
                $mapped = $overrides[$id];
                $parent = $mapped === null || $mapped === 0 || $mapped === '0' ? null : (int) $mapped;
            }
            $categoryRows[] = [
                'id' => $id,
                'parent_id' => $parent,
                'name_ka' => (string) ($item['category'] ?? ''),
                'synced_at' => $startedAt,
                'updated_at' => $startedAt,
                'created_at' => $startedAt,
            ];
        }

        $knownCategoryIds = array_flip(array_column($categoryRows, 'id'));
        $fallbacks = config('catalog.category_fallbacks', []);

        $trackedProductFields = [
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
        $existingProducts = Product::query()
            ->get(['id', ...$trackedProductFields])
            ->keyBy(fn (Product $product) => (int) $product->id);
        $productRows = [];
        $brands = [];
        $skippedProductRows = 0;
        $productsWithoutCategory = 0;
        $fallbackCounts = [];
        $unmappedCategoryCounts = [];
        foreach ($productsPayload as $item) {
            if (! is_array($item) || ! isset($item['product_id'])) {
                $skippedProductRows++;
                continue;
            }

            $features = $item['features'] ?? null;
            $featuresArray = is_array($features) ? $features : [];
            $brand = is_array($features) ? ($features[$brandKey] ?? null) : null;
            $brand = is_string($brand) && $brand !== '' ? $brand : null;
            if ($brand) {
                $brands[$brand] = true;
            }

            $name = (string) ($item['product'] ?? '');
            $short = isset($item['short_description']) ? (string) $item['short_description'] : '';
            $full = isset($item['full_description']) ? (string) $item['full_description'] : '';
            $images = $item['images'] ?? [];
            $id = (int) $item['product_id'];
            $categoryId = isset($item['category_id']) && $item['category_id'] !== '' ? (int) $item['category_id'] : null;
            if ($categoryId === null) {
                $productsWithoutCategory++;
            } elseif (! isset($knownCategoryIds[$categoryId])) {
                $sourceCategoryId = $categoryId;
                $mapped = $fallbacks[$sourceCategoryId] ?? null;
                if ($mapped !== null) {
                    $categoryId = (int) $mapped;
                    $fallbackCounts[$sourceCategoryId] = ($fallbackCounts[$sourceCategoryId] ?? 0) + 1;
                } else {
                    $unmappedCategoryCounts[$sourceCategoryId] = ($unmappedCategoryCounts[$sourceCategoryId] ?? 0) + 1;
                }
            }

            $price = (float) ($item['price'] ?? 0);
            $inStock = ($item['in_stock'] ?? null) === '1' || ($item['in_stock'] ?? null) === 1 || ($item['in_stock'] ?? null) === true;

            $productRows[] = [
                'id' => $id,
                'product_code' => (string) ($item['product_code'] ?? ''),
                'category_id' => $categoryId,
                'name_ka' => $name,
                'short_description_ka' => $short === '' ? null : $short,
                'description_ka' => $full === '' ? null : $full,
                'price' => $price,
                'in_stock' => $inStock,
                'stock_level' => isset($item['amount']) ? (string) $item['amount'] : null,
                'brand' => $brand,
                'features' => json_encode($featuresArray, JSON_UNESCAPED_UNICODE),
                'images' => json_encode(is_array($images) ? array_values($images) : [], JSON_UNESCAPED_UNICODE),
                'in_feed' => true,
                'first_seen_at' => $startedAt,
                'synced_at' => $startedAt,
                'updated_at' => $startedAt,
                'created_at' => $startedAt,
            ];
        }

        $newCount = 0;
        $productChanges = [];
        foreach ($productRows as $row) {
            $existing = $existingProducts->get($row['id']);
            if ($existing === null) {
                $newCount++;
                $productChanges[] = [
                    'event' => 'product_added',
                    'product_id' => $row['id'],
                    'product_code' => $row['product_code'],
                    'name' => $row['name_ka'],
                    'fields' => $this->productSnapshot($row, $trackedProductFields),
                ];
                continue;
            }

            $changes = [];
            foreach ($trackedProductFields as $field) {
                $before = $this->normalizeProductValue($field, $existing->getAttribute($field));
                $after = $this->normalizeProductValue($field, $row[$field]);
                if ($before !== $after) {
                    $changes[$field] = ['from' => $before, 'to' => $after];
                }
            }

            if ($changes !== []) {
                $productChanges[] = [
                    'event' => $existing->in_feed ? 'product_updated' : 'product_returned_to_feed',
                    'product_id' => $row['id'],
                    'product_code' => $row['product_code'],
                    'name' => $row['name_ka'],
                    'fields' => $changes,
                ];
            }
        }
        $updatedCount = count(array_filter(
            $productChanges,
            fn ($change) => $change['event'] === 'product_updated'
        ));
        $returnedCount = count(array_filter(
            $productChanges,
            fn ($change) => $change['event'] === 'product_returned_to_feed'
        ));

        foreach (array_chunk($categoryRows, 200) as $chunk) {
            Category::query()->upsert(
                $chunk,
                ['id'],
                ['parent_id', 'name_ka', 'synced_at', 'updated_at']
            );
        }
        Log::channel('catalog_sync')->info('Categories upserted.', [
            'run_id' => $runId,
            'upserted' => count($categoryRows),
            'skipped_invalid_rows' => $skippedCategoryRows,
        ]);

        $productUpdateColumns = [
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
            'synced_at',
            'updated_at',
        ];

        foreach (array_chunk($productRows, 200) as $chunk) {
            Product::query()->upsert($chunk, ['id'], $productUpdateColumns);
        }
        foreach ($productChanges as $change) {
            $message = match ($change['event']) {
                'product_added' => 'Product added to catalog feed.',
                'product_returned_to_feed' => 'Product returned to catalog feed.',
                default => 'Product updated from catalog feed.',
            };
            Log::channel('catalog_sync')->info($message, [
                'run_id' => $runId,
                ...$change,
            ]);
        }
        Log::channel('catalog_sync')->info('Products upserted.', [
            'run_id' => $runId,
            'upserted' => count($productRows),
            'new' => $newCount,
            'updated' => $updatedCount,
            'returned_to_feed' => $returnedCount,
            'unchanged' => count($productRows) - count($productChanges),
            'skipped_invalid_rows' => $skippedProductRows,
            'without_category' => $productsWithoutCategory,
            'category_fallbacks' => $fallbackCounts,
            'unmapped_category_ids' => $unmappedCategoryCounts,
            'brands_found' => count($brands),
        ]);

        $feedProductIds = array_column($productRows, 'id');
        $goneProducts = Product::query()
            ->where('in_feed', true)
            ->when(
                $feedProductIds === [],
                fn ($query) => $query->whereRaw('1 = 1'),
                fn ($query) => $query->whereNotIn('id', $feedProductIds)
            )
            ->get(['id', ...$trackedProductFields]);
        $gone = Product::query()
            ->where('in_feed', true)
            ->when(
                $feedProductIds === [],
                fn ($query) => $query->whereRaw('1 = 1'),
                fn ($query) => $query->whereNotIn('id', $feedProductIds)
            )
            ->update(['in_feed' => false, 'updated_at' => $startedAt]);
        foreach ($goneProducts as $product) {
            Log::channel('catalog_sync')->warning('Product no longer present in catalog feed; retained in database and marked out of feed.', [
                'run_id' => $runId,
                'event' => 'product_removed_from_feed',
                'product_id' => (int) $product->id,
                'product_code' => $product->product_code,
                'name' => $product->name_ka,
                'last_known_values' => [
                    ...$this->productModelSnapshot($product, $trackedProductFields),
                    'in_feed' => true,
                ],
            ]);
        }
        Log::channel('catalog_sync')->info('Products marked out of feed.', [
            'run_id' => $runId,
            'count' => $gone,
        ]);

        $order = 1;
        foreach (config('catalog.nav_featured_ids', []) as $categoryId) {
            Category::query()
                ->where('id', $categoryId)
                ->whereNull('nav_order')
                ->update(['nav_order' => $order]);
            $order++;
        }

        $unpricedInStock = 0;
        $outOfStock = 0;
        foreach ($productRows as $row) {
            if (! $row['in_stock']) {
                $outOfStock++;
            }
            if ($row['in_stock'] && (float) $row['price'] <= 0) {
                $unpricedInStock++;
            }
        }

        $this->info(sprintf(
            'categories upserted: %d | products upserted: %d | new: %d | gone: %d | brands found: %d',
            count($categoryRows),
            count($productRows),
            $newCount,
            $gone,
            count($brands)
        ));
        $duration = round(microtime(true) - $wallStart, 3);
        $memoryPeakMb = round(memory_get_peak_usage(true) / 1024 / 1024, 1);
        Log::channel('catalog_sync')->info('Catalog sync completed.', [
            'run_id' => $runId,
            'categories_upserted' => count($categoryRows),
            'products_upserted' => count($productRows),
            'new_products' => $newCount,
            'existing_products_updated' => $updatedCount,
            'existing_products_returned_to_feed' => $returnedCount,
            'existing_products_unchanged' => count($productRows) - count($productChanges),
            'products_marked_gone' => $gone,
            'products_physically_deleted' => 0,
            'brands_found' => count($brands),
            'out_of_stock_products' => $outOfStock,
            'in_stock_products_with_zero_price' => $unpricedInStock,
            'duration_seconds' => $duration,
            'peak_memory_mb' => $memoryPeakMb,
        ]);
        if ($unpricedInStock > 0) {
            $this->warn(sprintf(
                'in-stock products with feed price 0.00: %d (shown as price on request)',
                $unpricedInStock
            ));
        }

        $this->info(sprintf(
            'duration: %.2fs | peak memory: %.1f MB',
            $duration,
            $memoryPeakMb
        ));

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function productSnapshot(array $row, array $fields): array
    {
        $snapshot = [];
        foreach ($fields as $field) {
            $snapshot[$field] = $this->normalizeProductValue($field, $row[$field]);
        }

        return $snapshot;
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function productModelSnapshot(Product $product, array $fields): array
    {
        $snapshot = [];
        foreach ($fields as $field) {
            $snapshot[$field] = $this->normalizeProductValue($field, $product->getAttribute($field));
        }

        return $snapshot;
    }

    private function normalizeProductValue(string $field, mixed $value): mixed
    {
        if (in_array($field, ['features', 'images'], true)) {
            if (is_string($value)) {
                $decoded = json_decode($value, true);

                return is_array($decoded) ? $this->normalizeJsonValue($decoded) : null;
            }

            return is_array($value) ? $this->normalizeJsonValue($value) : null;
        }

        return match ($field) {
            'category_id' => $value === null ? null : (int) $value,
            'price' => number_format((float) $value, 2, '.', ''),
            'in_stock' => (bool) $value,
            'product_code', 'name_ka', 'short_description_ka', 'description_ka', 'stock_level', 'brand' => $value === null ? null : (string) $value,
            default => $value,
        };
    }

    private function normalizeJsonValue(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->normalizeJsonValue($item);
            }
        }

        return $value;
    }

    /**
     * @return list<mixed>|null
     */
    private function fetchList(string $url, int $timeout, string $label, string $runId): ?array
    {
        $path = $this->localPath($url);
        if ($path !== null) {
            $data = $this->decodeJsonList($this->readLocalFile($path, $label), $label);
            if ($data === null) {
                Log::channel('catalog_sync')->error('Local catalog feed could not be read or was invalid.', [
                    'run_id' => $runId,
                    'feed' => $label,
                    'source' => 'local_file',
                ]);
            }

            return $data;
        }

        try {
            $request = Http::timeout($timeout)->retry(2, 200);
            $proxyHost = strtolower(trim((string) config('catalog.proxy.client_host')));
            $urlHost = strtolower((string) parse_url($url, PHP_URL_HOST));
            if ($proxyHost !== '' && $urlHost === $proxyHost) {
                if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
                    $this->error("Failed to fetch {$label}: the configured proxy must use HTTPS");

                    return null;
                }

                $username = (string) config('catalog.proxy.client_username');
                $password = (string) config('catalog.proxy.client_password');
                if ($username === '' || $password === '') {
                    $this->error("Failed to fetch {$label}: proxy credentials are not configured");

                    return null;
                }

                $request = $request->withBasicAuth($username, $password);
            }

            $response = $request->get($url);
        } catch (\Throwable $e) {
            $responseMessage = $e instanceof \Illuminate\Http\Client\RequestException
                ? $e->response->json('message')
                : null;
            $message = is_string($responseMessage) ? $responseMessage : $e->getMessage();
            $this->error("Failed to fetch {$label}: ".$message);
            Log::channel('catalog_sync')->error('Catalog feed request failed.', [
                'run_id' => $runId,
                'feed' => $label,
                'source' => $this->sourceName($url),
                'error' => $message,
            ]);

            return null;
        }

        if (! $response->successful()) {
            $this->error("Failed to fetch {$label}: HTTP ".$response->status());
            Log::channel('catalog_sync')->error('Catalog feed returned an unsuccessful HTTP status.', [
                'run_id' => $runId,
                'feed' => $label,
                'source' => $this->sourceName($url),
                'http_status' => $response->status(),
            ]);

            return null;
        }

        $data = $this->decodeJsonList($response->body(), $label);
        if ($data === null) {
            Log::channel('catalog_sync')->error('Catalog feed response was invalid.', [
                'run_id' => $runId,
                'feed' => $label,
                'source' => $this->sourceName($url),
                'http_status' => $response->status(),
                'response_bytes' => strlen($response->body()),
            ]);
        }

        return $data;
    }

    private function sourceName(string $url): string
    {
        $path = $this->localPath($url);
        if ($path !== null) {
            return 'local_file';
        }

        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) ? $host : 'configured_source';
    }

    private function localPath(string $url): ?string
    {
        if (str_starts_with($url, 'file://')) {
            $path = parse_url($url, PHP_URL_PATH);

            return is_string($path) && $path !== '' ? $path : null;
        }

        if (str_starts_with($url, '/') && ! str_contains($url, '://')) {
            return $url;
        }

        return null;
    }

    private function readLocalFile(string $path, string $label): ?string
    {
        if (! is_readable($path)) {
            $this->error("Failed to fetch {$label}: cannot read {$path}");

            return null;
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            $this->error("Failed to fetch {$label}: cannot read {$path}");

            return null;
        }

        return $raw;
    }

    /**
     * @return list<mixed>|null
     */
    private function decodeJsonList(?string $raw, string $label): ?array
    {
        if ($raw === null) {
            return null;
        }

        $data = json_decode($raw, true);
        if (! is_array($data) || $data === [] || ! array_is_list($data)) {
            $this->error("{$label} feed is empty or not a JSON array");

            return null;
        }

        return $data;
    }
}
