<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\Fixtures\CatalogFeed;
use Tests\TestCase;

class CatalogFeedProxyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'catalog.categories_url' => CatalogFeed::categoriesUrl(),
            'catalog.products_url' => CatalogFeed::productsUrl(),
            'catalog.proxy.username' => 'sync-client',
            'catalog.proxy.password' => 'test-only-password',
        ]);
    }

    public function test_proxy_is_disabled_without_credentials(): void
    {
        config([
            'catalog.proxy.username' => '',
            'catalog.proxy.password' => '',
        ]);

        $this->withBasicAuth('sync-client', 'test-only-password')
            ->getJson('/api/catalog-feed/categories')
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_proxy_rejects_missing_or_incorrect_credentials(): void
    {
        $this->getJson('/api/catalog-feed/categories')
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Basic realm="Catalog feed", charset="UTF-8"');

        $this->withBasicAuth('sync-client', 'wrong-password')
            ->getJson('/api/catalog-feed/categories')
            ->assertUnauthorized();

        Http::assertNothingSent();
    }

    public function test_authenticated_proxy_returns_upstream_json(): void
    {
        Http::fake([
            CatalogFeed::categoriesUrl() => Http::response(CatalogFeed::categories()),
        ]);

        $this->withBasicAuth('sync-client', 'test-only-password')
            ->getJson('/api/catalog-feed/categories')
            ->assertOk()
            ->assertExactJson(CatalogFeed::categories());

        Http::assertSent(fn ($request) => $request->url() === CatalogFeed::categoriesUrl());
    }

    public function test_proxy_reports_upstream_failure_without_returning_error_body(): void
    {
        Http::fake([
            CatalogFeed::categoriesUrl() => Http::response('upstream details', 404),
        ]);

        $this->withBasicAuth('sync-client', 'test-only-password')
            ->getJson('/api/catalog-feed/categories')
            ->assertStatus(502)
            ->assertJsonPath('message', 'Upstream categories feed returned HTTP 404.');

        Http::assertSent(fn ($request) => $request->url() === CatalogFeed::categoriesUrl());
    }
}
