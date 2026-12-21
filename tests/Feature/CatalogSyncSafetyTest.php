<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\CatalogFeed;
use Tests\TestCase;

/**
 * Documents what catalog:sync does today with partial or malformed feeds (audit #8).
 *
 * Several tests here pin UNSAFE current behaviour on purpose. When the planned
 * "minimum count / ratio guard" lands, the tests marked GUARD-PENDING must be
 * flipped to expect a failed run that leaves the catalog untouched.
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

    /**
     * GUARD-PENDING: today a feed whose rows are ALL malformed (no product_id)
     * "succeeds" and marks every product in_feed=false, emptying the storefront.
     * When the count guard lands this must become:
     *   $this->artisan('catalog:sync')->assertFailed();
     *   $this->assertSame(12, Product::query()->where('in_feed', true)->count());
     */
    public function test_all_malformed_rows_currently_hide_the_whole_catalog(): void
    {
        $this->products = [
            ['id' => '101', 'product' => 'no product_id key'],
            'not-an-object',
            42,
            ['product_code' => 'X'],
        ];

        $this->artisan('catalog:sync')->assertSuccessful();

        $this->assertSame(12, Product::query()->count(), 'Products are never deleted.');
        $this->assertSame(0, Product::query()->where('in_feed', true)->count());
        $this->getJson('/api/products')->assertOk()->assertJsonPath('total', 0);
    }

    /**
     * GUARD-PENDING: a feed that suddenly shrinks to a single product is accepted
     * and hides the other 11. A ratio guard should reject this.
     */
    public function test_drastically_shrunken_feed_currently_hides_missing_products(): void
    {
        $this->products = [CatalogFeed::products()[0]];

        $this->artisan('catalog:sync')->assertSuccessful();

        $this->assertSame(1, Product::query()->where('in_feed', true)->count());
        $this->assertTrue((bool) Product::query()->find(101)->in_feed);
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
