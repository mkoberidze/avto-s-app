<?php

namespace Tests\Feature\Contract;

use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\CatalogFeed;

/**
 * Success and error shapes for every /api/admin route.
 */
class AdminContractTest extends ContractTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->syncFeed();
    }

    private function seedOrder(): int
    {
        $this->actingAsUser();
        $this->makeBrandPromotion();
        $id = $this->placeOrder(['expected_total' => '276.50'])['id'];
        $this->app['auth']->forgetGuards();
        $this->actingAsAdmin();

        return $id;
    }

    private function adminListOrder(array $overrides = []): array
    {
        return array_merge([
            'id' => 1,
            'number' => 'SO-00001',
            'status' => 'new',
            'customer_name' => 'Nika',
            'phone' => '+995555000002',
            'address' => 'Tbilisi, Rustaveli 1',
            'total' => 276.5,
            'promo_code' => null,
            'promo_discount' => 0,
            'item_count' => 2,
            'created_at' => self::FROZEN_ISO,
        ], $overrides);
    }

    private function adminOrderDetail(array $overrides = []): array
    {
        return array_merge($this->adminListOrder(), [
            'comment' => 'Call first',
            'attachment_url' => null,
            'admin_note' => null,
            'updated_at' => self::FROZEN_ISO,
            'user' => ['id' => 1, 'phone' => '+995555000002', 'name' => 'Nika'],
            'items' => [
                [
                    'product_id' => 101, 'product_code' => 'CAM-101', 'name' => 'IP camera A',
                    'price' => 100, 'quantity' => 2, 'promo_discount' => 0, 'line_total' => 200, 'product_exists' => true,
                ],
                [
                    'product_id' => 108, 'product_code' => 'AJAX-108', 'name' => 'Ajax hub',
                    'price' => 76.5, 'quantity' => 1, 'promo_discount' => 0, 'line_total' => 76.5, 'product_exists' => true,
                ],
            ],
        ], $overrides);
    }

    // ---------------------------------------------------------------- orders

    public function test_orders_index_exact_payload(): void
    {
        $this->seedOrder();

        $this->getJson('/api/admin/orders')
            ->assertOk()
            ->assertExactJson([
                'orders' => [$this->adminListOrder()],
                'total' => 1,
                'page' => 1,
                'per_page' => 25,
                'counts' => ['new' => 1, 'under_review' => 0, 'in_progress' => 0, 'completed' => 0],
            ]);
    }

    public function test_orders_index_invalid_status_422_shape(): void
    {
        $this->seedOrder();

        $this->getJson('/api/admin/orders?status=bogus')
            ->assertStatus(422)
            ->assertExactJson(['message' => 'The given data was invalid.', 'errors' => ['status' => ['invalid']]]);
    }

    public function test_order_show_exact_payload_and_404(): void
    {
        $id = $this->seedOrder();

        $this->getJson('/api/admin/orders/'.$id)->assertOk()->assertExactJson($this->adminOrderDetail());
        $this->getJson('/api/admin/orders/999')->assertNotFound()->assertExactJson(['message' => 'Not found']);
    }

    public function test_order_detail_marks_deleted_products(): void
    {
        $id = $this->seedOrder();
        Product::query()->whereKey(108)->delete();

        $this->getJson('/api/admin/orders/'.$id)
            ->assertOk()
            ->assertJsonPath('items.0.product_exists', true)
            ->assertJsonPath('items.1.product_exists', false);
    }

    public function test_order_update_exact_payload_and_error_shapes(): void
    {
        $id = $this->seedOrder();
        $this->travel(5)->minutes();

        $this->patchJson('/api/admin/orders/'.$id, ['status' => 'completed', 'admin_note' => 'Paid in cash'])
            ->assertOk()
            ->assertExactJson($this->adminOrderDetail([
                'status' => 'completed',
                'admin_note' => 'Paid in cash',
                'updated_at' => '2026-03-10T12:05:00.000000Z',
            ]));

        // Blank note is stored as null.
        $this->patchJson('/api/admin/orders/'.$id, ['admin_note' => '   '])->assertOk()->assertJsonPath('admin_note', null);

        $this->patchJson('/api/admin/orders/'.$id, [])
            ->assertStatus(422)
            ->assertExactJson([
                'message' => 'The given data was invalid.',
                'errors' => ['status' => ['At least one of status or admin_note is required.']],
            ]);
        $this->assertValidationShape($this->patchJson('/api/admin/orders/'.$id, ['status' => 'cancelled']), ['status']);
        $this->patchJson('/api/admin/orders/999', ['status' => 'completed'])->assertNotFound()->assertExactJson(['message' => 'Not found']);
    }

    public function test_order_attachment_admin_download_and_404(): void
    {
        $this->actingAsUser();
        $id = $this->placeOrder([
            'attachment' => UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\n%test\n"),
        ])['id'];
        $plainId = $this->placeOrder()['id'];
        $this->app['auth']->forgetGuards();
        $this->actingAsAdmin();

        $this->getJson('/api/admin/orders/'.$id)
            ->assertOk()
            ->assertJsonPath('attachment_url', url('/api/admin/orders/'.$id.'/attachment'));
        $this->get('/api/admin/orders/'.$id.'/attachment')->assertOk()->assertDownload('plan.pdf');

        $this->getJson('/api/admin/orders/'.$plainId.'/attachment')->assertNotFound()->assertExactJson(['message' => 'Not found']);
        $this->getJson('/api/admin/orders/999/attachment')->assertNotFound()->assertExactJson(['message' => 'Not found']);
    }

    public function test_dashboard_shape(): void
    {
        $this->seedOrder();

        $response = $this->getJson('/api/admin/dashboard')->assertOk();
        $json = $response->json();

        $this->assertSame(
            ['orders_total', 'orders_by_status', 'completed_revenue', 'orders_last_30_days', 'recent_orders', 'products', 'last_sync_at'],
            array_keys($json)
        );
        $this->assertSame(1, $json['orders_total']);
        $this->assertSame(['new' => 1, 'under_review' => 0, 'in_progress' => 0, 'completed' => 0], $json['orders_by_status']);
        $this->assertEquals(0, $json['completed_revenue']);
        $this->assertCount(30, $json['orders_last_30_days']);
        $this->assertSame(['date' => '2026-02-09', 'count' => 0], $json['orders_last_30_days'][0]);
        $this->assertSame(['date' => '2026-03-10', 'count' => 1], $json['orders_last_30_days'][29]);
        $this->assertEquals([$this->adminListOrder()], $json['recent_orders']);
        $this->assertSame(['visible' => 12, 'hidden' => 0, 'gone' => 0], $json['products']);
        $this->assertSame(self::FROZEN_ISO, $json['last_sync_at']);
    }

    public function test_dashboard_on_empty_database(): void
    {
        Product::query()->delete();
        $this->actingAsAdmin();

        $this->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('orders_total', 0)
            ->assertJsonPath('recent_orders', [])
            ->assertJsonPath('last_sync_at', null);
    }

    // -------------------------------------------------------------- products

    public function test_products_index_exact_payload(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/admin/products?per_page=2')
            ->assertOk()
            ->assertExactJson([
                'products' => [
                    [
                        'id' => '112', 'product_code' => 'CAM-112', 'name_ka' => 'HTML camera', 'brand' => 'Honeywell',
                        'category_id' => '36', 'price' => 75, 'in_stock' => true, 'stock_level' => '**',
                        'in_feed' => true, 'is_hidden' => false, 'is_featured' => false,
                        'image' => 'https://shop.neotech.ge/images/112-a.png',
                    ],
                    [
                        'id' => '111', 'product_code' => 'ALM-111', 'name_ka' => 'Alarm expander', 'brand' => 'Paradox',
                        'category_id' => '61', 'price' => 220, 'in_stock' => true, 'stock_level' => '**',
                        'in_feed' => true, 'is_hidden' => false, 'is_featured' => false,
                        'image' => 'https://shop.neotech.ge/images/111-a.png',
                    ],
                ],
                'total' => 12,
                'page' => 1,
                'per_page' => 2,
            ]);
    }

    private function adminProduct108(array $overrides = []): array
    {
        return array_merge([
            'id' => '108', 'product_code' => 'AJAX-108', 'name_ka' => 'Ajax hub', 'brand' => 'AJAX',
            'category_id' => '155', 'price' => 90, 'in_stock' => true, 'stock_level' => '***',
            'in_feed' => true, 'is_hidden' => false, 'is_featured' => false,
            'image' => 'https://shop.neotech.ge/images/108-a.png',
            'short_description_ka' => '<p>Short</p>',
            'description_ka' => '<p>Full</p>',
            'features' => ['ბრენდი' => 'AJAX'],
            'images' => [
                'https://shop.neotech.ge/images/108-a.png',
                'https://shop.neotech.ge/images/108-b.png',
            ],
        ], $overrides);
    }

    public function test_product_show_and_update_exact_payload(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/admin/products/108')->assertOk()->assertExactJson($this->adminProduct108());

        $this->putJson('/api/admin/products/108', ['is_hidden' => true, 'is_featured' => true])
            ->assertOk()
            ->assertExactJson($this->adminProduct108(['is_hidden' => true, 'is_featured' => true]));
    }

    public function test_product_update_error_shapes(): void
    {
        $this->actingAsAdmin();

        $this->putJson('/api/admin/products/108', ['price' => 1, 'is_hidden' => true])
            ->assertStatus(422)
            ->assertExactJson(['message' => 'Only is_hidden and is_featured can be updated.', 'fields' => ['price']]);
        $this->assertValidationShape($this->putJson('/api/admin/products/108', ['is_hidden' => 'maybe']), ['is_hidden']);
        $this->putJson('/api/admin/products/999999', ['is_hidden' => true])->assertNotFound()->assertExactJson(['message' => 'Not found']);
        $this->getJson('/api/admin/products/999999')->assertNotFound()->assertExactJson(['message' => 'Not found']);
    }

    // ------------------------------------------------------------ categories

    public function test_categories_index_exact_payload(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/admin/categories')
            ->assertOk()
            ->assertExactJson([
                ['id' => '32', 'parent_id' => null, 'name_ka' => 'ვიდეო მეთვალყურეობა', 'nav_order' => 1, 'is_hidden' => false, 'product_count' => 5],
                ['id' => '77', 'parent_id' => null, 'name_ka' => 'სახანძრო სისტემები', 'nav_order' => 2, 'is_hidden' => false, 'product_count' => 2],
                ['id' => '66', 'parent_id' => null, 'name_ka' => 'დაშვების სისტემები', 'nav_order' => 3, 'is_hidden' => false, 'product_count' => 1],
                ['id' => '61', 'parent_id' => null, 'name_ka' => 'დაცვითი სიგნალიზაცია', 'nav_order' => 4, 'is_hidden' => false, 'product_count' => 1],
                ['id' => '155', 'parent_id' => null, 'name_ka' => 'AJAX', 'nav_order' => 5, 'is_hidden' => false, 'product_count' => 1],
                ['id' => '36', 'parent_id' => '33', 'name_ka' => 'IP კამერები', 'nav_order' => null, 'is_hidden' => false, 'product_count' => 3],
                ['id' => '33', 'parent_id' => '32', 'name_ka' => 'კამერები', 'nav_order' => null, 'is_hidden' => false, 'product_count' => 4],
                ['id' => '888', 'parent_id' => '777', 'name_ka' => 'ორფანი', 'nav_order' => null, 'is_hidden' => false, 'product_count' => 1],
                ['id' => '180', 'parent_id' => '77', 'name_ka' => 'სახანძრო პანელები', 'nav_order' => null, 'is_hidden' => false, 'product_count' => 0],
                ['id' => '152', 'parent_id' => '77', 'name_ka' => 'სახანძრო პანელი', 'nav_order' => null, 'is_hidden' => false, 'product_count' => 0],
                ['id' => '999', 'parent_id' => '32', 'name_ka' => 'ცარიელი ფოთოლი', 'nav_order' => null, 'is_hidden' => false, 'product_count' => 0],
            ]);
    }

    public function test_category_update_exact_payload_and_error_shapes(): void
    {
        $this->actingAsAdmin();

        // Note: update response has NO product_count (index does).
        $this->putJson('/api/admin/categories/33', ['is_hidden' => true, 'nav_order' => 7])
            ->assertOk()
            ->assertExactJson(['id' => '33', 'parent_id' => '32', 'name_ka' => 'კამერები', 'nav_order' => 7, 'is_hidden' => true]);

        $this->putJson('/api/admin/categories/33', ['name_ka' => 'x'])
            ->assertStatus(422)
            ->assertExactJson(['message' => 'Only is_hidden and nav_order can be updated.', 'fields' => ['name_ka']]);
        $this->assertValidationShape($this->putJson('/api/admin/categories/33', ['nav_order' => 'first']), ['nav_order']);
        $this->putJson('/api/admin/categories/4242', ['is_hidden' => true])->assertNotFound()->assertExactJson(['message' => 'Not found']);
    }

    // -------------------------------------------------------------- messages

    public function test_messages_index_and_update_exact_payload(): void
    {
        $this->actingAsAdmin();
        $this->makeContactMessage();
        $row = [
            'id' => 1, 'name' => 'Giorgi', 'phone' => '+995555123456', 'email' => 'g@example.com',
            'message' => 'Hello there', 'handled' => false, 'created_at' => self::FROZEN_ISO,
        ];

        $this->getJson('/api/admin/messages')
            ->assertOk()
            ->assertExactJson(['messages' => [$row], 'total' => 1, 'page' => 1, 'per_page' => 25]);

        $this->patchJson('/api/admin/messages/1', ['handled' => true])
            ->assertOk()
            ->assertExactJson(array_merge($row, ['handled' => true]));

        $this->getJson('/api/admin/messages?handled=0')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/admin/messages?handled=all')->assertOk()->assertJsonPath('total', 1);

        $this->assertValidationShape($this->patchJson('/api/admin/messages/1', []), ['handled']);
        $this->patchJson('/api/admin/messages/99', ['handled' => true])->assertNotFound()->assertExactJson(['message' => 'Not found']);
    }

    // ------------------------------------------------------------ promotions

    public function test_promotions_index_store_end_exact_payloads(): void
    {
        $this->actingAsAdmin();
        $brands = ['AJAX', 'Bosch', 'Dahua', 'Hikvision', 'Honeywell', 'Paradox', 'Unipos', 'Yli Electronics'];

        $this->getJson('/api/admin/promotions')
            ->assertOk()
            ->assertExactJson(['brands' => $brands, 'promotions' => [], 'durations' => [1, 3, 7, 8, 14, 30]]);

        // Store returns 200 (not 201): it upserts by brand.
        $created = [
            'id' => 1, 'brand' => 'Dahua', 'discount_percent' => 20, 'duration_days' => 7,
            'starts_at' => self::FROZEN_ISO, 'ends_at' => '2026-03-17T12:00:00.000000Z', 'is_active' => true,
        ];
        $this->postJson('/api/admin/promotions', ['brand' => 'Dahua', 'discount_percent' => 20, 'duration_days' => 7])
            ->assertOk()
            ->assertExactJson($created);

        $this->getJson('/api/admin/promotions')->assertOk()->assertJsonPath('promotions', [$created]);

        $this->travel(1)->hours();
        $this->patchJson('/api/admin/promotions/1/end')
            ->assertOk()
            ->assertExactJson(array_merge($created, ['ends_at' => '2026-03-10T13:00:00.000000Z', 'is_active' => false]));
    }

    public function test_promotions_error_shapes(): void
    {
        $this->actingAsAdmin();

        $this->assertValidationShape(
            $this->postJson('/api/admin/promotions', ['brand' => 'NoSuchBrand', 'discount_percent' => 91, 'duration_days' => 2]),
            ['brand', 'discount_percent', 'duration_days']
        );
        // findOrFail => Laravel default 404 JSON body.
        $this->patchJson('/api/admin/promotions/99/end')->assertNotFound()->assertJsonStructure(['message']);
    }

    // ----------------------------------------------------------- promo codes

    public function test_promo_codes_index_store_end_exact_payloads(): void
    {
        $this->actingAsAdmin();
        $brands = ['AJAX', 'Bosch', 'Dahua', 'Hikvision', 'Honeywell', 'Paradox', 'Unipos', 'Yli Electronics'];
        $note = 'Promotional link visits are tracked from this release onward; historical visit data is unavailable.';

        $this->getJson('/api/admin/promo-codes')
            ->assertOk()
            ->assertExactJson(['promo_codes' => [], 'durations' => [1, 3, 7, 8, 14, 30], 'brands' => $brands, 'visit_tracking_note' => $note]);

        $created = [
            'id' => 1, 'code' => 'SPRING-24', 'discount_percent' => 12, 'duration_days' => 14,
            'applies_to' => 'brands', 'brands' => ['AJAX'],
            'starts_at' => self::FROZEN_ISO, 'ends_at' => '2026-03-24T12:00:00.000000Z',
            'ended_manually' => false, 'is_active' => true,
        ];
        $this->postJson('/api/admin/promo-codes', [
            'code' => ' spring-24 ', 'discount_percent' => 12, 'duration_days' => 14,
            'applies_to' => 'brands', 'brands' => ['AJAX'],
        ])->assertCreated()->assertExactJson($created);

        $this->getJson('/api/admin/promo-codes')
            ->assertOk()
            ->assertExactJson([
                'promo_codes' => [array_merge($created, ['statistics' => [
                    'link_visits' => 0, 'orders_placed' => 0, 'orders_completed' => 0,
                    'revenue_before_discount' => 0, 'promo_discounts_given' => 0, 'net_revenue' => 0,
                    'average_completed_order_value' => 0, 'link_conversions' => 0, 'link_conversion_rate' => 0,
                ]])],
                'durations' => [1, 3, 7, 8, 14, 30],
                'brands' => $brands,
                'visit_tracking_note' => $note,
            ]);

        $this->travel(1)->hours();
        $this->patchJson('/api/admin/promo-codes/1/end')
            ->assertOk()
            ->assertExactJson(array_merge($created, [
                'ends_at' => '2026-03-10T13:00:00.000000Z', 'ended_manually' => true, 'is_active' => false,
            ]));
    }

    public function test_promo_code_statistics_with_completed_order(): void
    {
        $this->makePromoCode();
        $this->actingAsUser();
        $this->postJson('/api/promo-codes/SAVE10/visit', ['visitor_key' => str_repeat('b', 64)])->assertOk();
        $this->placeOrder([
            'promo_code' => 'SAVE10',
            'promo_visit_key' => str_repeat('b', 64),
            'expected_total' => '261.00', // 290 - 29
        ]);
        Order::query()->update(['status' => 'completed']);
        $this->app['auth']->forgetGuards();
        $this->actingAsAdmin();

        $this->getJson('/api/admin/promo-codes')
            ->assertOk()
            ->assertJsonPath('promo_codes.0.statistics', [
                'link_visits' => 1, 'orders_placed' => 1, 'orders_completed' => 1,
                'revenue_before_discount' => 290, 'promo_discounts_given' => 29, 'net_revenue' => 261,
                'average_completed_order_value' => 261, 'link_conversions' => 1, 'link_conversion_rate' => 100,
            ]);
    }

    public function test_promo_code_store_error_shapes(): void
    {
        $this->actingAsAdmin();
        $this->makePromoCode();

        $this->assertValidationShape($this->postJson('/api/admin/promo-codes', []), ['code', 'discount_percent', 'duration_days', 'applies_to']);
        $this->assertValidationShape($this->postJson('/api/admin/promo-codes', [
            'code' => 'save10', 'discount_percent' => 10, 'duration_days' => 7, 'applies_to' => 'all',
        ]), ['code']);
        $this->assertValidationShape($this->postJson('/api/admin/promo-codes', [
            'code' => 'checkout', 'discount_percent' => 10, 'duration_days' => 7, 'applies_to' => 'all',
        ]), ['code']);
        $this->assertValidationShape($this->postJson('/api/admin/promo-codes', [
            'code' => 'NEWONE', 'discount_percent' => 10, 'duration_days' => 7, 'applies_to' => 'brands', 'brands' => [],
        ]), ['brands']);
        $this->patchJson('/api/admin/promo-codes/99/end')->assertNotFound()->assertJsonStructure(['message']);
    }

    // -------------------------------------------------------------- settings

    public function test_admin_settings_index_and_update_exact_payload(): void
    {
        $this->actingAsAdmin();
        $defaults = [
            'store_name' => '', 'contact_email' => '', 'phone' => '', 'address' => '',
            'delivery_note' => '', 'logo_url' => '', 'favicon_url' => '',
        ];

        $this->getJson('/api/admin/settings')->assertOk()->assertExactJson($defaults);

        $this->postJson('/api/admin/settings', ['store_name' => 'SENTRA', 'contact_email' => null])
            ->assertOk()
            ->assertExactJson(array_merge($defaults, ['store_name' => 'SENTRA']));
    }

    public function test_admin_settings_update_error_shapes(): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/admin/settings', ['store_name' => 'x', 'carousel_images' => '[]', 'evil' => 1])
            ->assertStatus(422)
            ->assertExactJson(['message' => 'Unexpected settings keys.', 'fields' => ['carousel_images', 'evil']]);
        $this->assertValidationShape($this->postJson('/api/admin/settings', ['contact_email' => 'not-an-email']), ['contact_email']);
    }

    public function test_logo_upload_success_shape_and_stores_public_file(): void
    {
        $this->actingAsAdmin();

        $response = $this->post('/api/admin/settings/upload-logo', [
            'logo' => UploadedFile::fake()->image('logo.png', 120, 40),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(['logo_url'], array_keys($response->json()));
        $url = $response->json('logo_url');
        $prefix = url('storage').'/';
        $this->assertStringStartsWith($prefix.'settings/', $url);
        $this->assertStringEndsWith('.png', $url);
        Storage::disk('public')->assertExists(substr($url, strlen($prefix)));
        $this->assertSame($url, Setting::get('logo_url'));
        $this->getJson('/api/settings')->assertJsonPath('logo_url', $url);
    }

    public function test_logo_upload_validation(): void
    {
        $this->actingAsAdmin();

        $this->assertValidationShape($this->postJson('/api/admin/settings/upload-logo', []), ['logo']);
        $this->assertValidationShape($this->postJson('/api/admin/settings/upload-logo', [
            'logo' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'),
        ]), ['logo']);
        // SVG is in `mimes` but the `image` rule rejects it (audit: dead config).
        $this->assertValidationShape($this->postJson('/api/admin/settings/upload-logo', [
            'logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
        ]), ['logo']);
        // Max 50 MB (51200 KB).
        $this->assertValidationShape($this->postJson('/api/admin/settings/upload-logo', [
            'logo' => UploadedFile::fake()->image('big.png')->size(51201),
        ]), ['logo']);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_favicon_upload_success_shape_and_validation(): void
    {
        $this->actingAsAdmin();

        $response = $this->post('/api/admin/settings/upload-favicon', [
            'favicon' => UploadedFile::fake()->image('favicon.png', 32, 32),
        ], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(['favicon_url'], array_keys($response->json()));
        $this->assertSame($response->json('favicon_url'), Setting::get('favicon_url'));

        $this->assertValidationShape($this->postJson('/api/admin/settings/upload-favicon', []), ['favicon']);
        $this->assertValidationShape($this->postJson('/api/admin/settings/upload-favicon', [
            'favicon' => UploadedFile::fake()->image('big.png')->size(5121),
        ]), ['favicon']);
        $this->assertValidationShape($this->postJson('/api/admin/settings/upload-favicon', [
            'favicon' => UploadedFile::fake()->create('evil.php', 1, 'application/x-php'),
        ]), ['favicon']);
    }

    // ---------------------------------------------------------- catalog sync

    public function test_catalog_sync_success_and_failure_shapes(): void
    {
        $this->actingAsAdmin();

        $ok = $this->postJson('/api/admin/catalog/sync')->assertOk();
        $this->assertSame(['message', 'output'], array_keys($ok->json()));
        $this->assertSame('Catalog sync completed.', $ok->json('message'));
        $this->assertIsString($ok->json('output'));

        // Earlier Http::fake() stubs take precedence, so start from a clean factory.
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake([
            CatalogFeed::categoriesUrl() => Http::response('boom', 500),
            CatalogFeed::productsUrl() => Http::response('boom', 500),
        ]);
        $fail = $this->postJson('/api/admin/catalog/sync')->assertStatus(502);
        $this->assertSame(['message', 'output'], array_keys($fail->json()));
        $this->assertSame('Catalog sync failed.', $fail->json('message'));
    }
}
