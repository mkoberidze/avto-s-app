<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\BrandPromotion;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Client\Request;
use Tests\Fixtures\CatalogFeed;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        putenv('DB_CONNECTION=sqlite');
        putenv('DB_DATABASE=:memory:');
        $_ENV['DB_CONNECTION'] = 'sqlite';
        $_ENV['DB_DATABASE'] = ':memory:';
        $_SERVER['DB_CONNECTION'] = 'sqlite';
        $_SERVER['DB_DATABASE'] = ':memory:';

        parent::setUp();

        config([
            'catalog.products_url' => CatalogFeed::productsUrl(),
            'catalog.categories_url' => CatalogFeed::categoriesUrl(),
        ]);
    }

    public function test_sync_is_idempotent_and_keeps_first_seen_at(): void
    {
        $this->fakeFeed();

        $this->artisan('catalog:sync')->assertSuccessful();
        $first = Product::query()->orderBy('id')->get()->map->getAttributes()->all();
        $seen = Product::query()->find(101)->first_seen_at->toJSON();

        $this->artisan('catalog:sync')->assertSuccessful();
        $second = Product::query()->orderBy('id')->get()->map->getAttributes()->all();

        $this->assertSame(12, Product::query()->count());
        $this->assertSame($seen, Product::query()->find(101)->first_seen_at->toJSON());

        $ignore = ['synced_at', 'updated_at'];
        foreach ($first as $i => $row) {
            foreach ($ignore as $key) {
                unset($row[$key], $second[$i][$key]);
            }
            $this->assertEquals($row, $second[$i]);
        }
    }

    public function test_sync_writes_a_detailed_summary_to_catalog_sync_log(): void
    {
        $this->fakeFeed();
        $entries = [];

        Log::listen(function ($event) use (&$entries) {
            if (isset($event->context['run_id'])) {
                $entries[] = [
                    'message' => $event->message,
                    'context' => $event->context,
                ];
            }
        });

        $this->artisan('catalog:sync')->assertSuccessful();

        $completion = collect($entries)->firstWhere('message', 'Catalog sync completed.');
        $this->assertNotNull($completion);
        $this->assertSame(11, $completion['context']['categories_upserted']);
        $this->assertSame(12, $completion['context']['products_upserted']);
        $this->assertSame(12, $completion['context']['new_products']);
        $this->assertSame(0, $completion['context']['products_marked_gone']);
        $this->assertArrayHasKey('duration_seconds', $completion['context']);
        $this->assertArrayHasKey('peak_memory_mb', $completion['context']);
        $this->assertNotEmpty($completion['context']['run_id']);
    }

    public function test_sync_logs_added_updated_and_removed_products_with_values(): void
    {
        $products = CatalogFeed::products();
        Http::fake(function (Request $request) use (&$products) {
            return Http::response(str_contains($request->url(), 'category.json')
                ? CatalogFeed::categories()
                : $products);
        });
        $entries = [];
        Log::listen(function ($event) use (&$entries) {
            if (isset($event->context['run_id'])) {
                $entries[] = [
                    'message' => $event->message,
                    'context' => $event->context,
                ];
            }
        });

        $this->artisan('catalog:sync')->assertSuccessful();
        $entries = [];
        Product::query()->whereKey(104)->update(['in_feed' => false]);

        $products[0]['product'] = 'Updated IP camera A';
        $products[0]['price'] = '125.00';
        $products = array_values(array_filter(
            $products,
            fn (array $product) => $product['product_id'] !== '102'
        ));
        $products[] = CatalogFeed::product('113', '36', 'CAM-113', 'New IP camera', 'Hikvision', '75.00', '1', '**');

        $this->artisan('catalog:sync')->assertSuccessful();

        $updated = collect($entries)->first(fn ($entry) => ($entry['context']['event'] ?? null) === 'product_updated'
            && ($entry['context']['product_id'] ?? null) === 101);
        $this->assertNotNull($updated);
        $this->assertSame(
            ['from' => 'IP camera A', 'to' => 'Updated IP camera A'],
            $updated['context']['fields']['name_ka']
        );
        $this->assertSame(
            ['from' => '100.00', 'to' => '125.00'],
            $updated['context']['fields']['price']
        );

        $returned = collect($entries)->first(fn ($entry) => ($entry['context']['event'] ?? null) === 'product_returned_to_feed'
            && ($entry['context']['product_id'] ?? null) === 104);
        $this->assertNotNull($returned);
        $this->assertSame(
            ['from' => false, 'to' => true],
            $returned['context']['fields']['in_feed']
        );

        $added = collect($entries)->first(fn ($entry) => ($entry['context']['event'] ?? null) === 'product_added'
            && ($entry['context']['product_id'] ?? null) === 113);
        $this->assertNotNull($added);
        $this->assertSame('New IP camera', $added['context']['fields']['name_ka']);
        $this->assertSame('75.00', $added['context']['fields']['price']);

        $removed = collect($entries)->first(fn ($entry) => ($entry['context']['event'] ?? null) === 'product_removed_from_feed'
            && ($entry['context']['product_id'] ?? null) === 102);
        $this->assertNotNull($removed);
        $this->assertSame('IP camera B', $removed['context']['last_known_values']['name_ka']);
        $this->assertArrayHasKey('description_ka', $removed['context']['last_known_values']);
        $this->assertFalse(Product::query()->find(102)->in_feed);

        $completion = collect($entries)->firstWhere('message', 'Catalog sync completed.');
        $this->assertSame(1, $completion['context']['new_products']);
        $this->assertSame(1, $completion['context']['existing_products_updated']);
        $this->assertSame(9, $completion['context']['existing_products_unchanged']);
        $this->assertSame(1, $completion['context']['existing_products_returned_to_feed']);
        $this->assertSame(1, $completion['context']['products_marked_gone']);
        $this->assertSame(0, $completion['context']['products_physically_deleted']);
    }

    public function test_unchanged_products_do_not_generate_product_diff_entries(): void
    {
        $this->fakeFeed();
        $this->artisan('catalog:sync')->assertSuccessful();
        $entries = [];

        Log::listen(function ($event) use (&$entries) {
            if (isset($event->context['run_id'])) {
                $entries[] = [
                    'message' => $event->message,
                    'context' => $event->context,
                ];
            }
        });

        $this->artisan('catalog:sync')->assertSuccessful();

        $diffs = collect($entries)->filter(fn ($entry) => str_starts_with(
            (string) ($entry['context']['event'] ?? ''),
            'product_'
        ));
        $this->assertCount(0, $diffs);

        $completion = collect($entries)->firstWhere('message', 'Catalog sync completed.');
        $this->assertSame(0, $completion['context']['new_products']);
        $this->assertSame(0, $completion['context']['existing_products_updated']);
        $this->assertSame(12, $completion['context']['existing_products_unchanged']);
    }

    public function test_sync_sends_basic_auth_only_to_configured_https_proxy_host(): void
    {
        $categoriesUrl = 'https://sentra.test/api/catalog-feed/categories';
        $productsUrl = 'https://sentra.test/api/catalog-feed/products';
        config([
            'catalog.categories_url' => $categoriesUrl,
            'catalog.products_url' => $productsUrl,
            'catalog.proxy.client_host' => 'sentra.test',
            'catalog.proxy.client_username' => 'local-sync',
            'catalog.proxy.client_password' => 'local-secret',
        ]);
        Http::fake(function (Request $request, array $options) use ($categoriesUrl, $productsUrl) {
            $this->assertSame(['local-sync', 'local-secret'], $options['auth'] ?? null);

            return Http::response($request->url() === $categoriesUrl
                ? CatalogFeed::categories()
                : CatalogFeed::products());
        });

        $this->artisan('catalog:sync')->assertSuccessful();

        Http::assertSentCount(2);
    }

    public function test_sync_never_sends_proxy_credentials_to_another_host(): void
    {
        $categoriesUrl = 'https://other.example/categories.json';
        $productsUrl = 'https://other.example/products.json';
        config([
            'catalog.categories_url' => $categoriesUrl,
            'catalog.products_url' => $productsUrl,
            'catalog.proxy.client_host' => 'sentra.test',
            'catalog.proxy.client_username' => 'local-sync',
            'catalog.proxy.client_password' => 'local-secret',
        ]);
        Http::fake(function (Request $request, array $options) use ($categoriesUrl) {
            $this->assertArrayNotHasKey('auth', $options);

            return Http::response($request->url() === $categoriesUrl
                ? CatalogFeed::categories()
                : CatalogFeed::products());
        });

        $this->artisan('catalog:sync')->assertSuccessful();

        Http::assertSentCount(2);
    }

    public function test_sync_does_not_touch_our_columns(): void
    {
        $this->fakeFeed();
        $this->artisan('catalog:sync')->assertSuccessful();

        Product::query()->whereKey(101)->update([
            'is_hidden' => true,
            'is_featured' => true,
        ]);
        Category::query()->whereKey(32)->update(['nav_order' => 99]);

        $this->artisan('catalog:sync')->assertSuccessful();

        $product = Product::query()->find(101);
        $this->assertTrue($product->is_hidden);
        $this->assertTrue($product->is_featured);
        $this->assertSame(99, Category::query()->find(32)->nav_order);
    }

    public function test_empty_feed_leaves_database_unchanged_and_fails(): void
    {
        $categories = CatalogFeed::categories();
        Http::fake(function ($request) use (&$categories) {
            if (str_contains($request->url(), 'category.json')) {
                return Http::response($categories);
            }

            return Http::response(CatalogFeed::products());
        });

        $this->artisan('catalog:sync')->assertSuccessful();
        $before = Product::query()->count();

        $categories = [];
        $this->artisan('catalog:sync')->assertFailed();
        $this->assertSame($before, Product::query()->count());
        $this->assertSame(12, Product::query()->where('in_feed', true)->count());
    }

    public function test_missing_product_is_marked_out_of_feed_and_hidden_from_api(): void
    {
        $products = CatalogFeed::products();
        Http::fake(function ($request) use (&$products) {
            if (str_contains($request->url(), 'category.json')) {
                return Http::response(CatalogFeed::categories());
            }

            return Http::response($products);
        });

        $this->artisan('catalog:sync')->assertSuccessful();

        $products = array_values(array_filter(
            CatalogFeed::products(),
            fn (array $item) => $item['product_id'] !== '101'
        ));

        $this->artisan('catalog:sync')->assertSuccessful();

        $gone = Product::query()->find(101);
        $this->assertNotNull($gone);
        $this->assertFalse($gone->in_feed);

        $this->getJson('/api/products/101')->assertNotFound();
        $ids = collect($this->getJson('/api/products?per_page=60')->json('products'))->pluck('id');
        $this->assertFalse($ids->contains('101'));
    }

    public function test_category_filter_includes_descendants(): void
    {
        $this->fakeFeed();
        $this->artisan('catalog:sync')->assertSuccessful();

        $ids = collect($this->getJson('/api/products?category_id=32&per_page=60')->json('products'))
            ->pluck('id')
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['101', '102', '103', '109', '112'], $ids);
    }

    public function test_sort_brand_price_search_and_pagination(): void
    {
        $this->fakeFeed();
        $this->artisan('catalog:sync')->assertSuccessful();

        $newest = $this->getJson('/api/products?sort=newest&per_page=60')->json('products');
        $this->assertSame('112', $newest[0]['id']);
        $this->assertTrue($newest[0]['in_stock']);
        $this->assertSame('107', collect($newest)->last()['id']);
        $this->assertFalse(collect($newest)->last()['in_stock']);

        $priceAsc = $this->getJson('/api/products?sort=priceAsc&per_page=60')->json('products');
        $this->assertStockThen($priceAsc, fn ($row) => $row['price']);

        $priceDesc = collect($this->getJson('/api/products?sort=priceDesc&per_page=60')->json('products'))->pluck('price')->all();
        $this->assertEquals(1000, $priceDesc[0]);

        $named = $this->getJson('/api/products?sort=name&per_page=60')->json('products');
        $this->assertStockThen($named, fn ($row) => $row['name']);

        $hikvision = $this->getJson('/api/products?brand[]=Hikvision&per_page=60')->json();
        $this->assertSame(4, $hikvision['total']);
        foreach ($hikvision['products'] as $product) {
            $this->assertSame('Hikvision', $product['brand']);
        }

        $range = $this->getJson('/api/products?min_price=80&max_price=160&per_page=60')->json('products');
        foreach ($range as $product) {
            $this->assertTrue($product['price'] >= 80 && $product['price'] <= 160);
        }

        $search = $this->getJson('/api/products?q=FIRE-104&per_page=60')->json('products');
        $this->assertCount(1, $search);
        $this->assertSame('104', $search[0]['id']);

        $page1 = $this->getJson('/api/products?per_page=5&page=1')->json();
        $page2 = $this->getJson('/api/products?per_page=5&page=2')->json();
        $this->assertSame(12, $page1['total']);
        $this->assertSame(5, $page1['per_page']);
        $this->assertCount(5, $page1['products']);
        $this->assertCount(5, $page2['products']);
        $this->assertNotSame($page1['products'][0]['id'], $page2['products'][0]['id']);

        $inStock = $this->getJson('/api/products?in_stock=1&per_page=60')->json();
        $this->assertSame(11, $inStock['total']);
    }

    public function test_active_brand_promotion_is_shown_in_catalog_and_product_detail(): void
    {
        $this->fakeFeed();
        $this->artisan('catalog:sync')->assertSuccessful();
        $startsAt = now();
        BrandPromotion::query()->create([
            'brand' => 'AJAX',
            'discount_percent' => 15,
            'duration_days' => 8,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addDays(8),
            'is_active' => true,
        ]);

        $listing = collect($this->getJson('/api/products?brand[]=AJAX&per_page=60')->json('products'))
            ->firstWhere('id', '108');
        $this->assertEquals(76.5, $listing['price']);
        $this->assertEquals(90, $listing['original_price']);
        $this->assertSame(15, $listing['discount_percent']);
        $this->assertNotEmpty($listing['promotion_ends_at']);

        $this->getJson('/api/products/108')
            ->assertOk()
            ->assertJsonPath('price', 76.5)
            ->assertJsonPath('original_price', 90)
            ->assertJsonPath('discount_percent', 15);
    }

    public function test_expired_brand_promotion_does_not_change_product_price(): void
    {
        $this->fakeFeed();
        $this->artisan('catalog:sync')->assertSuccessful();
        BrandPromotion::query()->create([
            'brand' => 'AJAX',
            'discount_percent' => 15,
            'duration_days' => 8,
            'starts_at' => now()->subDays(9),
            'ends_at' => now()->subSecond(),
            'is_active' => true,
        ]);

        $this->getJson('/api/products/108')
            ->assertOk()
            ->assertJsonPath('price', 90)
            ->assertJsonMissingPath('discount_percent');
    }

    public function test_hidden_and_out_of_feed_products_never_appear(): void
    {
        $this->fakeFeed();
        $this->artisan('catalog:sync')->assertSuccessful();

        Product::query()->whereKey(102)->update(['is_hidden' => true]);
        Product::query()->whereKey(103)->update(['in_feed' => false]);
        Category::query()->whereKey(155)->update(['is_hidden' => true]);

        $productIds = collect($this->getJson('/api/products?per_page=60')->json('products'))->pluck('id');
        $this->assertFalse($productIds->contains('102'));
        $this->assertFalse($productIds->contains('103'));

        $this->getJson('/api/products/102')->assertNotFound();
        $this->getJson('/api/products/103')->assertNotFound();

        $brandNames = collect($this->getJson('/api/brands')->json())->pluck('name');
        $this->assertFalse($brandNames->contains('Dahua'));

        $categoryIds = collect($this->getJson('/api/categories')->json())->pluck('id');
        $this->assertFalse($categoryIds->contains('155'));
        $this->assertFalse($categoryIds->contains('999'));
        $this->assertTrue($categoryIds->contains('32'));
    }

    public function test_empty_categories_are_omitted_from_public_api(): void
    {
        $this->fakeFeed();
        $this->artisan('catalog:sync')->assertSuccessful();

        $ids = collect($this->getJson('/api/categories')->json())->pluck('id');
        $this->assertFalse($ids->contains('999'));
        $this->assertFalse($ids->contains('152'));
        $this->assertTrue($ids->contains('32'));
        $this->assertTrue($ids->contains('77'));
    }

    public function test_category_parent_overrides_nest_stray_roots(): void
    {
        $this->fakeFeed();
        $this->artisan('catalog:sync')->assertSuccessful();

        $this->assertSame(77, (int) Category::query()->find(152)->parent_id);
        $this->assertSame(77, (int) Category::query()->find(180)->parent_id);
        $this->assertNull(Category::query()->find(32)->parent_id);
    }

    public function test_sync_from_local_file_path(): void
    {
        $dir = sys_get_temp_dir().'/catalog-feed-'.uniqid();
        mkdir($dir);
        file_put_contents($dir.'/category.json', json_encode(CatalogFeed::categories(), JSON_UNESCAPED_UNICODE));
        file_put_contents($dir.'/products.json', json_encode(CatalogFeed::products(), JSON_UNESCAPED_UNICODE));

        config([
            'catalog.categories_url' => $dir.'/category.json',
            'catalog.products_url' => $dir.'/products.json',
        ]);

        Http::fake();

        $this->artisan('catalog:sync')->assertSuccessful();

        $this->assertSame(11, Category::query()->count());
        $this->assertSame(12, Product::query()->count());
        Http::assertNothingSent();

        array_map('unlink', glob($dir.'/*') ?: []);
        rmdir($dir);
    }

    public function test_category_fallback_applies_only_when_missing_and_is_idempotent(): void
    {
        config(['catalog.category_fallbacks' => [115 => 77, 32 => 999]]);

        $products = CatalogFeed::products();
        $products[] = CatalogFeed::product('113', '115', 'FIRE-113', 'Mapped fire item', 'Unipos', '10.00', '1', '**');

        Http::fake([
            CatalogFeed::categoriesUrl() => Http::response(CatalogFeed::categories()),
            CatalogFeed::productsUrl() => Http::response($products),
        ]);

        $this->artisan('catalog:sync')->assertSuccessful();

        $this->assertSame(77, (int) Product::query()->find(113)->category_id);
        $this->assertSame(32, (int) Product::query()->find(109)->category_id);
        $this->assertSame(555, (int) Product::query()->find(106)->category_id);

        $this->artisan('catalog:sync')->assertSuccessful();
        $this->assertSame(77, (int) Product::query()->find(113)->category_id);
        $this->assertSame(32, (int) Product::query()->find(109)->category_id);
    }

    public function test_featured_filter_returns_only_featured_products(): void
    {
        $this->fakeFeed();
        $this->artisan('catalog:sync')->assertSuccessful();

        $this->assertSame(0, $this->getJson('/api/products?featured=1')->json('total'));

        Product::query()->whereKey(101)->update(['is_featured' => true]);
        Product::query()->whereKey(107)->update(['is_featured' => true]);
        Product::query()->whereKey(102)->update(['is_featured' => true, 'is_hidden' => true]);

        $payload = $this->getJson('/api/products?featured=1')->json();
        $this->assertSame(2, $payload['total']);
        $this->assertSame('101', $payload['products'][0]['id']);
        $this->assertTrue($payload['products'][0]['in_stock']);
        $this->assertSame('107', $payload['products'][1]['id']);
        $this->assertFalse($payload['products'][1]['in_stock']);
    }

    public function test_html_in_descriptions_is_sanitized_on_output(): void
    {
        $this->fakeFeed();
        $this->artisan('catalog:sync')->assertSuccessful();

        $list = $this->getJson('/api/products/112')->json();
        $this->assertSame('Short safe', $this->getJson('/api/products?q=HTML&per_page=60')->json('products.0.short_description'));
        $this->assertStringNotContainsString('<script', $list['description']);
        $this->assertStringNotContainsString('onerror', $list['description']);
        $this->assertStringNotContainsString('<img', $list['description']);
        $this->assertStringContainsString('<p>Hello</p>', $list['description']);
        $this->assertStringContainsString('<a href="https://example.com">link</a>', $list['description']);
        $this->assertIsString($list['id']);
        $this->assertIsString($list['category_id']);
        $this->assertTrue(is_int($list['price']) || is_float($list['price']));
        $this->assertFalse($list['price_on_request']);
        $this->assertIsBool($list['in_stock']);
        $this->assertSame('****', $this->getJson('/api/products/106')->json('stock_level'));
        $this->assertSame([], $this->getJson('/api/products/105')->json('features'));
        $this->assertSame('', $this->getJson('/api/products/104')->json('description'));
        $this->assertCount(1, $this->getJson('/api/products?q=CAM-101')->json('products.0.images'));
        $this->assertCount(2, $this->getJson('/api/products/101')->json('images'));
    }

    public function test_zero_feed_price_is_price_on_request(): void
    {
        $this->fakeFeed();
        $this->artisan('catalog:sync')->assertSuccessful();
        Product::query()->whereKey(101)->update(['price' => 0]);

        $detail = $this->getJson('/api/products/101')->assertOk()->json();
        $this->assertSame(0, $detail['price']);
        $this->assertTrue($detail['price_on_request']);
        $this->assertTrue($detail['in_stock']);

        $list = collect($this->getJson('/api/products?q=CAM-101&per_page=60')->json('products'))->firstWhere('id', '101');
        $this->assertTrue($list['price_on_request']);
    }

    public function test_language_query_is_ignored_and_returns_georgian(): void
    {
        $this->fakeFeed();
        $this->artisan('catalog:sync')->assertSuccessful();

        $plain = $this->getJson('/api/products/101')->assertOk()->json();
        $en = $this->getJson('/api/products/101?language=en')->assertOk()->json();
        $ru = $this->getJson('/api/products/101?language=ru')->assertOk()->json();
        $this->assertSame('IP camera A', $plain['name']);
        $this->assertSame($plain['name'], $en['name']);
        $this->assertSame($plain['name'], $ru['name']);
        $this->assertSame($plain['short_description'], $en['short_description']);

        $cats = $this->getJson('/api/categories')->assertOk()->json();
        $catsEn = $this->getJson('/api/categories?language=en')->assertOk()->json();
        $this->assertSame($cats[0]['name'], $catsEn[0]['name']);
        $this->assertSame('ვიდეო მეთვალყურეობა', collect($cats)->firstWhere('id', '32')['name']);
    }

    private function fakeFeed(): void
    {
        Http::fake([
            CatalogFeed::categoriesUrl() => Http::response(CatalogFeed::categories()),
            CatalogFeed::productsUrl() => Http::response(CatalogFeed::products()),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $products
     */
    private function assertStockThen(array $products, callable $key): void
    {
        $inStock = [];
        $outOfStock = [];
        $seenOutOfStock = false;

        foreach ($products as $product) {
            if ($product['in_stock']) {
                $this->assertFalse($seenOutOfStock, 'Out-of-stock products must come after in-stock products');
                $inStock[] = $key($product);
            } else {
                $seenOutOfStock = true;
                $outOfStock[] = $key($product);
            }
        }

        $sortedInStock = $inStock;
        $sortedOutOfStock = $outOfStock;
        $flags = is_numeric($inStock[0] ?? $outOfStock[0] ?? null) ? SORT_NUMERIC : SORT_STRING;
        sort($sortedInStock, $flags);
        sort($sortedOutOfStock, $flags);

        $this->assertSame($sortedInStock, $inStock);
        $this->assertSame($sortedOutOfStock, $outOfStock);
    }
}
