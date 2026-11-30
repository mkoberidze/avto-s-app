<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Ichtrojan\Otp\Otp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\Fixtures\CatalogFeed;
use Tests\TestCase;

class AdminCatalogTest extends TestCase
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

    public function test_guest_gets_401_on_admin_products(): void
    {
        $this->getJson('/api/admin/products')->assertUnauthorized();
    }

    public function test_user_gets_403_on_admin_products(): void
    {
        Sanctum::actingAs($this->user());
        $this->getJson('/api/admin/products')->assertForbidden();
    }

    public function test_admin_gets_200_on_admin_products(): void
    {
        $this->syncFeed();
        Sanctum::actingAs($this->admin());
        $this->getJson('/api/admin/products')->assertOk()->assertJsonStructure(['products', 'total', 'page', 'per_page']);
    }

    public function test_only_admins_can_trigger_catalog_sync(): void
    {
        $this->postJson('/api/admin/catalog/sync')->assertUnauthorized();

        Sanctum::actingAs($this->user());
        $this->postJson('/api/admin/catalog/sync')->assertForbidden();
    }

    public function test_admin_can_trigger_catalog_sync_and_get_command_output(): void
    {
        Http::fake([
            CatalogFeed::categoriesUrl() => Http::response(CatalogFeed::categories()),
            CatalogFeed::productsUrl() => Http::response(CatalogFeed::products()),
        ]);
        Sanctum::actingAs($this->admin());

        $this->postJson('/api/admin/catalog/sync')
            ->assertOk()
            ->assertJsonPath('message', 'Catalog sync completed.')
            ->assertJsonPath('output', fn ($output) => str_contains($output, 'products upserted: 12'));

        $this->assertSame(12, Product::query()->count());
    }

    public function test_admin_catalog_sync_reports_feed_failure(): void
    {
        Http::fake([
            CatalogFeed::categoriesUrl() => Http::response([], 503),
        ]);
        Sanctum::actingAs($this->admin());

        $this->postJson('/api/admin/catalog/sync')
            ->assertStatus(502)
            ->assertJsonPath('message', 'Catalog sync failed.')
            ->assertJsonPath('output', fn ($output) => str_contains($output, 'Failed to fetch categories: HTTP request returned status code 503'));

        $this->assertSame(0, Product::query()->count());
    }

    public function test_admin_can_start_and_end_a_brand_promotion(): void
    {
        $this->syncFeed();
        Sanctum::actingAs($this->admin());

        $response = $this->postJson('/api/admin/promotions', [
            'brand' => 'AJAX',
            'discount_percent' => 15,
            'duration_days' => 8,
        ])->assertOk()
            ->assertJsonPath('brand', 'AJAX')
            ->assertJsonPath('discount_percent', 15)
            ->assertJsonPath('duration_days', 8)
            ->assertJsonPath('is_active', true);

        $this->patchJson('/api/admin/promotions/'.$response->json('id').'/end')
            ->assertOk()
            ->assertJsonPath('is_active', false);
    }

    public function test_non_admin_cannot_manage_brand_promotions(): void
    {
        Sanctum::actingAs($this->user());

        $this->getJson('/api/admin/promotions')->assertForbidden();
        $this->getJson('/api/admin/promo-codes')->assertForbidden();
    }

    public function test_admin_can_create_and_end_a_promo_code(): void
    {
        Sanctum::actingAs($this->admin());

        $response = $this->postJson('/api/admin/promo-codes', [
            'code' => 'saechvo10',
            'discount_percent' => 10,
            'duration_days' => 7,
            'applies_to' => 'all',
            'brands' => [],
        ])->assertCreated()
            ->assertJsonPath('code', 'SAECHVO10')
            ->assertJsonPath('discount_percent', 10)
            ->assertJsonPath('applies_to', 'all')
            ->assertJsonPath('duration_days', 7)
            ->assertJsonPath('is_active', true);

        $this->getJson('/api/promo-codes/saechvo10')
            ->assertOk()
            ->assertJsonPath('code', 'SAECHVO10');
        $this->postJson('/api/promo-codes/saechvo10/visit', ['visitor_key' => str_repeat('b', 64)])
            ->assertOk();

        $this->patchJson('/api/admin/promo-codes/'.$response->json('id').'/end')
            ->assertOk()
            ->assertJsonPath('is_active', false);

        $this->getJson('/api/promo-codes/saechvo10')->assertNotFound();
    }

    public function test_promo_codes_are_admin_only_and_must_be_unique(): void
    {
        $this->getJson('/api/admin/promo-codes')->assertUnauthorized();

        Sanctum::actingAs($this->user());
        $this->postJson('/api/admin/promo-codes', [
            'code' => 'SAVE10',
            'discount_percent' => 10,
            'duration_days' => 7,
            'applies_to' => 'all',
        ])->assertForbidden();

        Sanctum::actingAs($this->admin());
        $payload = [
            'code' => 'SAVE10',
            'discount_percent' => 10,
            'duration_days' => 7,
            'applies_to' => 'all',
        ];
        $this->postJson('/api/admin/promo-codes', $payload)->assertCreated();
        $this->postJson('/api/admin/promo-codes', array_merge($payload, ['code' => 'save10']))->assertUnprocessable();
        $this->postJson('/api/admin/promo-codes', array_merge($payload, ['code' => 'bad/code']))->assertUnprocessable();
        $this->postJson('/api/admin/promo-codes', array_merge($payload, ['code' => 'products']))->assertUnprocessable();
        $this->postJson('/api/admin/promo-codes', array_merge($payload, ['code' => 'admin']))->assertUnprocessable();
        $this->postJson('/api/promo-codes/SAVE10/visit', ['visitor_key' => str_repeat('a', 64)])->assertOk();
        $this->getJson('/api/admin/promo-codes')->assertOk()
            ->assertJsonPath('promo_codes.0.statistics.link_visits', 1)
            ->assertJsonPath('promo_codes.0.statistics.orders_completed', 0)
            ->assertJsonPath('promo_codes.0.statistics.link_conversion_rate', 0)
            ->assertJsonPath('visit_tracking_note', fn ($note) => str_contains($note, 'historical visit data is unavailable'));
    }

    public function test_admin_can_create_promo_code_for_selected_brands_only(): void
    {
        $this->syncFeed();
        Sanctum::actingAs($this->admin());

        $this->postJson('/api/admin/promo-codes', [
            'code' => 'AJAX10',
            'discount_percent' => 10,
            'duration_days' => 8,
            'applies_to' => 'brands',
            'brands' => ['AJAX', 'Hikvision'],
        ])->assertCreated()
            ->assertJsonPath('applies_to', 'brands')
            ->assertJsonPath('brands.0', 'AJAX')
            ->assertJsonPath('brands.1', 'Hikvision');

        $this->postJson('/api/admin/promo-codes', [
            'code' => 'INVALIDBRAND',
            'discount_percent' => 10,
            'duration_days' => 8,
            'applies_to' => 'brands',
            'brands' => ['Not a real brand'],
        ])->assertUnprocessable();
    }

    public function test_admin_otp_login_returns_admin_role_only(): void
    {
        $admin = $this->admin();
        $otp = (new Otp)->generate($admin->phone, 'numeric', 6, 10);

        $this->postJson('/api/auth/otp/verify', [
            'phone' => $admin->phone,
            'otp' => $otp->token,
        ])->assertOk()->assertJsonPath('user.role', 'admin');

        $fresh = $admin->fresh();
        $this->assertTrue($fresh->hasRole('admin'));
        $this->assertFalse($fresh->hasRole('user'));
        $this->assertSame(['admin'], $fresh->getRoleNames()->all());

        Sanctum::actingAs($fresh);
        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.role', 'admin');
    }

    public function test_regular_otp_login_still_assigns_user(): void
    {
        $user = User::factory()->create(['phone' => '+995555000099']);
        $otp = (new Otp)->generate($user->phone, 'numeric', 6, 10);

        $this->postJson('/api/auth/otp/verify', [
            'phone' => $user->phone,
            'otp' => $otp->token,
        ])->assertOk()->assertJsonPath('user.role', 'user');

        $this->assertTrue($user->fresh()->hasRole('user'));
        $this->assertFalse($user->fresh()->hasRole('admin'));
    }

    public function test_admin_products_list_filters_and_includes_hidden(): void
    {
        $this->syncFeed();
        Product::query()->whereKey(101)->update([
            'is_hidden' => true,
            'is_featured' => true,
            'name_ka' => 'დამალული კამერა',
        ]);
        Product::query()->whereKey(102)->update(['in_feed' => false]);

        Sanctum::actingAs($this->admin());

        $all = $this->getJson('/api/admin/products?per_page=100')->assertOk()->json();
        $this->assertSame(12, $all['total']);
        $hidden = collect($all['products'])->firstWhere('id', '101');
        $this->assertTrue($hidden['is_hidden']);
        $this->assertArrayNotHasKey('has_en', $hidden);
        $this->assertArrayNotHasKey('translations', $hidden);

        $this->assertSame(1, $this->getJson('/api/admin/products?status=hidden')->json('total'));
        $this->assertSame(1, $this->getJson('/api/admin/products?status=gone')->json('total'));
        $this->assertSame(1, $this->getJson('/api/admin/products?featured=1')->json('total'));
        $this->assertSame(1, $this->getJson('/api/admin/products?q='.urlencode('დამალული'))->json('total'));
        $this->assertGreaterThanOrEqual(1, $this->getJson('/api/admin/products?category_id=32')->json('total'));
        $this->assertSame(4, $this->getJson('/api/admin/products?brand=Hikvision')->json('total'));
    }

    public function test_admin_product_update_allows_only_owned_fields(): void
    {
        $this->syncFeed();
        Sanctum::actingAs($this->admin());

        $this->putJson('/api/admin/products/101', ['price' => 1])->assertStatus(422);
        $this->putJson('/api/admin/products/101', [
            'translations' => ['en' => ['name' => 'New EN']],
        ])->assertStatus(422);

        $updated = $this->putJson('/api/admin/products/101', [
            'is_hidden' => true,
            'is_featured' => true,
        ])->assertOk()->json();

        $this->assertTrue($updated['is_hidden']);
        $this->assertTrue($updated['is_featured']);
        $this->assertArrayNotHasKey('translations', $updated);
        $this->assertSame('IP camera A', $updated['name_ka']);
        $this->assertEquals(100, $updated['price']);

        $this->artisan('catalog:sync')->assertSuccessful();
        $product = Product::query()->find(101);
        $this->assertTrue($product->is_hidden);
        $this->assertTrue($product->is_featured);
    }

    public function test_admin_product_detail_includes_hidden_and_out_of_feed(): void
    {
        $this->syncFeed();
        Product::query()->whereKey(102)->update(['is_hidden' => true, 'in_feed' => false]);
        Sanctum::actingAs($this->admin());
        $this->getJson('/api/admin/products/102')->assertOk()
            ->assertJsonPath('id', '102')
            ->assertJsonPath('is_hidden', true)
            ->assertJsonPath('in_feed', false);
    }

    public function test_admin_categories_and_update_rules(): void
    {
        $this->syncFeed();
        Product::query()->whereKey(101)->update(['is_hidden' => true]);
        Sanctum::actingAs($this->admin());

        $list = $this->getJson('/api/admin/categories')->assertOk()->json();
        $cctv = collect($list)->firstWhere('id', '32');
        $this->assertSame('ვიდეო მეთვალყურეობა', $cctv['name_ka']);
        $this->assertGreaterThanOrEqual(4, $cctv['product_count']);

        $this->putJson('/api/admin/categories/32', ['name_ka' => 'Nope'])->assertStatus(422);

        $this->putJson('/api/admin/categories/32', [
            'translations' => ['en' => ['name' => 'CCTV']],
        ])->assertStatus(422);

        $updated = $this->putJson('/api/admin/categories/32', [
            'is_hidden' => true,
            'nav_order' => 1,
        ])->assertOk()->json();

        $this->assertTrue($updated['is_hidden']);
        $this->assertSame(1, $updated['nav_order']);
        $this->assertArrayNotHasKey('translations', $updated);

        $this->putJson('/api/admin/categories/32', ['nav_order' => null])->assertOk()->assertJsonPath('nav_order', null);
    }

    public function test_settings_accept_contact_keys_and_ignore_legacy_carousel_data(): void
    {
        Sanctum::actingAs($this->admin());
        Setting::set('carousel_images', json_encode(['https://example.com/a.jpg']));

        $get = $this->getJson('/api/settings')->assertOk()->json();
        $this->assertSame('', $get['store_name']);
        $this->assertArrayNotHasKey('carousel_images', $get);
        $this->postJson('/api/admin/settings/upload-carousel')->assertNotFound();

        $this->postJson('/api/admin/settings', ['unknown_key' => 'x'])->assertStatus(422);

        $saved = $this->postJson('/api/admin/settings', [
            'store_name' => 'Sentra',
            'contact_email' => 'shop@sentra.ge',
            'phone' => '+995 32 2 11 22 33',
            'address' => 'Tbilisi',
            'delivery_note' => 'Call first',
        ])->assertOk()->json();

        $this->postJson('/api/admin/settings', ['carousel_images' => []])->assertStatus(422);
        $this->assertSame('Sentra', $saved['store_name']);
        $this->assertSame('shop@sentra.ge', $saved['contact_email']);
        $this->assertSame('Tbilisi', $saved['address']);
        $this->assertArrayNotHasKey('carousel_images', $saved);

        $public = $this->getJson('/api/settings')->json();
        $this->assertSame('Sentra', $public['store_name']);
        $this->assertSame('+995 32 2 11 22 33', $public['phone']);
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
        $user = User::factory()->create(['phone' => '+995555000001']);
        $user->assignRole('admin');

        return $user;
    }

    private function user(): User
    {
        $user = User::factory()->create(['phone' => '+995555000002']);
        $user->assignRole('user');

        return $user;
    }
}
