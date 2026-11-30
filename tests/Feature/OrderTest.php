<?php

namespace Tests\Feature;

use App\Models\BrandPromotion;
use App\Models\Order;
use App\Models\Product;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\Fixtures\CatalogFeed;
use Tests\TestCase;

class OrderTest extends TestCase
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
            'services.ubill.api_key' => 'test-key',
            'services.ubill.brand_id' => '1',
        ]);

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
        Storage::fake('public');
        Storage::fake('local');
    }

    public function test_guest_gets_401_on_orders(): void
    {
        $this->post('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'items' => [['product_id' => 101, 'quantity' => 1]],
        ], ['Accept' => 'application/json'])->assertUnauthorized();

        $this->getJson('/api/orders')->assertUnauthorized();
        $this->getJson('/api/orders/1/attachment')->assertUnauthorized();
    }

    public function test_total_is_computed_server_side_and_client_price_is_ignored(): void
    {
        $this->syncFeed();
        Sanctum::actingAs($this->user());

        $res = $this->postJson('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'expected_total' => '200.00',
            'items' => [
                ['product_id' => 101, 'quantity' => 2, 'price' => 1, 'name' => 'hack'],
            ],
        ])->assertCreated();

        $this->assertEquals(200, $res->json('total'));
        $this->assertTrue(is_int($res->json('total')) || is_float($res->json('total')));
        $this->assertSame('SO-00001', $res->json('number'));
        $item = Order::query()->first()->items()->first();
        $this->assertSame('100.00', (string) $item->price_snapshot);
        $this->assertSame('IP camera A', $item->name_snapshot);
    }

    public function test_order_uses_active_brand_discount_for_saved_price_and_total(): void
    {
        $this->syncFeed();
        $startsAt = now();
        BrandPromotion::query()->create([
            'brand' => 'AJAX',
            'discount_percent' => 15,
            'duration_days' => 8,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addDays(8),
            'is_active' => true,
        ]);
        Sanctum::actingAs($this->user());

        $response = $this->postJson('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'expected_total' => '153.00',
            'items' => [['product_id' => 108, 'quantity' => 2]],
        ])->assertCreated();

        $this->assertEquals(153, $response->json('total'));
        $this->assertSame('76.50', (string) Order::query()->first()->items()->first()->price_snapshot);
    }

    public function test_order_applies_active_promo_code_server_side(): void
    {
        $this->syncFeed();
        $startsAt = now();
        PromoCode::query()->create([
            'code' => 'SAECHVO10',
            'discount_percent' => 10,
            'duration_days' => 8,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addDays(8),
            'is_active' => true,
        ]);
        Sanctum::actingAs($this->user());

        $response = $this->postJson('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'promo_code' => 'saechvo10',
            'expected_total' => '180.00',
            'items' => [['product_id' => 101, 'quantity' => 2, 'price' => 1]],
        ])->assertCreated();

        $order = Order::query()->first();
        $this->assertEquals(180, $response->json('total'));
        $this->assertSame('SAECHVO10', $response->json('promo_code'));
        $this->assertEquals(20, $response->json('promo_discount'));
        $this->assertSame('SAECHVO10', $order->promo_code);
        $this->assertSame('20.00', (string) $order->promo_discount);
        $this->assertSame('100.00', (string) $order->items()->first()->price_snapshot);
        $this->assertSame('20.00', (string) $order->items()->first()->promo_discount);
        $this->assertSame('180.00', (string) $order->items()->first()->final_total);

        Sanctum::actingAs($this->admin());
        $this->getJson('/api/admin/orders/'.$order->id)
            ->assertOk()
            ->assertJsonPath('promo_code', 'SAECHVO10')
            ->assertJsonPath('promo_discount', 20);
    }

    public function test_brand_scoped_promo_discount_only_applies_to_selected_brand_items(): void
    {
        $this->syncFeed();
        $startsAt = now();
        PromoCode::query()->create([
            'code' => 'AJAX10',
            'discount_percent' => 10,
            'duration_days' => 8,
            'applies_to' => 'brands',
            'brands' => ['AJAX'],
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addDays(8),
            'is_active' => true,
        ]);
        Sanctum::actingAs($this->user());

        $response = $this->postJson('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'promo_code' => 'AJAX10',
            'expected_total' => '181.00',
            'items' => [
                ['product_id' => 101, 'quantity' => 1],
                ['product_id' => 108, 'quantity' => 1],
            ],
        ])->assertCreated();

        $items = Order::query()->first()->items()->orderBy('id')->get();
        $this->assertEquals(181, $response->json('total'));
        $this->assertEquals(9, $response->json('promo_discount'));
        $this->assertSame(['0.00', '9.00'], $items->pluck('promo_discount')->map(fn ($amount) => (string) $amount)->all());
    }

    public function test_promo_discount_is_allocated_across_lines_and_quantities(): void
    {
        $this->syncFeed();
        $startsAt = now();
        PromoCode::query()->create([
            'code' => 'MULTI10',
            'discount_percent' => 10,
            'duration_days' => 8,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addDays(8),
            'is_active' => true,
        ]);
        Sanctum::actingAs($this->user());

        $response = $this->postJson('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'promo_code' => 'MULTI10',
            'expected_total' => '315.00',
            'items' => [
                ['product_id' => 101, 'quantity' => 2],
                ['product_id' => 102, 'quantity' => 1],
            ],
        ])->assertCreated();

        $items = Order::query()->first()->items()->orderBy('id')->get();
        $this->assertEquals(315, $response->json('total'));
        $this->assertSame(['20.00', '15.00'], $items->pluck('promo_discount')->map(fn ($amount) => (string) $amount)->all());
        $this->assertSame(['180.00', '135.00'], $items->pluck('final_total')->map(fn ($amount) => (string) $amount)->all());
        $this->assertEquals(35, $items->sum('promo_discount'));
    }

    public function test_fractional_tetri_discount_rounds_once_to_order_cents(): void
    {
        $this->syncFeed();
        Product::query()->whereKey(101)->update(['price' => '0.05']);
        $startsAt = now();
        PromoCode::query()->create([
            'code' => 'TETRI10',
            'discount_percent' => 10,
            'duration_days' => 8,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addDays(8),
            'is_active' => true,
        ]);
        Sanctum::actingAs($this->user());

        $response = $this->postJson('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'promo_code' => 'TETRI10',
            'expected_total' => '0.13',
            'items' => [['product_id' => 101, 'quantity' => 3]],
        ])->assertCreated();

        $item = Order::query()->first()->items()->first();
        $this->assertSame('0.02', (string) $item->promo_discount);
        $this->assertSame('0.13', (string) $item->final_total);
        $this->assertEquals(0.13, $response->json('total'));
    }

    public function test_changed_server_total_requires_customer_review_before_order_is_saved(): void
    {
        $this->syncFeed();
        Sanctum::actingAs($this->user());

        $this->postJson('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'expected_total' => '90.00',
            'items' => [['product_id' => 101, 'quantity' => 1]],
        ])->assertStatus(409)
            ->assertJsonPath('message', 'order_total_changed')
            ->assertJsonPath('current_total', 100);

        $this->assertSame(0, Order::query()->count());
    }

    public function test_link_visit_is_deduplicated_and_attributed_to_completed_order(): void
    {
        $this->syncFeed();
        $startsAt = now();
        $promo = PromoCode::query()->create([
            'code' => 'LINK10',
            'discount_percent' => 10,
            'duration_days' => 8,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addDays(8),
            'is_active' => true,
        ]);
        Sanctum::actingAs($this->user());
        $visitorKey = str_repeat('a', 64);

        $this->postJson('/api/promo-codes/LINK10/visit', ['visitor_key' => $visitorKey])->assertOk();
        $this->postJson('/api/promo-codes/link10/visit', ['visitor_key' => $visitorKey])->assertOk();
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('promo_code_visits')->count());

        $order = $this->postJson('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'promo_code' => 'LINK10',
            'promo_visit_key' => $visitorKey,
            'expected_total' => '90.00',
            'items' => [['product_id' => 101, 'quantity' => 1]],
        ])->assertCreated();
        $orderModel = Order::query()->findOrFail($order->json('id'));
        $this->assertNotNull($orderModel->promo_visit_id);

        $admin = $this->admin();
        Sanctum::actingAs($admin);
        $this->patchJson('/api/admin/orders/'.$orderModel->id, ['status' => 'completed'])->assertOk();
        $stats = $this->getJson('/api/admin/promo-codes')->assertOk()
            ->json('promo_codes.0.statistics');

        $this->assertSame(1, $stats['link_visits']);
        $this->assertSame(1, $stats['orders_placed']);
        $this->assertSame(1, $stats['orders_completed']);
        $this->assertEquals(100, $stats['revenue_before_discount']);
        $this->assertEquals(10, $stats['promo_discounts_given']);
        $this->assertEquals(90, $stats['net_revenue']);
        $this->assertSame(1, $stats['link_conversions']);
        $this->assertEquals(100, $stats['link_conversion_rate']);
    }

    public function test_expired_promo_code_cannot_be_applied_to_an_order(): void
    {
        $this->syncFeed();
        PromoCode::query()->create([
            'code' => 'EXPIRED10',
            'discount_percent' => 10,
            'duration_days' => 1,
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDay(),
            'is_active' => true,
        ]);
        Sanctum::actingAs($this->user());

        $this->postJson('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'promo_code' => 'EXPIRED10',
            'expected_total' => '90.00',
            'items' => [['product_id' => 101, 'quantity' => 1]],
        ])->assertStatus(409)->assertJsonPath('message', 'order_total_changed')
            ->assertJsonPath('reason', 'promo_code_invalid')
            ->assertJsonPath('current_total', 100);

        $this->assertSame(0, Order::query()->count());
    }

    public function test_unavailable_products_rejected_and_nothing_saved(): void
    {
        $this->syncFeed();
        Product::query()->whereKey(101)->update(['is_hidden' => true]);
        Product::query()->whereKey(102)->update(['in_feed' => false]);

        Sanctum::actingAs($this->user());

        $res = $this->postJson('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'expected_total' => '0.00',
            'items' => [
                ['product_id' => 101, 'quantity' => 1],
                ['product_id' => 102, 'quantity' => 1],
                ['product_id' => 107, 'quantity' => 1],
                ['product_id' => 999999, 'quantity' => 1],
            ],
        ])->assertStatus(422);

        $this->assertSame('items_unavailable', $res->json('message'));
        $byId = collect($res->json('items'))->keyBy('product_id');
        $this->assertSame('not_found', $byId['101']['reason']);
        $this->assertSame('not_found', $byId['102']['reason']);
        $this->assertSame('out_of_stock', $byId['107']['reason']);
        $this->assertSame('not_found', $byId['999999']['reason']);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_zero_price_in_stock_item_cannot_be_ordered(): void
    {
        $this->syncFeed();
        Product::query()->whereKey(101)->update(['price' => 0, 'in_stock' => true]);
        Sanctum::actingAs($this->user());

        $res = $this->postJson('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'expected_total' => '0.00',
            'items' => [
                ['product_id' => 101, 'quantity' => 1],
            ],
        ])->assertStatus(422);

        $this->assertSame('items_unavailable', $res->json('message'));
        $this->assertSame('price_on_request', $res->json('items.0.reason'));
        $this->assertSame(0, Order::query()->count());
    }

    public function test_duplicate_lines_are_merged(): void
    {
        $this->syncFeed();
        Sanctum::actingAs($this->user());

        $res = $this->postJson('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'expected_total' => '500.00',
            'items' => [
                ['product_id' => 101, 'quantity' => 2],
                ['product_id' => 101, 'quantity' => 3],
            ],
        ])->assertCreated();

        $this->assertSame(1, $res->json('item_count'));
        $this->assertEquals(500, $res->json('total'));
        $this->assertSame(5, Order::query()->first()->items()->first()->quantity);
    }

    public function test_phone_comes_from_account_not_request(): void
    {
        $this->syncFeed();
        $user = $this->user();
        $user->forceFill(['name' => null])->save();
        Sanctum::actingAs($user);

        $this->postJson('/api/orders', [
            'customer_name' => 'Nika Beridze',
            'phone' => '+995000000000',
            'address' => 'Tbilisi 1',
            'expected_total' => '100.00',
            'items' => [['product_id' => 101, 'quantity' => 1]],
        ])->assertCreated();

        $order = Order::query()->first();
        $this->assertSame($user->phone, $order->phone);
        $this->assertNotSame('+995000000000', $order->phone);
        $this->assertSame('Nika Beridze', $user->fresh()->name);
    }

    public function test_client_token_is_idempotent(): void
    {
        $this->syncFeed();
        Sanctum::actingAs($this->user());
        $payload = [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'client_token' => str_repeat('a', 32),
            'expected_total' => '100.00',
            'items' => [['product_id' => 101, 'quantity' => 1]],
        ];

        $first = $this->postJson('/api/orders', $payload)->assertCreated();
        $second = $this->postJson('/api/orders', array_merge($payload, [
            'items' => [['product_id' => 103, 'quantity' => 1]],
        ]))->assertOk();

        $this->assertSame($first->json('id'), $second->json('id'));
        $this->assertSame(1, Order::query()->count());
        $this->assertEquals(100, $second->json('total'));
    }

    public function test_another_users_order_is_404(): void
    {
        $this->syncFeed();
        $owner = $this->user();
        Sanctum::actingAs($owner);
        $id = $this->postJson('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'expected_total' => '100.00',
            'items' => [['product_id' => 101, 'quantity' => 1]],
        ])->assertCreated()->json('id');

        $other = User::factory()->create(['phone' => '+995555000009']);
        $other->assignRole('user');
        Sanctum::actingAs($other);

        $this->getJson('/api/orders/'.$id)->assertNotFound();
        $this->getJson('/api/orders')->assertOk()->assertJson(['orders' => []]);
    }

    public function test_attachment_validation(): void
    {
        $this->syncFeed();
        Sanctum::actingAs($this->user());

        $this->post('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'items' => [['product_id' => 101, 'quantity' => 1]],
            'attachment' => UploadedFile::fake()->create('notes.txt', 20, 'text/plain'),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->post('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'items' => [['product_id' => 101, 'quantity' => 1]],
            'attachment' => UploadedFile::fake()->create('huge.pdf', 20481, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->post('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'items' => [['product_id' => 101, 'quantity' => 1]],
            'attachment' => UploadedFile::fake()->create('plan.pdf', 20, 'text/plain'),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $ok = $this->post('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'comment' => 'please call',
            'language' => 'ka',
            'expected_total' => '100.00',
            'items' => [['product_id' => 101, 'quantity' => 1]],
            'attachment' => UploadedFile::fake()->create('plan.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $detail = $this->getJson('/api/orders/'.$ok->json('id'))->assertOk();
        $this->assertNotEmpty($detail->json('attachment_url'));
        $this->assertStringContainsString('/api/orders/'.$ok->json('id').'/attachment', $detail->json('attachment_url'));
        $this->assertSame('Tbilisi', $detail->json('address'));
        $this->assertSame('please call', $detail->json('comment'));
        $this->assertArrayNotHasKey('language', $detail->json());
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('orders', 'language'));

        $order = Order::query()->find($ok->json('id'));
        $this->assertNotEmpty($order->attachment_path);
        $this->assertSame('plan.pdf', $order->attachment_name);
        Storage::disk('local')->assertExists($order->attachment_path);
        Storage::disk('public')->assertMissing($order->attachment_path);
        $this->assertContains($this->get('/storage/'.$order->attachment_path)->status(), [403, 404]);
    }

    public function test_attachment_download_auth(): void
    {
        $this->getJson('/api/orders/1/attachment')->assertUnauthorized();
        $this->getJson('/api/admin/orders/1/attachment')->assertUnauthorized();

        $this->syncFeed();
        $owner = $this->user();
        Sanctum::actingAs($owner);
        $id = $this->post('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'expected_total' => '100.00',
            'items' => [['product_id' => 101, 'quantity' => 1]],
            'attachment' => UploadedFile::fake()->create('plan.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('id');

        $this->get('/api/orders/'.$id.'/attachment')->assertOk();

        $other = User::factory()->create(['phone' => '+995555000019']);
        $other->assignRole('user');
        Sanctum::actingAs($other);
        $this->get('/api/orders/'.$id.'/attachment')->assertNotFound();

        $admin = User::factory()->create(['phone' => '+995555000018']);
        $admin->assignRole('admin');
        Sanctum::actingAs($admin);
        $this->get('/api/admin/orders/'.$id.'/attachment')->assertOk();
    }

    public function test_legacy_public_attachment_is_served_privately(): void
    {
        $this->syncFeed();
        Storage::disk('public')->put('attachments/old.pdf', 'pdf-bytes');
        $owner = $this->user();
        $order = Order::query()->create([
            'user_id' => $owner->id,
            'status' => 'new',
            'customer_name' => 'Nika',
            'phone' => $owner->phone,
            'address' => 'Tbilisi',
            'comment' => null,
            'attachment_url' => '/storage/attachments/old.pdf',
            'attachment_path' => null,
            'total' => 10,
            'client_token' => null,
        ]);

        Sanctum::actingAs($owner);
        $this->get('/api/orders/'.$order->id.'/attachment')->assertOk();
    }

    public function test_sms_failure_still_creates_order(): void
    {
        $this->syncFeed();
        $admin = User::factory()->create(['phone' => '+995555000001']);
        $admin->assignRole('admin');

        Http::fake([
            'https://api.ubill.dev/*' => Http::response('fail', 500),
        ]);

        Sanctum::actingAs($this->user());
        $this->postJson('/api/orders', [
            'customer_name' => 'Nika',
            'address' => 'Tbilisi',
            'expected_total' => '100.00',
            'items' => [['product_id' => 101, 'quantity' => 1]],
        ])->assertCreated();

        $this->assertSame(1, Order::query()->count());
    }

    private function syncFeed(): void
    {
        Http::fake([
            CatalogFeed::categoriesUrl() => Http::response(CatalogFeed::categories()),
            CatalogFeed::productsUrl() => Http::response(CatalogFeed::products()),
            'https://api.ubill.dev/*' => Http::response('ok', 200),
        ]);
        $this->artisan('catalog:sync')->assertSuccessful();
    }

    private function user(): User
    {
        $user = User::factory()->create(['phone' => '+995555000002']);
        $user->assignRole('user');

        return $user;
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['phone' => '+995555000003']);
        $admin->assignRole('admin');

        return $admin;
    }
}
