<?php

namespace Tests\Feature\Contract;

use App\Models\Product;
use App\Models\Setting;

/**
 * Contract for the public, unauthenticated catalog + settings endpoints:
 * GET /api/categories, /api/brands, /api/products, /api/products/{id}, /api/settings.
 */
class PublicCatalogContractTest extends ContractTestCase
{
    public function test_categories_exact_payload(): void
    {
        $this->syncFeed();

        // Only categories with visible products are listed; nav_order from
        // config('catalog.nav_featured_ids'); ids are strings.
        $this->getJson('/api/categories')
            ->assertOk()
            ->assertExactJson([
                ['id' => '32', 'parent_id' => null, 'name' => 'ვიდეო მეთვალყურეობა', 'nav_order' => 1, 'product_count' => 5],
                ['id' => '77', 'parent_id' => null, 'name' => 'სახანძრო სისტემები', 'nav_order' => 2, 'product_count' => 2],
                ['id' => '66', 'parent_id' => null, 'name' => 'დაშვების სისტემები', 'nav_order' => 3, 'product_count' => 1],
                ['id' => '61', 'parent_id' => null, 'name' => 'დაცვითი სიგნალიზაცია', 'nav_order' => 4, 'product_count' => 1],
                ['id' => '155', 'parent_id' => null, 'name' => 'AJAX', 'nav_order' => 5, 'product_count' => 1],
                ['id' => '36', 'parent_id' => '33', 'name' => 'IP კამერები', 'nav_order' => null, 'product_count' => 3],
                ['id' => '33', 'parent_id' => '32', 'name' => 'კამერები', 'nav_order' => null, 'product_count' => 4],
                ['id' => '888', 'parent_id' => '777', 'name' => 'ორფანი', 'nav_order' => null, 'product_count' => 1],
            ]);
    }

    public function test_categories_is_empty_list_without_data(): void
    {
        $this->getJson('/api/categories')->assertOk()->assertExactJson([]);
    }

    public function test_brands_exact_payload(): void
    {
        $this->syncFeed();

        $this->getJson('/api/brands')
            ->assertOk()
            ->assertExactJson([
                ['name' => 'Hikvision', 'count' => 4],
                ['name' => 'AJAX', 'count' => 1],
                ['name' => 'Bosch', 'count' => 1],
                ['name' => 'Dahua', 'count' => 1],
                ['name' => 'Honeywell', 'count' => 1],
                ['name' => 'Paradox', 'count' => 1],
                ['name' => 'Unipos', 'count' => 1],
                ['name' => 'Yli Electronics', 'count' => 1],
            ]);
    }

    public function test_products_list_exact_payload_and_pagination_envelope(): void
    {
        $this->syncFeed();

        $this->getJson('/api/products?per_page=3&sort=priceAsc')
            ->assertOk()
            ->assertExactJson([
                'products' => [
                    $this->listItem('110', 'BTN-110', '888', 'Orphan button', 'Short', 16, '*', 'Yli Electronics'),
                    $this->listItem('106', 'MISC-106', '555', 'Missing category item', 'Short', 50, '****', 'Hikvision'),
                    $this->listItem('112', 'CAM-112', '36', 'HTML camera', 'Short safe', 75, '**', 'Honeywell'),
                ],
                'total' => 12,
                'page' => 1,
                'per_page' => 3,
            ]);
    }

    public function test_products_list_item_with_brand_promotion_has_extra_keys(): void
    {
        $this->syncFeed();
        $this->makeBrandPromotion();

        $item = collect($this->getJson('/api/products?brand=AJAX')->assertOk()->json('products'))->first();

        $this->assertSame([
            'id' => '108',
            'product_code' => 'AJAX-108',
            'category_id' => '155',
            'name' => 'Ajax hub',
            'short_description' => 'Short',
            'price' => 76.5,
            'price_on_request' => false,
            'in_stock' => true,
            'stock_level' => '***',
            'brand' => 'AJAX',
            'images' => ['https://shop.neotech.ge/images/108-a.png'],
            'original_price' => 90,
            'discount_percent' => 15,
            'promotion_ends_at' => '2026-03-18T12:00:00.000000Z',
        ], $item);
    }

    public function test_products_list_per_page_is_clamped_and_page_floor_is_one(): void
    {
        $this->syncFeed();

        $this->getJson('/api/products?per_page=1000&page=0')
            ->assertOk()
            ->assertJsonPath('per_page', 60)
            ->assertJsonPath('page', 1)
            ->assertJsonPath('total', 12);
        $this->getJson('/api/products?per_page=0')->assertOk()->assertJsonPath('per_page', 1);
        $this->getJson('/api/products')->assertOk()->assertJsonPath('per_page', 24);
    }

