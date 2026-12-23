<?php

namespace Tests\Feature\Contract;

use App\Models\Order;
use App\Models\Product;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsSender;
use App\Services\Sms\UbillSmsSender;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\CatalogFeed;

/**
 * Behaviour added by the backend rework (82e8594): ids[] cart lookup, strict
 * filter validation, sync lock, OrderPolicy, SmsSender binding.
 */
class ReworkBehaviourContractTest extends ContractTestCase
{
    // ----------------------------------------------------- GET /api/products?ids[]=

    public function test_ids_lookup_returns_only_visible_known_products_in_one_page(): void
    {
        $this->syncFeed();
        Product::query()->whereKey(102)->update(['is_hidden' => true]);
        Product::query()->whereKey(103)->update(['in_feed' => false]);

        $response = $this->getJson('/api/products?ids[]=101&ids[]=102&ids[]=103&ids[]=108&ids[]=999999&ids[]=101')
            ->assertOk();

        $ids = collect($response->json('products'))->pluck('id')->sort()->values()->all();
        $this->assertSame(['101', '108'], $ids);
        $this->assertSame(2, $response->json('total'));
        $this->assertSame(1, $response->json('page'));
        // per_page = number of distinct ids requested, so everything fits in one page.
        $this->assertSame(5, $response->json('per_page'));
        $this->assertSame(
            ['id', 'product_code', 'category_id', 'name', 'short_description', 'price', 'price_on_request', 'in_stock', 'stock_level', 'brand', 'images'],
            array_keys($response->json('products.0'))
        );
    }

    public function test_ids_lookup_applies_brand_promotion_prices(): void
    {
        $this->syncFeed();
        $this->makeBrandPromotion();

        $this->getJson('/api/products?ids[]=108')
            ->assertOk()
            ->assertJsonPath('products.0.price', 76.5)
            ->assertJsonPath('products.0.original_price', 90);
    }

    public function test_ids_lookup_accepts_exactly_100_ids(): void
    {
        $this->syncFeed();
        $query = implode('&', array_map(fn ($i) => 'ids[]='.$i, range(1, 100)));

        $this->getJson('/api/products?'.$query)->assertOk()->assertJsonPath('total', 0);
    }

    public function test_ids_lookup_rejects_more_than_100_ids(): void
    {
        $query = implode('&', array_map(fn ($i) => 'ids[]='.$i, range(1, 101)));

        $this->assertValidationShape($this->getJson('/api/products?'.$query), ['ids']);
    }

    public function test_ids_lookup_rejects_non_integers(): void
    {
        $this->assertValidationShape($this->getJson('/api/products?ids[]=101&ids[]=abc'), ['ids.1']);
        $this->assertValidationShape($this->getJson('/api/products?ids=101'), ['ids']);
    }

    // ------------------------------------------------------------- malformed filters

    public function test_malformed_public_product_filters_are_422_not_500(): void
    {
        $this->syncFeed();

        $this->assertValidationShape($this->getJson('/api/products?q[]=x'), ['q']);
        $this->assertValidationShape($this->getJson('/api/products?brand[x][]=y'), ['brand.x']);
        $this->assertValidationShape($this->getJson('/api/products?min_price=cheap'), ['min_price']);
        $this->assertValidationShape($this->getJson('/api/products?max_price[]=1'), ['max_price']);
        $this->assertValidationShape($this->getJson('/api/products?category_id=abc'), ['category_id']);
        $this->assertValidationShape($this->getJson('/api/products?page=abc'), ['page']);
        $this->assertValidationShape($this->getJson('/api/products?sort[]=name'), ['sort']);

        // A single string brand is still accepted (?brand=X).
        $this->getJson('/api/products?brand=AJAX')->assertOk()->assertJsonPath('total', 1);
    }

