<?php

namespace Tests\Feature\Contract;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\UploadedFile;

/**
 * Contract for the customer order endpoints:
 * GET/POST /api/orders, GET /api/orders/{id}, GET /api/orders/{id}/attachment.
 *
 * Fixture prices: 101 = 100.00 (Hikvision), 108 = 90.00 (AJAX), 103 = 200.00 (Dahua),
 * 107 = out of stock, 104 = 300.00 (Bosch).
 */
class OrderContractTest extends ContractTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->syncFeed();
    }

    public function test_store_201_exact_payload(): void
    {
        $this->actingAsUser();
        $this->fakeSms();

        $this->postJson('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'expected_total' => '290.00',
            'items' => [
                ['product_id' => 101, 'quantity' => 2],
                ['product_id' => '108', 'quantity' => 1],
            ],
        ])
            ->assertCreated()
            ->assertExactJson([
                'id' => 1,
                'number' => 'SO-00001',
                'status' => 'new',
                'total' => 290,
                'promo_code' => null,
                'promo_discount' => 0,
                'item_count' => 2,
                'created_at' => self::FROZEN_ISO,
            ]);
    }

    public function test_store_with_brand_promotion_and_promo_code_exact_payload(): void
    {
        $this->actingAsUser();
        $this->makeBrandPromotion(); // AJAX -15% => 76.50
        $this->makePromoCode();      // SAVE10, all brands

        // Subtotal 200 + 76.50 = 276.50, promo 10% = 27.65, total 248.85.
        $this->placeOrder(['expected_total' => '248.85', 'promo_code' => 'save10']);

        $this->getJson('/api/orders/1')
            ->assertOk()
            ->assertExactJson([
                'id' => 1,
                'number' => 'SO-00001',
                'status' => 'new',
                'total' => 248.85,
                'promo_code' => 'SAVE10',
                'promo_discount' => 27.65,
                'item_count' => 2,
                'created_at' => self::FROZEN_ISO,
                'customer_name' => 'Nika',
                'phone' => '+995555000002',
                'address' => 'Tbilisi, Rustaveli 1',
                'comment' => 'Call first',
                'attachment_url' => null,
                'items' => [
                    // NOTE: customer item "price" is a STRING, admin item "price" is a number.
                    ['product_id' => 101, 'product_code' => 'CAM-101', 'name' => 'IP camera A', 'price' => '100.00', 'quantity' => 2],
                    ['product_id' => 108, 'product_code' => 'AJAX-108', 'name' => 'Ajax hub', 'price' => '76.50', 'quantity' => 1],
                ],
            ]);
    }

    public function test_index_exact_payload_and_only_own_orders(): void
    {
        $other = $this->makeUser('+995555000009', 'Other');
        $this->actingAsUser($other);
        $this->placeOrder();

        $this->actingAsUser();
        $this->placeOrder(['items' => [['product_id' => 101, 'quantity' => 1]], 'expected_total' => '100.00']);
        $this->travel(1)->minutes();
        $this->placeOrder(['items' => [['product_id' => 108, 'quantity' => 1]], 'expected_total' => '90.00']);

        $this->getJson('/api/orders')
            ->assertOk()
            ->assertExactJson([
                'orders' => [
                    [
                        'id' => 3, 'number' => 'SO-00003', 'status' => 'new', 'total' => 90,
                        'promo_code' => null, 'promo_discount' => 0, 'item_count' => 1,
                        'created_at' => '2026-03-10T12:01:00.000000Z',
                    ],
                    [
                        'id' => 2, 'number' => 'SO-00002', 'status' => 'new', 'total' => 100,
                        'promo_code' => null, 'promo_discount' => 0, 'item_count' => 1,
                        'created_at' => self::FROZEN_ISO,
                    ],
                ],
            ]);
    }

    public function test_index_empty(): void
    {
        $this->actingAsUser();

        $this->getJson('/api/orders')->assertOk()->assertExactJson(['orders' => []]);
    }

    public function test_show_404_for_other_users_order_and_missing_order(): void
    {
        $this->actingAsUser($this->makeUser('+995555000009', 'Other'));
        $id = $this->placeOrder()['id'];

        $this->actingAsUser();
        $this->getJson('/api/orders/'.$id)->assertNotFound()->assertExactJson(['message' => 'Not found']);
        $this->getJson('/api/orders/9999')->assertNotFound()->assertExactJson(['message' => 'Not found']);
        $this->getJson('/api/orders/'.$id.'/attachment')->assertNotFound()->assertExactJson(['message' => 'Not found']);
    }

    public function test_attachment_404_when_order_has_none_and_200_download_when_it_does(): void
    {
        $this->actingAsUser();
        $plain = $this->placeOrder()['id'];
        $this->getJson('/api/orders/'.$plain.'/attachment')->assertNotFound()->assertExactJson(['message' => 'Not found']);

        $withFile = $this->placeOrder([
            'attachment' => UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\n%test\n"),
        ])['id'];

        $this->getJson('/api/orders/'.$withFile)
            ->assertOk()
            ->assertJsonPath('attachment_url', url('/api/orders/'.$withFile.'/attachment'));

        $download = $this->get('/api/orders/'.$withFile.'/attachment')->assertOk();
        $this->assertStringContainsString('plan.pdf', (string) $download->headers->get('Content-Disposition'));
    }

    public function test_store_422_validation_shape(): void
    {
        $this->actingAsUser();

        $this->assertValidationShape(
            $this->postJson('/api/orders', []),
            ['customer_name', 'address', 'expected_total', 'items']
        );

        $this->assertValidationShape($this->postJson('/api/orders', [
            'customer_name' => 'N',
            'address' => 'A',
            'expected_total' => '1.234',
            'items' => [['product_id' => 101, 'quantity' => 100]],
        ]), ['expected_total', 'items.0.quantity']);
    }

    public function test_store_422_items_unavailable_exact_shape(): void
    {
        $this->actingAsUser();
        Product::query()->whereKey(102)->update(['is_hidden' => true]);
        Product::query()->whereKey(109)->update(['price' => 0]);

        $this->postJson('/api/orders', [
            'customer_name' => 'N',
            'address' => 'A',
            'expected_total' => '100.00',
            'items' => [
                ['product_id' => 101, 'quantity' => 1],
                ['product_id' => 102, 'quantity' => 1],
                ['product_id' => 107, 'quantity' => 1],
                ['product_id' => 109, 'quantity' => 1],
                ['product_id' => 555555, 'quantity' => 1],
            ],
        ])
            ->assertStatus(422)
            ->assertExactJson([
                'message' => 'items_unavailable',
                'items' => [
                    ['product_id' => '102', 'reason' => 'not_found'],
                    ['product_id' => '107', 'reason' => 'out_of_stock'],
                    ['product_id' => '109', 'reason' => 'price_on_request'],
                    ['product_id' => '555555', 'reason' => 'not_found'],
                ],
            ]);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_store_422_attachment_type_shape(): void
    {
        $this->actingAsUser();

        $this->postJson('/api/orders', [
            'customer_name' => 'N',
            'address' => 'A',
            'expected_total' => '100.00',
            'items' => [['product_id' => 101, 'quantity' => 1]],
            'attachment' => UploadedFile::fake()->create('x.exe', 1),
        ])
            ->assertStatus(422)
            ->assertExactJson(['message' => 'The attachment must be a file of type: pdf, jpg, jpeg, png, webp, dwg.']);
    }

    public function test_store_409_prices_changed_exact_payload(): void
    {
        $this->actingAsUser();
        $this->makeBrandPromotion();
        $this->makePromoCode();

        $this->postJson('/api/orders', [
            'customer_name' => 'N',
            'address' => 'A',
            'expected_total' => '1.00',
            'promo_code' => 'save10',
            'items' => [
                ['product_id' => 101, 'quantity' => 2],
                ['product_id' => 108, 'quantity' => 1],
            ],
        ])
            ->assertStatus(409)
            ->assertExactJson([
                'message' => 'order_total_changed',
                'reason' => 'prices_changed',
                'expected_total' => 1,
                'current_subtotal' => 276.5,
                'current_promo_discount' => 27.65,
                'current_total' => 248.85,
                'items' => [
                    ['product_id' => '101', 'unit_price' => 100, 'quantity' => 2],
                    ['product_id' => '108', 'unit_price' => 76.5, 'quantity' => 1],
                ],
            ]);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_store_409_promo_code_invalid_exact_payload(): void
    {
        $this->actingAsUser();

        $this->postJson('/api/orders', [
            'customer_name' => 'N',
            'address' => 'A',
            'expected_total' => '90.00',
            'promo_code' => 'NOPE',
            'items' => [['product_id' => 101, 'quantity' => 1]],
        ])
            ->assertStatus(409)
            ->assertExactJson([
                'message' => 'order_total_changed',
                'reason' => 'promo_code_invalid',
                'expected_total' => 90,
                'current_subtotal' => 100,
                'current_promo_discount' => 0,
                'current_total' => 100,
                'items' => [
                    ['product_id' => '101', 'unit_price' => 100, 'quantity' => 1],
                ],
            ]);
    }

    public function test_idempotent_resubmit_returns_200_with_same_list_payload(): void
    {
        $this->actingAsUser();
        $first = $this->placeOrder(['client_token' => 'tok-1']);

        $this->fakeSms();
        $this->postJson('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Somewhere else',
            'expected_total' => '999.00',
            'client_token' => 'tok-1',
            'items' => [['product_id' => 103, 'quantity' => 1]],
        ])->assertOk()->assertExactJson($first);

        $this->assertSame(1, Order::query()->count());
    }

    public function test_guest_gets_401_on_every_customer_order_route(): void
    {
        $this->getJson('/api/orders')->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
        $this->postJson('/api/orders', [])->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
        $this->getJson('/api/orders/1')->assertUnauthorized();
        $this->getJson('/api/orders/1/attachment')->assertUnauthorized();
    }
}
