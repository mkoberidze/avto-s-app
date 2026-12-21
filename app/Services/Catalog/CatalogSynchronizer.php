<?php

namespace App\Services\Catalog;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;

/**
 * Upserts the Neotech category and product feeds into local tables.
 *
 * - Feed-owned columns are overwritten; admin flags (is_hidden, is_featured,
 *   nav_order) are kept.
 * - Products missing from the feed get in_feed=false and are never deleted.
 * - Only one run at a time (cache lock), all writes in one transaction.
 * - A feed with no valid products, or far fewer than are currently in the
 *   feed (catalog.min_feed_ratio), is rejected and nothing is written.
 */
class CatalogSynchronizer
{
    private const LOCK_NAME = 'catalog-sync';

    private const LOCK_SECONDS = 1800;

    private const CHUNK = 200;

    private const PRODUCT_UPDATE_COLUMNS = [
        ...CatalogRowMapper::TRACKED_PRODUCT_FIELDS,
        'synced_at',
        'updated_at',
    ];

    /** @var list<array{level: string, text: string}> */
    private array $lines = [];

    private string $runId = '';

    public function __construct(
        private readonly FeedClient $feeds,
        private readonly CatalogRowMapper $mapper,
    ) {}

    public function run(): SyncResult
    {
        $lock = Cache::lock(self::LOCK_NAME, self::LOCK_SECONDS);
        if (! $lock->get()) {
            return new SyncResult(SyncResult::ALREADY_RUNNING, [
                ['level' => 'error', 'text' => 'Catalog sync is already running.'],
            ]);
        }

        $this->lines = [];
        $this->runId = (string) Str::uuid();

        try {
            $status = $this->sync() ? SyncResult::SUCCEEDED : SyncResult::FAILED;
        } finally {
            $lock->release();
        }

        return new SyncResult($status, $this->lines);
    }

    private function sync(): bool
    {
        @ini_set('memory_limit', '512M');

        $wallStart = microtime(true);
        $startedAt = Carbon::now();
        $categoriesUrl = (string) config('catalog.categories_url');
        $productsUrl = (string) config('catalog.products_url');

        $this->log('info', 'Catalog sync started.', [
            'started_at' => $startedAt->toIso8601String(),
            'timeout_seconds' => (int) config('catalog.timeout', 60),
            'categories_source' => $this->feeds->sourceName($categoriesUrl),
            'products_source' => $this->feeds->sourceName($productsUrl),
        ]);

        $categoriesPayload = $this->fetch($categoriesUrl, 'categories');
        if ($categoriesPayload === null) {
            $this->log('error', 'Catalog sync stopped: category feed unavailable or invalid.', [
                'duration_seconds' => $this->since($wallStart),
            ]);

            return false;
        }

        $productsPayload = $this->fetch($productsUrl, 'products');
        if ($productsPayload === null) {
            $this->log('error', 'Catalog sync stopped: product feed unavailable or invalid.', [
                'categories_received' => count($categoriesPayload),
                'duration_seconds' => $this->since($wallStart),
            ]);

            return false;
        }

        $categories = $this->mapper->categories($categoriesPayload, $startedAt);
        $products = $this->mapper->products(
            $productsPayload,
            array_flip(array_column($categories['rows'], 'id')),
            $startedAt
        );
        unset($categoriesPayload, $productsPayload);

        if (! $this->passesCountGuard(count($products['rows']), $products['skipped'])) {
            return false;
        }

        $changes = $this->detectChanges($products['rows']);
        $feedIds = array_column($products['rows'], 'id');
        $goneProducts = Product::query()
            ->where('in_feed', true)
            ->whereNotIn('id', $feedIds)
            ->get(['id', ...CatalogRowMapper::TRACKED_PRODUCT_FIELDS]);

        DB::transaction(function () use ($categories, $products, $goneProducts, $startedAt) {
            foreach (array_chunk($categories['rows'], self::CHUNK) as $chunk) {
                Category::query()->upsert($chunk, ['id'], ['parent_id', 'name_ka', 'synced_at', 'updated_at']);
            }
            foreach (array_chunk($products['rows'], self::CHUNK) as $chunk) {
                Product::query()->upsert($chunk, ['id'], self::PRODUCT_UPDATE_COLUMNS);
            }
            foreach (array_chunk($goneProducts->modelKeys(), self::CHUNK) as $ids) {
                Product::query()->whereIn('id', $ids)->update(['in_feed' => false, 'updated_at' => $startedAt]);
            }
            $this->pinFeaturedCategories();
        });

        $this->logResults($categories, $products, $changes, $goneProducts, $wallStart);

        return true;
    }

