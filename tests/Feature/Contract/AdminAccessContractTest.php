<?php

namespace Tests\Feature\Contract;

use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every /api/admin route must reject guests (401) and signed-in non-admins (403),
 * and a rejected write must not change anything.
 */
class AdminAccessContractTest extends ContractTestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: array}>
     */
    public static function adminRoutes(): array
    {
        return [
            'POST catalog/sync' => ['POST', '/api/admin/catalog/sync', []],
            'POST settings/upload-logo' => ['POST', '/api/admin/settings/upload-logo', ['logo' => 'FILE']],
            'POST settings/upload-favicon' => ['POST', '/api/admin/settings/upload-favicon', ['favicon' => 'FILE']],
            'GET settings' => ['GET', '/api/admin/settings', []],
            'POST settings' => ['POST', '/api/admin/settings', ['store_name' => 'HACKED']],
            'GET products' => ['GET', '/api/admin/products', []],
            'GET products/{id}' => ['GET', '/api/admin/products/101', []],
            'PUT products/{id}' => ['PUT', '/api/admin/products/101', ['is_hidden' => true]],
            'GET categories' => ['GET', '/api/admin/categories', []],
            'PUT categories/{id}' => ['PUT', '/api/admin/categories/32', ['is_hidden' => true]],
            'GET dashboard' => ['GET', '/api/admin/dashboard', []],
            'GET orders' => ['GET', '/api/admin/orders', []],
            'GET orders/{id}' => ['GET', '/api/admin/orders/1', []],
            'GET orders/{id}/attachment' => ['GET', '/api/admin/orders/1/attachment', []],
            'PATCH orders/{id}' => ['PATCH', '/api/admin/orders/1', ['status' => 'completed']],
            'GET messages' => ['GET', '/api/admin/messages', []],
            'PATCH messages/{id}' => ['PATCH', '/api/admin/messages/1', ['handled' => true]],
            'GET promotions' => ['GET', '/api/admin/promotions', []],
            'POST promotions' => ['POST', '/api/admin/promotions', ['brand' => 'AJAX', 'discount_percent' => 10, 'duration_days' => 7]],
            'PATCH promotions/{id}/end' => ['PATCH', '/api/admin/promotions/1/end', []],
            'GET promo-codes' => ['GET', '/api/admin/promo-codes', []],
            'POST promo-codes' => ['POST', '/api/admin/promo-codes', ['code' => 'HACK', 'discount_percent' => 90, 'duration_days' => 30, 'applies_to' => 'all']],
            'PATCH promo-codes/{id}/end' => ['PATCH', '/api/admin/promo-codes/1/end', []],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncFeed();
        $this->actingAsUser($this->makeUser('+995555000077', 'Customer'));
        $this->placeOrder();
        $this->makeContactMessage();
        $this->makeBrandPromotion();
        $this->makePromoCode();
        Setting::set('store_name', 'SENTRA');
        $this->app['auth']->forgetGuards();
    }

    private function send(string $method, string $uri, array $payload)
    {
        foreach ($payload as $key => $value) {
            if ($value === 'FILE') {
                $payload[$key] = UploadedFile::fake()->image('x.png', 10, 10);
            }
        }

        return $this->json($method, $uri, $payload);
    }

    #[DataProvider('adminRoutes')]
    public function test_guest_gets_401(string $method, string $uri, array $payload): void
    {
        $this->send($method, $uri, $payload)
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);

        $this->assertNothingChanged();
    }

    #[DataProvider('adminRoutes')]
    public function test_non_admin_gets_403(string $method, string $uri, array $payload): void
    {
        $this->actingAsUser($this->makeUser('+995555000088', 'Not admin'));

        $response = $this->send($method, $uri, $payload)->assertForbidden();
        $this->assertIsString($response->json('message'));

        $this->assertNothingChanged();
    }

    public function test_every_admin_route_is_covered_by_the_provider(): void
    {
        $covered = collect(self::adminRoutes())
            ->map(fn (array $row) => $row[0].' '.preg_replace('/\/\d+(?=\/|$)/', '/{id}', $row[1]))
            ->sort()->values()->all();

        $registered = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/admin/'))
            ->flatMap(fn ($route) => collect($route->methods())
                ->reject(fn ($m) => $m === 'HEAD')
                // Placeholder names may change with route-model binding ({id} -> {order}).
                ->map(fn ($m) => $m.' /'.preg_replace('/\{[^}]+\}/', '{id}', $route->uri())))
            ->sort()->values()->all();

        $this->assertSame($registered, $covered, 'A new admin route was added: add it to adminRoutes().');
    }

    private function assertNothingChanged(): void
    {
        $this->assertSame('new', Order::query()->find(1)->getRawOriginal('status'));
        $this->assertFalse((bool) Product::query()->find(101)->is_hidden);
        $this->assertSame('SENTRA', Setting::get('store_name'));
        $this->assertNull(Setting::get('logo_url'));
        $this->assertNull(Setting::get('favicon_url'));
        $this->assertDatabaseMissing('promo_codes', ['code' => 'HACK']);
        $this->assertDatabaseHas('promo_codes', ['code' => 'SAVE10', 'is_active' => true]);
        $this->assertDatabaseHas('brand_promotions', ['brand' => 'AJAX', 'is_active' => true, 'discount_percent' => 15]);
        $this->assertDatabaseHas('contact_messages', ['id' => 1, 'handled' => false]);
        $this->assertDatabaseHas('categories', ['id' => 32, 'is_hidden' => false]);
        $this->assertSame([], \Illuminate\Support\Facades\Storage::disk('public')->allFiles());
    }
}
