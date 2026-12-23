<?php

namespace Tests\Feature;

use App\Models\BrandPromotion;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\Fixtures\CatalogFeed;
use Tests\TestCase;

/**
 * Behaviour pins for the query/service extraction: admin product status and
 * sort, admin order date and status filters, dashboard shape, and storefront
 * price filtering under an active brand promotion.
 */
class RefactorCoverageTest extends TestCase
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

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
    }

    public function test_admin_products_status_visible_excludes_hidden_and_gone(): void
    {
        $this->syncFeed();
        Product::query()->whereKey(101)->update(['is_hidden' => true]);
        Product::query()->whereKey(102)->update(['in_feed' => false]);
        Sanctum::actingAs($this->admin());

        $this->assertSame(12, $this->getJson('/api/admin/products?status=all')->json('total'));
        $this->assertSame(10, $this->getJson('/api/admin/products?status=visible')->json('total'));
        $this->assertSame(1, $this->getJson('/api/admin/products?status=hidden')->json('total'));
        $this->assertSame(1, $this->getJson('/api/admin/products?status=gone')->json('total'));
    }

    public function test_admin_products_sort_by_price_and_name(): void
    {
        $this->syncFeed();
        Sanctum::actingAs($this->admin());

        $asc = collect($this->getJson('/api/admin/products?sort=priceAsc&per_page=100')->assertOk()->json('products'))
            ->pluck('price')->map(fn ($p) => (float) $p)->all();
        $this->assertSame($asc, collect($asc)->sort()->values()->all());

        $desc = collect($this->getJson('/api/admin/products?sort=priceDesc&per_page=100')->assertOk()->json('products'))
            ->pluck('price')->map(fn ($p) => (float) $p)->all();
        $this->assertSame($desc, collect($desc)->sortDesc()->values()->all());

        $named = collect($this->getJson('/api/admin/products?sort=name&per_page=100')->assertOk()->json('products'))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        $expected = Product::query()->orderBy('name_ka')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertSame($expected, $named);
    }

    public function test_admin_orders_date_range_combines_with_status_and_counts_ignore_status(): void
    {
        $this->syncFeed();
        $user = $this->user();
        $this->makeOrder($user, ['status' => 'new', 'total' => 10, 'created_at' => '2026-02-10 12:00:00', 'updated_at' => '2026-02-10 12:00:00']);
        $this->makeOrder($user, ['status' => 'completed', 'total' => 20, 'created_at' => '2026-02-28 23:30:00', 'updated_at' => '2026-02-28 23:30:00']);
        $this->makeOrder($user, ['status' => 'completed', 'total' => 30, 'created_at' => '2026-03-01 00:00:00', 'updated_at' => '2026-03-01 00:00:00']);
        Sanctum::actingAs($this->admin());

        // date_to is inclusive of the whole day: 28 Feb 23:30 is in, 1 Mar 00:00 is out.
        $range = $this->getJson('/api/admin/orders?date_from=2026-02-01&date_to=2026-02-28')->assertOk();
        $this->assertSame(2, $range->json('total'));
        $this->assertSame(1, $range->json('counts.new'));
        $this->assertSame(1, $range->json('counts.completed'));

        $combined = $this->getJson('/api/admin/orders?status=completed&date_from=2026-02-01&date_to=2026-02-28')->assertOk();
        $this->assertSame(1, $combined->json('total'));
        $this->assertEquals(20, $combined->json('orders.0.total'));
        $this->assertSame(1, $combined->json('counts.new'), 'counts ignore the status filter but respect dates');
        $this->assertSame(1, $combined->json('counts.completed'));

        $none = $this->getJson('/api/admin/orders?status=under_review&date_from=2026-02-01&date_to=2026-02-28')->assertOk();
        $this->assertSame(0, $none->json('total'));
        $this->assertSame(1, $none->json('counts.new'));
    }

    public function test_dashboard_returns_thirty_zero_filled_days_ending_today(): void
    {
        $this->syncFeed();
        $user = $this->user();
        $this->makeOrder($user, ['status' => 'new', 'total' => 10, 'created_at' => now()->subDays(29), 'updated_at' => now()->subDays(29)]);
        $this->makeOrder($user, ['status' => 'new', 'total' => 10, 'created_at' => now(), 'updated_at' => now()]);
        $this->makeOrder($user, ['status' => 'new', 'total' => 10, 'created_at' => now(), 'updated_at' => now()]);
        $this->makeOrder($user, ['status' => 'new', 'total' => 10, 'created_at' => now()->subDays(30), 'updated_at' => now()->subDays(30)]);
        Sanctum::actingAs($this->admin());

        $res = $this->getJson('/api/admin/dashboard')->assertOk();
        $res->assertJsonStructure([
            'orders_total', 'orders_by_status', 'completed_revenue', 'orders_last_30_days',
            'recent_orders', 'products' => ['visible', 'hidden', 'gone'], 'last_sync_at',
        ]);

        $days = $res->json('orders_last_30_days');
        $this->assertCount(30, $days);
        $this->assertSame(now()->toDateString(), $days[29]['date']);
        $this->assertSame(now()->subDays(29)->toDateString(), $days[0]['date']);
        $this->assertSame(1, $days[0]['count']);
        $this->assertSame(2, $days[29]['count']);
        $this->assertSame(0, $days[15]['count']);
        $this->assertSame(1 + 2, array_sum(array_column($days, 'count')), 'the 31-day-old order is outside the window');
        $this->assertSame(4, $res->json('orders_total'));
        $this->assertSame(12, $res->json('products.visible'));
        $this->assertSame(0, $res->json('products.hidden'));
        $this->assertSame(0, $res->json('products.gone'));
        $this->assertLessThanOrEqual(5, count($res->json('recent_orders')));
    }

    public function test_storefront_price_filter_uses_active_brand_promotion_price(): void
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

        // Product 108 is AJAX at 90 list price, 76.5 after the 15% promotion.
        $above = collect($this->getJson('/api/products?brand[]=AJAX&min_price=80&per_page=60')->assertOk()->json('products'))->pluck('id')->all();
        $this->assertNotContains('108', $above);

        $below = collect($this->getJson('/api/products?brand[]=AJAX&max_price=80&per_page=60')->assertOk()->json('products'))->pluck('id')->all();
        $this->assertContains('108', $below);
    }

    private function makeOrder(User $user, array $attrs): Order
    {
        return Order::query()->create(array_merge([
            'user_id' => $user->id,
            'status' => 'new',
            'customer_name' => 'Nika',
            'phone' => $user->phone,
            'address' => 'Tbilisi',
            'comment' => null,
            'attachment_url' => null,
            'total' => 0,
            'client_token' => null,
        ], $attrs));
    }

    private function syncFeed(): void
    {
        Http::fake([
            CatalogFeed::categoriesUrl() => Http::response(CatalogFeed::categories()),
            CatalogFeed::productsUrl() => Http::response(CatalogFeed::products()),
        ]);
        $this->artisan('catalog:sync')->assertSuccessful();
    }

    private function admin(): User
    {
        $user = User::factory()->create(['phone' => '+995555900011']);
        $user->assignRole('admin');

        return $user;
    }

    private function user(): User
    {
        $user = User::factory()->create(['phone' => '+995555900012']);
        $user->assignRole('user');

        return $user;
    }
}