    /**
     * @return list<mixed>|null
     */
    private function fetch(string $source, string $label): ?array
    {
        $started = microtime(true);

        try {
            $data = $this->feeds->fetch($source);
        } catch (FeedException $e) {
            $this->line('error', $e->kind === FeedException::INVALID
                ? "{$label} feed is empty or not a JSON array"
                : "Failed to fetch {$label}: ".$e->getMessage());
            $this->log('error', 'Catalog feed could not be loaded.', array_filter([
                'feed' => $label,
                'source' => $this->feeds->sourceName($source),
                'reason' => $e->kind,
                'error' => $e->getMessage(),
                'http_status' => $e->httpStatus,
                'response_bytes' => $e->responseBytes,
            ], fn ($value) => $value !== null));

            return null;
        }

        $this->log('info', $label === 'categories' ? 'Category feed loaded.' : 'Product feed loaded.', [
            'records' => count($data),
            'duration_seconds' => $this->since($started),
        ]);

        return $data;
    }

    /**
     * Refuses a product feed that would hide (most of) the catalog: no valid
     * rows at all, or fewer valid rows than min_feed_ratio of the products
     * currently in the feed.
     */
    private function passesCountGuard(int $validRows, int $skippedRows): bool
    {
        $inFeed = Product::query()->where('in_feed', true)->count();
        $ratio = (float) config('catalog.min_feed_ratio', 0.5);

        if ($validRows > 0 && ($inFeed === 0 || $validRows >= $ratio * $inFeed)) {
            return true;
        }

        $this->line('error', sprintf(
            'Refusing to sync: the product feed has %d valid rows (%d skipped) while %d products are in the feed; minimum ratio is %s. Nothing was changed.',
            $validRows,
            $skippedRows,
            $inFeed,
            $ratio
        ));
        $this->log('error', 'Catalog sync refused: product feed is too small.', [
            'valid_rows' => $validRows,
            'skipped_invalid_rows' => $skippedRows,
            'products_in_feed' => $inFeed,
            'min_feed_ratio' => $ratio,
        ]);

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function detectChanges(array $rows): array
    {
        $existing = Product::query()
            ->get(['id', ...CatalogRowMapper::TRACKED_PRODUCT_FIELDS])
            ->keyBy(fn (Product $product) => (int) $product->id);

        $changes = [];
        foreach ($rows as $row) {
            $after = $this->mapper->snapshot($row);
            $current = $existing->get($row['id']);
            if ($current === null) {
                $changes[] = $this->change('product_added', $row, $after);

                continue;
            }

            $before = $this->mapper->snapshot($current);
            $fields = [];
            foreach ($after as $field => $value) {
                if ($before[$field] !== $value) {
                    $fields[$field] = ['from' => $before[$field], 'to' => $value];
                }
            }
            if ($fields !== []) {
                $changes[] = $this->change($current->in_feed ? 'product_updated' : 'product_returned_to_feed', $row, $fields);
            }
        }

        return $changes;
    }

    private function change(string $event, array $row, array $fields): array
    {
        return [
            'event' => $event,
            'product_id' => $row['id'],
            'product_code' => $row['product_code'],
            'name' => $row['name_ka'],
            'fields' => $fields,
        ];
    }

    /**
     * Gives the configured navigation categories their order unless an admin
     * already set one.
     */
    private function pinFeaturedCategories(): void
    {
        foreach (array_values(config('catalog.nav_featured_ids', [])) as $index => $categoryId) {
            Category::query()->whereKey($categoryId)->whereNull('nav_order')->update(['nav_order' => $index + 1]);
        }
    }

    /**
     * @param  Collection<int, Product>  $goneProducts
     */
    private function logResults(array $categories, array $products, array $changes, Collection $goneProducts, float $wallStart): void
    {
        $rows = $products['rows'];
        $counts = array_count_values(array_column($changes, 'event'));
        $newCount = $counts['product_added'] ?? 0;
        $updatedCount = $counts['product_updated'] ?? 0;
        $returnedCount = $counts['product_returned_to_feed'] ?? 0;
        $unchanged = count($rows) - count($changes);
        $goneCount = $goneProducts->count();

        $this->log('info', 'Categories upserted.', [
            'upserted' => count($categories['rows']),
            'skipped_invalid_rows' => $categories['skipped'],
        ]);
        foreach ($changes as $change) {
            $this->log('info', match ($change['event']) {
                'product_added' => 'Product added to catalog feed.',
                'product_returned_to_feed' => 'Product returned to catalog feed.',
                default => 'Product updated from catalog feed.',
            }, $change);
        }
        $this->log('info', 'Products upserted.', [
            'upserted' => count($rows),
            'new' => $newCount,
            'updated' => $updatedCount,
            'returned_to_feed' => $returnedCount,
            'unchanged' => $unchanged,
            'skipped_invalid_rows' => $products['skipped'],
            'without_category' => $products['without_category'],
            'category_fallbacks' => $products['category_fallbacks'],
            'unmapped_category_ids' => $products['unmapped_category_ids'],
            'brands_found' => $products['brands'],
        ]);
        foreach ($goneProducts as $product) {
            $this->log('warning', 'Product no longer present in catalog feed; retained in database and marked out of feed.', [
                'event' => 'product_removed_from_feed',
                'product_id' => (int) $product->id,
                'product_code' => $product->product_code,
                'name' => $product->name_ka,
                'last_known_values' => [...$this->mapper->snapshot($product), 'in_feed' => true],
            ]);
        }
        $this->log('info', 'Products marked out of feed.', ['count' => $goneCount]);

        $outOfStock = count(array_filter($rows, fn (array $row) => ! $row['in_stock']));
        $unpricedInStock = count(array_filter($rows, fn (array $row) => $row['in_stock'] && (float) $row['price'] <= 0));
        $duration = $this->since($wallStart);
        $memoryPeakMb = round(memory_get_peak_usage(true) / 1024 / 1024, 1);

        $this->line('info', sprintf(
            'categories upserted: %d | products upserted: %d | new: %d | gone: %d | brands found: %d',
            count($categories['rows']),
            count($rows),
            $newCount,
            $goneCount,
            $products['brands']
        ));
        $this->log('info', 'Catalog sync completed.', [
            'categories_upserted' => count($categories['rows']),
            'products_upserted' => count($rows),
            'new_products' => $newCount,
            'existing_products_updated' => $updatedCount,
            'existing_products_returned_to_feed' => $returnedCount,
            'existing_products_unchanged' => $unchanged,
            'products_marked_gone' => $goneCount,
            'products_physically_deleted' => 0,
            'brands_found' => $products['brands'],
            'out_of_stock_products' => $outOfStock,
            'in_stock_products_with_zero_price' => $unpricedInStock,
            'duration_seconds' => $duration,
            'peak_memory_mb' => $memoryPeakMb,
        ]);
        if ($unpricedInStock > 0) {
            $this->line('warn', sprintf('in-stock products with feed price 0.00: %d (shown as price on request)', $unpricedInStock));
        }
        $this->line('info', sprintf('duration: %.2fs | peak memory: %.1f MB', $duration, $memoryPeakMb));
    }

    private function line(string $level, string $text): void
    {
        $this->lines[] = ['level' => $level, 'text' => $text];
    }

    private function log(string $level, string $message, array $context = []): void
    {
        $this->channel()->log($level, $message, ['run_id' => $this->runId, ...$context]);
    }

    private function channel(): LoggerInterface
    {
        return Log::channel('catalog_sync');
    }

    private function since(float $start): float
    {
        return round(microtime(true) - $start, 3);
    }
}