    public function test_product_detail_exact_payload_with_promotion(): void
    {
        $this->syncFeed();
        $this->makeBrandPromotion();

        $this->getJson('/api/products/108')
            ->assertOk()
            ->assertExactJson([
                'id' => '108',
                'product_code' => 'AJAX-108',
                'category_id' => '155',
                'name' => 'Ajax hub',
                'short_description' => 'Short',
                'price' => 76.5,
                'price_on_request' => false,
                'in_stock' => true,
                'stock_level' => '***',
                'brand' => 'AJAX',
                'images' => [
                    'https://shop.neotech.ge/images/108-a.png',
                    'https://shop.neotech.ge/images/108-b.png',
                ],
                'original_price' => 90,
                'discount_percent' => 15,
                'promotion_ends_at' => '2026-03-18T12:00:00.000000Z',
                'description' => '<p>Full</p>',
                'features' => ['ბრენდი' => 'AJAX'],
            ]);
    }

    public function test_product_detail_sanitizes_html_and_has_no_promo_keys_without_promotion(): void
    {
        $this->syncFeed();

        $this->getJson('/api/products/112')
            ->assertOk()
            ->assertExactJson([
                'id' => '112',
                'product_code' => 'CAM-112',
                'category_id' => '36',
                'name' => 'HTML camera',
                'short_description' => 'Short safe',
                'price' => 75,
                'price_on_request' => false,
                'in_stock' => true,
                'stock_level' => '**',
                'brand' => 'Honeywell',
                'images' => [
                    'https://shop.neotech.ge/images/112-a.png',
                    'https://shop.neotech.ge/images/112-b.png',
                ],
                'description' => '<p>Hello</p><a href="https://example.com">link</a>',
                'features' => ['ბრენდი' => 'Honeywell'],
            ]);
    }

    public function test_product_detail_features_is_json_object_even_when_empty(): void
    {
        $this->syncFeed();

        // Product 105 has a non-dict "features" value in the feed.
        $raw = $this->getJson('/api/products/105')->assertOk()->getContent();
        $this->assertStringContainsString('"features":{}', $raw);
    }

    public function test_product_detail_404_shapes(): void
    {
        $this->syncFeed();
        Product::query()->whereKey(101)->update(['is_hidden' => true]);
        Product::query()->whereKey(102)->update(['in_feed' => false]);

        foreach ([101, 102, 999999] as $id) {
            $this->getJson('/api/products/'.$id)
                ->assertNotFound()
                ->assertExactJson(['message' => 'Not found']);
        }

        // Non-numeric ids do not match the route at all.
        $this->getJson('/api/products/abc')->assertNotFound();
    }

    public function test_public_settings_exact_payload_defaults(): void
    {
        $this->getJson('/api/settings')
            ->assertOk()
            ->assertExactJson([
                'store_name' => '',
                'contact_email' => '',
                'phone' => '',
                'address' => '',
                'delivery_note' => '',
                'logo_url' => '',
                'favicon_url' => '',
            ]);
    }

    public function test_public_settings_returns_every_stored_key_except_carousel(): void
    {
        // Current behaviour (audit #31): every key in the settings table is
        // public except carousel_images. If an allow-list lands, change this.
        Setting::set('store_name', 'SENTRA');
        Setting::set('carousel_images', '["a.png"]');
        Setting::set('some_internal_key', 'x');

        $this->getJson('/api/settings')
            ->assertOk()
            ->assertExactJson([
                'store_name' => 'SENTRA',
                'contact_email' => '',
                'phone' => '',
                'address' => '',
                'delivery_note' => '',
                'logo_url' => '',
                'favicon_url' => '',
                'some_internal_key' => 'x',
            ]);
    }

    private function listItem(
        string $id,
        string $code,
        string $categoryId,
        string $name,
        string $short,
        float|int $price,
        string $stock,
        string $brand,
    ): array {
        return [
            'id' => $id,
            'product_code' => $code,
            'category_id' => $categoryId,
            'name' => $name,
            'short_description' => $short,
            'price' => $price,
            'price_on_request' => false,
            'in_stock' => true,
            'stock_level' => $stock,
            'brand' => $brand,
            'images' => ['https://shop.neotech.ge/images/'.$id.'-a.png'],
        ];
    }
}
