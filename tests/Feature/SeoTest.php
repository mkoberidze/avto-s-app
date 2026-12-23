<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Setting;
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

        $this->assertStringContainsString('<title>IP camera A | Hikvision | SENTRA</title>', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/products/101-ip-camera-a').'">', $html);
        $this->assertStringContainsString('<meta name="robots" content="index, follow', $html);
        $this->assertStringContainsString('<meta name="description" content="IP camera A, Hikvision. კოდი CAM-101. ფასი 100.00 ₾, მარაგშია. Short">', $html);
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

        $this->assertSame('IP კამერები', $product['category']);
        $this->assertNotContains('ბრენდი', array_column($product['additionalProperty'] ?? [], 'name'));

        $crumbs = $this->jsonLd($html, 'BreadcrumbList')['itemListElement'];
        $this->assertSame(['მთავარი', 'პროდუქცია', 'ვიდეო მეთვალყურეობა', 'კამერები', 'IP კამერები', 'IP camera A'], array_column($crumbs, 'name'));

        // The snapshot links the brand page and the category, and has the spec table.
        $this->assertStringContainsString('<a href="/brands/hikvision">Hikvision</a>', $html);
        $this->assertStringContainsString('<a href="/products/category/36-ip-kamerebi">IP კამერები</a>', $html);
        $this->assertStringContainsString('<h2>მახასიათებლები</h2>', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
    }

    public function test_messy_feed_names_are_cleaned_and_unknown_brands_are_left_out(): void
    {
        Product::query()->whereKey(101)->update(['name_ka' => 'კამერა,IP,Hikvision,DS-2CD2043G2-I,6mm,', 'brand' => 'Hikvision']);
        Product::query()->whereKey(102)->update(['brand' => 'NO_Name']);

        $html = $this->get('/products/101-kamera-ip-hikvision-ds-2cd2043g2-i-6mm')->assertOk()->getContent();
        $this->assertStringContainsString('<title>კამერა, IP, Hikvision, DS-2CD2043G2-I, 6mm | SENTRA</title>', $html);

        $html = $this->get('/products/102-ip-camera-b')->assertOk()->getContent();
        $this->assertStringContainsString('<title>IP camera B | SENTRA</title>', $html);
        $this->assertArrayNotHasKey('brand', $this->jsonLd($html, 'Product'));
        $this->get('/brands/no-name')->assertNotFound();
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

        $this->assertStringContainsString('<title>IP კამერები — ვიდეოკამერები და CCTV | SENTRA</title>', $html);
        // A subcategory gets its own description (count and brands), not its topic's paragraph.
        $this->assertStringContainsString('<meta name="description" content="IP კამერები: 3 პროდუქტი ფასებით — Hikvision, Honeywell.', $html);
        $this->assertStringContainsString('href="/brands/hikvision"', $html);
        $this->assertStringContainsString('href="/products/101-ip-camera-a"', $html);
        $this->assertStringContainsString('"category_intros":{', $html);

        $this->get('/products/category/36')->assertStatus(301)->assertRedirect('/products/category/36-ip-kamerebi');
    }

    public function test_unknown_and_empty_categories_are_404s(): void
    {
        $this->get('/products/category/123456')->assertNotFound();
        $this->get('/products/category/999-tsarieli-poteli')->assertNotFound();
    }

    public function test_home_has_organization_and_search_box_json_ld(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        // No address in the settings: an Organization, never a Store with an empty address.
        $this->assertArrayNotHasKey('address', $this->jsonLd($html, 'Organization'));
        $this->assertStringNotContainsString('"@type":"Store"', $html);
        $this->assertStringContainsString('href="/brands/hikvision"', $html);
        $this->assertStringEndsWith('/products?q={search_term_string}', $this->jsonLd($html, 'WebSite')['potentialAction']['target']['urlTemplate']);
        $this->assertStringContainsString('<title>'.e(config('seo.home_title')).'</title>', $html);

        Setting::set('address', 'ვაჟა-ფშაველას გამზ. 1');
        Cache::flush();
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertSame('ვაჟა-ფშაველას გამზ. 1', $this->jsonLd($html, 'Store')['address']['streetAddress']);
    }

    public function test_brand_pages(): void
    {
        $html = $this->get('/brands/hikvision')->assertOk()->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/brands/hikvision').'">', $html);
        $this->assertStringContainsString('<meta name="robots" content="index, follow', $html);
        $this->assertStringContainsString('<h1 class="section-title mt-4">Hikvision</h1>', $html);
        $this->assertStringContainsString('Hikvision SENTRA-ზე: 4 პროდუქტი', $html);
        $this->assertStringContainsString('href="/products/101-ip-camera-a"', $html);
        $this->assertSame(['მთავარი', 'ბრენდები', 'Hikvision'], array_column($this->jsonLd($html, 'BreadcrumbList')['itemListElement'], 'name'));

        $this->get('/brands/HikVision')->assertStatus(301)->assertRedirect('/brands/hikvision');
        $this->get('/brands/no-such-brand')->assertNotFound();

        $index = $this->get('/brands')->assertOk()->getContent();
        $this->assertStringContainsString('<a href="/brands/yli-electronics">Yli Electronics (1)</a>', $index);
        $this->get('/brands/hikvision?sort=priceAsc')->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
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
        // Filter and sort variants are not indexed either; their canonical is the clean URL.
        foreach (['/products?brand[]=AJAX', '/products?sort=priceAsc', '/products/category/36-ip-kamerebi?in_stock=1'] as $path) {
            $this->get($path)->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
        }
        $this->get('/products/category/36-ip-kamerebi?min_price=10')->assertSee('<link rel="canonical" href="'.url('/products/category/36-ip-kamerebi').'">', false);
        // Tracking parameters do not change indexing.
        $this->get('/products?utm_source=fb')->assertOk()->assertSee('content="index, follow', false);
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

        $brands = $this->get('/sitemaps/brands.xml')->assertOk()->getContent();
        $this->assertStringContainsString('<loc>'.url('/brands/hikvision').'</loc>', $brands);
        $this->assertStringContainsString('<loc>'.url('sitemaps/brands.xml').'</loc>', $index);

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
