<?php

namespace Tests\Feature\Contract;

use App\Models\ContactMessage;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\CatalogFeed;

/**
 * Contract for POST /api/contact and the catalog feed proxy (/api/catalog-feed/*).
 */
class MiscContractTest extends ContractTestCase
{
    public function test_contact_success_exact_shape_and_stored_row(): void
    {
        $this->fakeSms();

        $this->postJson('/api/contact', [
            'name' => '  Giorgi ',
            'phone' => '555 12 34 56',
            'email' => '',
            'message' => 'Need a quote please',
        ])->assertCreated()->assertExactJson(['status' => 'ok']);

        $row = ContactMessage::query()->firstOrFail();
        $this->assertSame('Giorgi', $row->name);
        $this->assertSame('+995555123456', $row->phone);
        $this->assertNull($row->email);
        $this->assertFalse((bool) $row->handled);
    }

    public function test_contact_validation_shapes(): void
    {
        $this->assertValidationShape($this->postJson('/api/contact', []), ['name', 'phone', 'message']);
        $this->assertValidationShape($this->postJson('/api/contact', [
            'name' => 'G', 'phone' => '+15551234567', 'message' => 'Hello there',
        ]), ['phone']);
        $this->assertValidationShape($this->postJson('/api/contact', [
            'name' => 'G', 'phone' => '555123456', 'message' => 'hi',
        ]), ['message']);
    }

    public function test_contact_honeypot_returns_success_shape_but_stores_nothing(): void
    {
        $this->postJson('/api/contact', ['website' => 'http://spam', 'name' => 'x'])
            ->assertCreated()
            ->assertExactJson(['status' => 'ok']);

        $this->assertSame(0, ContactMessage::query()->count());
    }

    public function test_contact_429_shape(): void
    {
        $this->fakeSms();
        $payload = ['name' => 'G', 'phone' => '555123456', 'message' => 'Hello there'];
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/contact', $payload)->assertCreated();
        }

        $this->postJson('/api/contact', $payload)
            ->assertStatus(429)
            ->assertJsonPath('message', 'too_many_attempts')
            ->assertJsonStructure(['message', 'retry_after'])
            ->assertHeader('Retry-After');
    }

    public function test_feed_proxy_shapes(): void
    {
        // Disabled (no credentials configured) => plain 404.
        $this->getJson('/api/catalog-feed/products')->assertNotFound();

        config(['catalog.proxy.username' => 'sync', 'catalog.proxy.password' => 'secret']);
        Http::fake([
            CatalogFeed::categoriesUrl() => Http::response(CatalogFeed::categories()),
            CatalogFeed::productsUrl() => Http::response('nope', 500),
        ]);

        $this->getJson('/api/catalog-feed/categories')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthorized'])
            ->assertHeader('WWW-Authenticate');

        $auth = ['Authorization' => 'Basic '.base64_encode('sync:secret')];
        $this->getJson('/api/catalog-feed/categories', $auth)->assertOk()->assertExactJson(CatalogFeed::categories());
        $this->getJson('/api/catalog-feed/products', $auth)
            ->assertStatus(502)
            ->assertExactJson(['message' => 'Upstream products feed returned HTTP 500.']);
    }
}
