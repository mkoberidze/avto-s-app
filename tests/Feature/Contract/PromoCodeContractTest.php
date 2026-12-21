<?php

namespace Tests\Feature\Contract;

use App\Models\Order;
use App\Models\PromoCodeVisit;

/**
 * Contract for public promo-code endpoints and the promo edge cases at checkout:
 * GET /api/promo-codes/{code}, POST /api/promo-codes/{code}/visit, POST /api/orders with promo_code.
 */
class PromoCodeContractTest extends ContractTestCase
{
    private const VISITOR_KEY = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private function activePayload(array $overrides = []): array
    {
        return array_merge([
            'id' => 1,
            'code' => 'SAVE10',
            'discount_percent' => 10,
            'duration_days' => 7,
            'applies_to' => 'all',
            'brands' => [],
            'starts_at' => self::FROZEN_ISO,
            'ends_at' => '2026-03-17T12:00:00.000000Z',
            'ended_manually' => false,
            'is_active' => true,
        ], $overrides);
    }

    public function test_show_exact_payload(): void
    {
        $this->makePromoCode();

        $this->getJson('/api/promo-codes/SAVE10')->assertOk()->assertExactJson($this->activePayload());
    }

    public function test_show_is_case_and_whitespace_insensitive(): void
    {
        $this->makePromoCode();

        $this->getJson('/api/promo-codes/save10')->assertOk()->assertJsonPath('code', 'SAVE10');
        $this->getJson('/api/promo-codes/%20Save10%20')->assertOk()->assertJsonPath('code', 'SAVE10');
    }

    public function test_show_brand_scoped_payload(): void
    {
        $this->makePromoCode(['applies_to' => 'brands', 'brands' => ['AJAX', 'Dahua']]);

        $this->getJson('/api/promo-codes/SAVE10')
            ->assertOk()
            ->assertExactJson($this->activePayload(['applies_to' => 'brands', 'brands' => ['AJAX', 'Dahua']]));
    }

    public function test_show_404_shape_for_unknown_not_started_expired_and_ended(): void
    {
        $this->makePromoCode(['code' => 'FUTURE', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(8)]);
        $this->makePromoCode(['code' => 'PAST', 'starts_at' => now()->subDays(8), 'ends_at' => now()->subDay()]);
        $this->makePromoCode(['code' => 'ENDED', 'is_active' => false]);
        // Boundary: ends exactly now => not active (ends_at must be > now).
        $this->makePromoCode(['code' => 'EDGE', 'starts_at' => now()->subDay(), 'ends_at' => now()]);

        foreach (['UNKNOWN', 'FUTURE', 'PAST', 'ENDED', 'EDGE'] as $code) {
            $this->getJson('/api/promo-codes/'.$code)
                ->assertNotFound()
                ->assertExactJson(['message' => 'promo_code_invalid']);
        }
    }

    public function test_show_active_when_starting_exactly_now(): void
    {
        $this->makePromoCode(['starts_at' => now()]);

        $this->getJson('/api/promo-codes/SAVE10')->assertOk();
    }

    public function test_visit_records_once_per_visitor_and_returns_payload(): void
    {
        $this->makePromoCode();

        $this->postJson('/api/promo-codes/save10/visit', ['visitor_key' => self::VISITOR_KEY])
            ->assertOk()
            ->assertExactJson($this->activePayload());
        $this->postJson('/api/promo-codes/save10/visit', ['visitor_key' => strtoupper(self::VISITOR_KEY)])
            ->assertOk();

        $this->assertSame(1, PromoCodeVisit::query()->count());
    }

    public function test_visit_error_shapes(): void
    {
        $this->makePromoCode();

        $this->assertValidationShape($this->postJson('/api/promo-codes/SAVE10/visit', []), ['visitor_key']);
        $this->assertValidationShape(
            $this->postJson('/api/promo-codes/SAVE10/visit', ['visitor_key' => str_repeat('z', 64)]),
            ['visitor_key']
        );

        // Validation runs before the code lookup.
        $this->postJson('/api/promo-codes/NOPE/visit', ['visitor_key' => self::VISITOR_KEY])
            ->assertNotFound()
            ->assertExactJson(['message' => 'promo_code_invalid']);
        $this->assertSame(0, PromoCodeVisit::query()->count());
    }

    public function test_order_with_not_yet_started_promo_code_is_409_promo_code_invalid(): void
    {
        $this->syncFeed();
        $this->actingAsUser();
        $this->makePromoCode(['starts_at' => now()->addHour(), 'ends_at' => now()->addDays(7)]);

        $this->postJson('/api/orders', [
            'customer_name' => 'N',
            'address' => 'A',
            'promo_code' => 'SAVE10',
            'expected_total' => '90.00',
            'items' => [['product_id' => 101, 'quantity' => 1]],
        ])->assertStatus(409)->assertJsonPath('reason', 'promo_code_invalid')->assertJsonPath('current_total', 100);

        $this->assertSame(0, Order::query()->count());
    }

