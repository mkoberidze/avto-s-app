<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\CatalogFeed;
use Tests\TestCase;

/**
 * catalog:sync with partial or malformed feeds (audit #8).
 *
 * The count guard (config catalog.min_feed_ratio, default 0.5) refuses a feed
 * with no valid rows, or with fewer valid rows than ratio x products currently
 * in the feed, and changes nothing.
 */
class CatalogSyncSafetyTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array<string, mixed>>|mixed */
    private mixed $products;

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

        $this->products = CatalogFeed::products();
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'category.json')) {
                return Http::response(CatalogFeed::categories());
            }

            return Http::response($this->products);
        });

        $this->artisan('catalog:sync')->assertSuccessful();
        $this->assertSame(12, Product::query()->where('in_feed', true)->count());
    }

    public function test_all_malformed_rows_are_refused_and_catalog_is_untouched(): void
    {
        $this->products = [
            ['id' => '101', 'product' => 'no product_id key'],
            'not-an-object',
            42,
            ['product_code' => 'X'],
        ];

        $this->artisan('catalog:sync')->assertFailed();

        $this->assertSame(12, Product::query()->count(), 'Products are never deleted.');
        $this->assertSame(12, Product::query()->where('in_feed', true)->count());
        $this->getJson('/api/products')->assertOk()->assertJsonPath('total', 12);
    }

    public function test_drastically_shrunken_feed_is_refused(): void
    {
        $this->products = [CatalogFeed::products()[0]];

        $this->artisan('catalog:sync')->assertFailed();

        $this->assertSame(12, Product::query()->where('in_feed', true)->count());
    }

    public function test_guard_accepts_a_feed_at_exactly_the_ratio(): void
    {
        // 6 of 12 = 0.5 => allowed with the default ratio.
        $this->products = array_slice(CatalogFeed::products(), 0, 6);

        $this->artisan('catalog:sync')->assertSuccessful();

        $this->assertSame(6, Product::query()->where('in_feed', true)->count());
    }

    public function test_guard_refuses_just_below_the_ratio(): void
    {
        // 5 of 12 < 0.5
        $this->products = array_slice(CatalogFeed::products(), 0, 5);

        $this->artisan('catalog:sync')->assertFailed();

        $this->assertSame(12, Product::query()->where('in_feed', true)->count());
    }

    public function test_guard_ratio_is_configurable(): void
    {
        config(['catalog.min_feed_ratio' => 0.9]);
        $this->products = array_slice(CatalogFeed::products(), 0, 10); // 10/12 = 0.83
        $this->artisan('catalog:sync')->assertFailed();
        $this->assertSame(12, Product::query()->where('in_feed', true)->count());

        config(['catalog.min_feed_ratio' => 0]);
        $this->products = [CatalogFeed::products()[0]];
        $this->artisan('catalog:sync')->assertSuccessful();
        $this->assertSame(1, Product::query()->where('in_feed', true)->count());
    }

    public function test_ratio_zero_still_refuses_a_feed_without_valid_rows(): void
    {
        config(['catalog.min_feed_ratio' => 0]);
        $this->products = [['product' => 'missing id']];

        $this->artisan('catalog:sync')->assertFailed();

        $this->assertSame(12, Product::query()->where('in_feed', true)->count());
    }

    public function test_first_sync_into_an_empty_catalog_is_not_blocked(): void
    {
        Product::query()->delete();
        $this->products = [CatalogFeed::products()[0]];

        $this->artisan('catalog:sync')->assertSuccessful();

        $this->assertSame(1, Product::query()->where('in_feed', true)->count());
    }

    public function test_some_malformed_rows_are_skipped_and_valid_rows_are_kept(): void
    {
        $this->products = array_merge(CatalogFeed::products(), [
            ['product' => 'missing id'],
            'garbage',
        ]);

        $this->artisan('catalog:sync')->assertSuccessful();

        $this->assertSame(12, Product::query()->where('in_feed', true)->count());
        $this->assertSame(12, Product::query()->count());
    }

    public function test_empty_product_list_fails_and_leaves_catalog_untouched(): void
    {
        $this->products = [];

        $this->artisan('catalog:sync')->assertFailed();

        $this->assertSame(12, Product::query()->where('in_feed', true)->count());
    }

    public function test_non_list_json_fails_and_leaves_catalog_untouched(): void
    {
        $this->products = ['product_id' => '101'];

        $this->artisan('catalog:sync')->assertFailed();

        $this->assertSame(12, Product::query()->where('in_feed', true)->count());
    }

    public function test_admin_flags_survive_products_returning_to_feed(): void
    {
        config(['catalog.min_feed_ratio' => 0]);
        Product::query()->whereKey(101)->update(['is_hidden' => true, 'is_featured' => true]);
        $this->products = [CatalogFeed::products()[1]];
        $this->artisan('catalog:sync')->assertSuccessful();
        $this->assertFalse((bool) Product::query()->find(101)->in_feed);

        $this->products = CatalogFeed::products();
        $this->artisan('catalog:sync')->assertSuccessful();

        $product = Product::query()->find(101);
        $this->assertTrue((bool) $product->in_feed);
        $this->assertTrue((bool) $product->is_hidden);
        $this->assertTrue((bool) $product->is_featured);
    }
}