    public function test_like_wildcards_in_search_are_literal(): void
    {
        $this->syncFeed();

        $this->getJson('/api/products?q=%25')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/products?q=_')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_malformed_admin_filters_are_422(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/admin/orders?date_from=not-a-date')
            ->assertStatus(422)
            ->assertJsonPath('message', 'The given data was invalid.')
            ->assertJsonStructure(['errors' => ['date_from']]);
        $this->assertValidationShape($this->getJson('/api/admin/orders?q[]=x'), ['q']);
        $this->assertValidationShape($this->getJson('/api/admin/products?brand[]=x'), ['brand']);
        $this->assertValidationShape($this->getJson('/api/admin/products?category_id=abc'), ['category_id']);
        $this->assertValidationShape($this->getJson('/api/admin/messages?handled[]=1'), ['handled']);
        $this->assertValidationShape($this->getJson('/api/admin/messages?per_page=lots'), ['per_page']);
    }

    // ---------------------------------------------------------------- sync lock

    public function test_admin_sync_returns_409_while_another_sync_holds_the_lock(): void
    {
        $this->syncFeed();
        $this->actingAsAdmin();
        $lock = Cache::lock('catalog-sync', 60);
        $this->assertTrue($lock->get());

        try {
            $this->postJson('/api/admin/catalog/sync')
                ->assertStatus(409)
                ->assertJsonPath('message', 'Catalog sync is already running.')
                ->assertJsonStructure(['message', 'output']);

            $this->artisan('catalog:sync')->assertFailed();
        } finally {
            $lock->release();
        }

        $this->postJson('/api/admin/catalog/sync')->assertOk();
    }

    public function test_sync_releases_the_lock_after_a_failed_run(): void
    {
        Http::fake([
            CatalogFeed::categoriesUrl() => Http::response(CatalogFeed::categories()),
            CatalogFeed::productsUrl() => Http::sequence()->push([], 200)->push(CatalogFeed::products(), 200),
        ]);

        $this->artisan('catalog:sync')->assertFailed();    // empty feed
        $this->artisan('catalog:sync')->assertSuccessful(); // lock was released

        $this->assertTrue(Cache::lock('catalog-sync', 1)->get());
    }

    // ---------------------------------------------------------------- OrderPolicy

    public function test_order_policy_hides_other_users_orders_as_404(): void
    {
        $this->syncFeed();
        $owner = $this->actingAsUser($this->makeUser('+995555000011', 'Owner'));
        $orderId = $this->placeOrder()['id'];
        $this->app['auth']->forgetGuards();

        $this->actingAsUser($this->makeUser('+995555000012', 'Intruder'));
        $this->getJson('/api/orders/'.$orderId)->assertNotFound()->assertJsonPath('message', 'Not found');
        $this->getJson('/api/orders/'.$orderId.'/attachment')->assertNotFound()->assertJsonPath('message', 'Not found');
        $this->getJson('/api/orders')->assertOk()->assertExactJson(['orders' => []]);

        // An admin's customer-side endpoint is also scoped to their own orders.
        $this->app['auth']->forgetGuards();
        $this->actingAsAdmin();
        $this->getJson('/api/orders/'.$orderId)->assertNotFound();

        $this->assertSame($owner->id, Order::query()->find($orderId)->user_id);
    }

    // --------------------------------------------------------------- SmsSender

    public function test_sms_sender_binding_follows_the_driver_config(): void
    {
        config(['services.sms_driver' => 'log']);
        $this->assertInstanceOf(LogSmsSender::class, app(SmsSender::class));

        config(['services.sms_driver' => 'ubill']);
        $this->assertInstanceOf(UbillSmsSender::class, app(SmsSender::class));
    }

    public function test_otp_order_and_contact_sms_all_go_through_the_sms_sender_binding(): void
    {
        $fake = new class implements SmsSender
        {
            /** @var list<array{0: string, 1: string}> */
            public array $sent = [];

            public function send(string $phone, string $message): bool
            {
                $this->sent[] = [$phone, $message];

                return true;
            }
        };
        $this->app->instance(SmsSender::class, $fake);
        $this->syncFeed();
        $this->makeAdmin('+995555000099');

        $this->postJson('/api/auth/otp/request', ['phone' => '555 44 33 22'])->assertOk();
        $this->assertSame('+995555443322', $fake->sent[0][0]);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $fake->sent[0][1]);

        $this->actingAsUser();
        $order = $this->placeOrder();
        $this->assertContains(['+995555000099', "ახალი შეკვეთა {$order['number']}. ჯამი: 290.00 ₾. ტელ: +995555000002"], $fake->sent);

        $this->postJson('/api/contact', ['name' => 'G', 'phone' => '555123456', 'message' => 'Hello there'])->assertCreated();
        $this->assertContains(['+995555000099', 'ახალი შეტყობინება: G, +995555123456'], $fake->sent);
    }

    public function test_otp_request_returns_503_when_the_sender_fails(): void
    {
        $this->app->instance(SmsSender::class, new class implements SmsSender
        {
            public function send(string $phone, string $message): bool
            {
                return false;
            }
        });

        $this->postJson('/api/auth/otp/request', ['phone' => '555443322'])
            ->assertStatus(503)
            ->assertExactJson(['message' => 'sms_failed']);
    }
}