    public function test_order_promo_code_is_case_and_whitespace_insensitive(): void
    {
        $this->syncFeed();
        $this->actingAsUser();
        $this->makePromoCode();

        $this->fakeSms();
        $this->postJson('/api/orders', [
            'customer_name' => 'N',
            'address' => 'A',
            'promo_code' => '  sAvE10 ',
            'expected_total' => '90.00',
            'items' => [['product_id' => 101, 'quantity' => 1]],
        ])->assertCreated()->assertJsonPath('promo_code', 'SAVE10')->assertJsonPath('promo_discount', 10);
    }

    public function test_blank_promo_code_is_ignored(): void
    {
        $this->syncFeed();
        $this->actingAsUser();

        $this->placeOrder(['promo_code' => '   ', 'items' => [['product_id' => 101, 'quantity' => 1]], 'expected_total' => '100.00']);

        $this->assertNull(Order::query()->first()->promo_code);
    }

    /**
     * Current behaviour: a brand-scoped code with NO eligible item in the cart
     * is still accepted; the order is saved with promo_code set and a 0 discount.
     * If the business rule changes (e.g. reject with promo_code_invalid), update this test.
     */
    public function test_brand_scoped_code_with_no_eligible_items_is_accepted_with_zero_discount(): void
    {
        $this->syncFeed();
        $this->actingAsUser();
        $this->makePromoCode(['applies_to' => 'brands', 'brands' => ['AJAX']]);

        $this->fakeSms();
        $this->postJson('/api/orders', [
            'customer_name' => 'N',
            'address' => 'A',
            'promo_code' => 'SAVE10',
            'expected_total' => '100.00',
            'items' => [['product_id' => 101, 'quantity' => 1]], // Hikvision
        ])->assertCreated()
            ->assertJsonPath('promo_code', 'SAVE10')
            ->assertJsonPath('promo_discount', 0)
            ->assertJsonPath('total', 100);

        $item = Order::query()->first()->items()->first();
        $this->assertSame('0.00', (string) $item->promo_discount);
        $this->assertSame('100.00', (string) $item->final_total);
    }

    /**
     * Current behaviour (audit "Low"): a brand promotion and a promo code stack.
     * AJAX 90.00 -15% = 76.50, then -10% code = 68.85 (discount 7.65).
     */
    public function test_brand_promotion_and_promo_code_stack(): void
    {
        $this->syncFeed();
        $this->actingAsUser();
        $this->makeBrandPromotion();
        $this->makePromoCode();

        $this->fakeSms();
        $this->postJson('/api/orders', [
            'customer_name' => 'N',
            'address' => 'A',
            'promo_code' => 'SAVE10',
            'expected_total' => '68.85',
            'items' => [['product_id' => 108, 'quantity' => 1]],
        ])->assertCreated()->assertJsonPath('total', 68.85)->assertJsonPath('promo_discount', 7.65);
    }

    public function test_promo_line_discounts_sum_to_order_discount(): void
    {
        $this->syncFeed();
        $this->actingAsUser();
        $this->makePromoCode(['discount_percent' => 7]);

        // 3 x 100.00 + 1 x 76.50? no promotion here: 3 x 100 + 1 x 90 + 1 x 16 = 406.00
        // 7% of 406.00 = 28.42; total 377.58
        $this->fakeSms();
        $this->postJson('/api/orders', [
            'customer_name' => 'N',
            'address' => 'A',
            'promo_code' => 'SAVE10',
            'expected_total' => '377.58',
            'items' => [
                ['product_id' => 101, 'quantity' => 3],
                ['product_id' => 108, 'quantity' => 1],
                ['product_id' => 110, 'quantity' => 1],
            ],
        ])->assertCreated()->assertJsonPath('promo_discount', 28.42);

        $order = Order::query()->with('items')->first();
        $lineDiscountCents = $order->items->sum(fn ($item) => (int) round((float) $item->promo_discount * 100));
        $finalCents = $order->items->sum(fn ($item) => (int) round((float) $item->final_total * 100));
        $this->assertSame(2842, $lineDiscountCents);
        $this->assertSame(37758, $finalCents);
        $this->assertSame(
            ['21.00', '6.30', '1.12'],
            $order->items->sortBy('id')->pluck('promo_discount')->map(fn ($v) => (string) $v)->values()->all()
        );
    }
}
