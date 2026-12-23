<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\CatalogFeed;
use Tests\TestCase;

/**
 * Server-rendered SEO for the SPA shell: head tags, JSON-LD, status codes,
 * canonical redirects, sitemaps and topic-aware search.
 */
class SeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        // Same in-memory database as the other feature tests (phpunit.xml names a file that does not exist).
        putenv('DB_CONNECTION=sqlite');
        putenv('DB_DATABASE=:memory:');
        $_ENV['DB_CONNECTION'] = $_SERVER['DB_CONNECTION'] = 'sqlite';
        $_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = ':memory:';

        parent::setUp();

        config([
            'catalog.products_url' => CatalogFeed::productsUrl(),
            'catalog.categories_url' => CatalogFeed::categoriesUrl(),
        ]);
        Http::fake([
            CatalogFeed::categoriesUrl() => Http::response(CatalogFeed::categories()),
            CatalogFeed::productsUrl() => Http::response(CatalogFeed::products()),
        ]);
        $this->artisan('catalog:sync')->assertSuccessful();
        Cache::flush();
    }

    public function test_product_page_has_head_tags_json_ld_and_snapshot(): void
    {
        $html = $this->get('/products/101-ip-camera-a')->assertOk()->getContent();

        $this->assertStringContainsString('<title>IP camera A | ვიდეოკამერები / Security cameras | SENTRA</title>', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/products/101-ip-camera-a').'">', $html);
        $this->assertStringContainsString('<meta name="robots" content="index, follow', $html);
        $this->assertStringContainsString('<meta name="description" content="IP camera A, Hikvision, კოდი CAM-101. ფასი 100.00 ₾.', $html);
        $this->assertStringContainsString('<h1 class="section-title">IP camera A</h1>', $html);

        // Link previews (Facebook, WhatsApp, Messenger) show the product, not the store slogan.
        $this->assertStringContainsString('<meta property="og:type" content="product">', $html);
        $this->assertStringContainsString('<meta property="og:title" content="IP camera A | ', $html);
        $this->assertStringContainsString('<meta property="og:description" content="IP camera A, Hikvision', $html);
        $this->assertStringContainsString('<meta name="twitter:description" content="IP camera A, Hikvision', $html);
        $this->assertMatchesRegularExpression('#<meta property="og:image" content="https?://[^"]+">#', $html);
        $this->assertStringNotContainsString('content="'.e(config('seo.home_description')).'"', $html);
        $this->assertStringNotContainsString('"@type":"Store"', $html);

        $product = $this->jsonLd($html, 'Product');
        $this->assertSame('CAM-101', $product['sku']);
        $this->assertSame(['@type' => 'Brand', 'name' => 'Hikvision'], $product['brand']);
        $this->assertSame('GEL', $product['offers']['priceCurrency']);
        $this->assertSame('100.00', $product['offers']['price']);
        $this->assertSame('https://schema.org/InStock', $product['offers']['availability']);

        $crumbs = $this->jsonLd($html, 'BreadcrumbList')['itemListElement'];
        $this->assertSame(['მთავარი', 'პროდუქცია', 'ვიდეო მეთვალყურეობა', 'კამერები', 'IP კამერები', 'IP camera A'], array_column($crumbs, 'name'));
    }

    public function test_product_urls_without_the_canonical_slug_redirect_permanently(): void
    {
        $this->get('/products/101')->assertStatus(301)->assertRedirect('/products/101-ip-camera-a');
        $this->get('/products/101-old-name?ref=ads')->assertStatus(301)->assertRedirect('/products/101-ip-camera-a?ref=ads');
    }

    public function test_missing_hidden_and_malformed_products_are_real_404s(): void
    {
        Product::query()->whereKey(102)->update(['is_hidden' => true]);

        foreach (['/products/999999', '/products/102-ip-camera-b', '/products/abc', '/products/101abc'] as $path) {
            $this->get($path)->assertNotFound()->assertSee('<meta name="robots" content="noindex, follow">', false);
        }
    }

    public function test_category_page_uses_the_topic_copy_and_lists_products(): void
    {
        $html = $this->get('/products/category/36-ip-kamerebi')->assertOk()->getContent();

        $this->assertStringContainsString('<title>IP კამერები | ვიდეოკამერები / Security cameras | SENTRA</title>', $html);
        $this->assertStringContainsString(e(config('seo.topics.cameras.intro')), $html);
        $this->assertStringContainsString('href="/products/101-ip-camera-a"', $html);
        $this->assertStringContainsString('"category_intros":{', $html);

        $this->get('/products/category/36')->assertStatus(301)->assertRedirect('/products/category/36-ip-kamerebi');
    }

    public function test_unknown_and_empty_categories_are_404s(): void
    {
        $this->get('/products/category/123456')->assertNotFound();
        $this->get('/products/category/999-tsarieli-poteli')->assertNotFound();
    }

    public function test_home_has_store_and_search_box_json_ld(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame('GE', $this->jsonLd($html, 'Store')['address']['addressCountry']);
        $this->assertStringEndsWith('/products?q={search_term_string}', $this->jsonLd($html, 'WebSite')['potentialAction']['target']['urlTemplate']);
        $this->assertStringContainsString('<title>'.e(config('seo.home_title')).'</title>', $html);
    }

    public function test_status_codes_for_other_paths(): void
    {
        $this->get('/no/such/page')->assertNotFound();
        $this->get('/not-a-promo-code')->assertNotFound();
        $this->get('/build/assets/old-chunk.js')->assertNotFound();
        $this->get('/services')->assertStatus(301)->assertRedirect('/');
        $this->get('/about')->assertOk()->assertSee('<link rel="canonical" href="'.url('/about').'">', false);

        foreach (['/cart', '/checkout', '/login', '/account', '/admin', '/admin/orders/5'] as $path) {
            $this->get($path)->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
        }
    }

    public function test_catalog_search_pages_are_not_indexed(): void
    {
        $this->get('/products')->assertOk()->assertSee('content="index, follow', false);
        $this->get('/products?q=camera')->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
    }

    public function test_sitemaps_list_visible_products_and_categories(): void
    {
        Product::query()->whereKey(102)->update(['is_hidden' => true]);

        $index = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
        $this->assertStringContainsString('<loc>'.url('sitemaps/products.xml').'</loc>', $index);

        $products = $this->get('/sitemaps/products.xml')->assertOk()->getContent();
        $this->assertStringContainsString('<loc>'.url('/products/101-ip-camera-a').'</loc>', $products);
        $this->assertStringNotContainsString('/products/102-', $products);
        $this->assertStringContainsString('xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"', $products);

        $categories = $this->get('/sitemaps/categories.xml')->assertOk()->getContent();
        $this->assertStringContainsString('<loc>'.url('/products/category/36-ip-kamerebi').'</loc>', $categories);
        $this->assertStringNotContainsString('/products/category/999', $categories);

        $this->get('/sitemaps/other.xml')->assertNotFound();
    }

    public function test_search_finds_a_topic_by_its_english_or_latin_name(): void
    {
        // "Access reader" (category 66) matches neither word, but 66 is the access-control topic.
        $this->assertSame(['105'], $this->searchIds('turnstile'));
        // Alarm topic: categories 61 and 155.
        $this->assertEqualsCanonicalizing(['108', '111'], $this->searchIds('signalizacia'));
        // Plain text search still works and is not widened.
        $this->assertSame(['104'], $this->searchIds('Fire panel'));
    }

    /**
     * @return list<string>
     */
    private function searchIds(string $query): array
    {
        return array_column($this->getJson('/api/products?q='.urlencode($query))->assertOk()->json('products'), 'id');
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonLd(string $html, string $type): array
    {
        preg_match_all('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $matches);
        foreach ($matches[1] as $json) {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            if (($data['@type'] ?? null) === $type) {
                return $data;
            }
        }
        $this->fail("No {$type} JSON-LD in the page.");
    }
}
