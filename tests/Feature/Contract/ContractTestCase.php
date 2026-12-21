<?php

namespace Tests\Feature\Contract;

use App\Models\BrandPromotion;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\Fixtures\CatalogFeed;
use Tests\TestCase;

/**
 * Base class for API contract tests.
 *
 * These tests pin the exact JSON shapes the SPA depends on, so the controller
 * refactor (Form Requests, API Resources, Policies, services) can be done
 * without silently changing the API. If a test here fails after a refactor,
 * the API contract changed: either revert the change or update the frontend
 * and this test together, on purpose.
 *
 * Time is frozen at FROZEN_NOW so timestamps can be asserted exactly.
 */
abstract class ContractTestCase extends TestCase
{
    use RefreshDatabase;

    protected const FROZEN_NOW = '2026-03-10 12:00:00';

    protected const FROZEN_ISO = '2026-03-10T12:00:00.000000Z';

    protected function setUp(): void
    {
        putenv('DB_CONNECTION=sqlite');
        putenv('DB_DATABASE=:memory:');
        $_ENV['DB_CONNECTION'] = 'sqlite';
        $_ENV['DB_DATABASE'] = ':memory:';
        $_SERVER['DB_CONNECTION'] = 'sqlite';
        $_SERVER['DB_DATABASE'] = ':memory:';

        parent::setUp();

        $this->travelTo(Carbon::parse(self::FROZEN_NOW, 'UTC'));

        config([
            'catalog.products_url' => CatalogFeed::productsUrl(),
            'catalog.categories_url' => CatalogFeed::categoriesUrl(),
            'services.ubill.api_key' => 'test-key',
            'services.ubill.brand_id' => '1',
            'admin.phones' => [],
            'admin.phone' => '',
            'admin.otp' => '',
        ]);

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
        Storage::fake('public');
        Storage::fake('local');
    }

    protected function syncFeed(?array $products = null, ?array $categories = null): void
    {
        Http::fake([
            CatalogFeed::categoriesUrl() => Http::response($categories ?? CatalogFeed::categories()),
            CatalogFeed::productsUrl() => Http::response($products ?? CatalogFeed::products()),
            'https://api.ubill.dev/*' => Http::response('ok', 200),
        ]);
        $this->artisan('catalog:sync')->assertSuccessful();
    }

    protected function fakeSms(): void
    {
        Http::fake(['https://api.ubill.dev/*' => Http::response('ok', 200)]);
    }

    protected function makeUser(string $phone = '+995555000002', ?string $name = 'Nika'): User
    {
        $user = User::factory()->create(['phone' => $phone, 'name' => $name]);
        $user->assignRole('user');

        return $user;
    }

    protected function makeAdmin(string $phone = '+995555000003'): User
    {
        $admin = User::factory()->create(['phone' => $phone, 'name' => 'Admin']);
        $admin->assignRole('admin');

        return $admin;
    }

    protected function actingAsUser(?User $user = null): User
    {
        $user ??= $this->makeUser();
        Sanctum::actingAs($user);

        return $user;
    }

    protected function actingAsAdmin(): User
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        return $admin;
    }

    /**
     * Places a real order through the API (product 101 = 100.00 GEL, product 108 = 90.00 GEL).
     */
    protected function placeOrder(array $overrides = []): array
    {
        $this->fakeSms();

        return $this->postJson('/api/orders', array_merge([
            'customer_name' => 'Nika',
            'address' => 'Tbilisi, Rustaveli 1',
            'comment' => 'Call first',
            'expected_total' => '290.00',
            'items' => [
                ['product_id' => 101, 'quantity' => 2],
                ['product_id' => 108, 'quantity' => 1],
            ],
        ], $overrides))->assertCreated()->json();
    }

    protected function makePromoCode(array $overrides = []): PromoCode
    {
        $startsAt = now();

        return PromoCode::query()->create(array_merge([
            'code' => 'SAVE10',
            'discount_percent' => 10,
            'duration_days' => 7,
            'applies_to' => 'all',
            'brands' => null,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addDays(7),
            'is_active' => true,
        ], $overrides));
    }

    protected function makeBrandPromotion(array $overrides = []): BrandPromotion
    {
        $startsAt = now();

        return BrandPromotion::query()->create(array_merge([
            'brand' => 'AJAX',
            'discount_percent' => 15,
            'duration_days' => 8,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addDays(8),
            'is_active' => true,
        ], $overrides));
    }

    protected function makeContactMessage(array $overrides = []): ContactMessage
    {
        return ContactMessage::query()->create(array_merge([
            'name' => 'Giorgi',
            'phone' => '+995555123456',
            'email' => 'g@example.com',
            'message' => 'Hello there',
            'handled' => false,
            'ip' => '127.0.0.1',
        ], $overrides));
    }

    protected function orderRow(int $id): Order
    {
        return Order::query()->findOrFail($id);
    }

    /**
     * Laravel's standard 422 validation error body.
     */
    protected function assertValidationShape($response, array $fields): void
    {
        $response->assertStatus(422)->assertJsonStructure(['message', 'errors']);
        $this->assertIsString($response->json('message'));
        $errors = $response->json('errors');
        foreach ($fields as $field) {
            // Read keys directly: field names like "items.0.quantity" contain dots.
            $this->assertArrayHasKey($field, $errors);
            $this->assertIsArray($errors[$field]);
            $this->assertIsString($errors[$field][0]);
        }
    }
}
