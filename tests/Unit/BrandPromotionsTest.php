<?php

namespace Tests\Unit;

use App\Models\BrandPromotion;
use App\Models\Product;
use App\Support\BrandPromotions;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * BrandPromotions::pricing() with an explicit promotions map (no database).
 * Database-backed window boundaries (activeMap) are covered in
 * tests/Feature/BrandPromotionsWindowTest.php.
 */
class BrandPromotionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-03-10 12:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function product(string $price, ?string $brand = 'AJAX'): Product
    {
        return new Product(['price' => $price, 'brand' => $brand]);
    }

    private function promotion(int $percent, string $endsAt = '2026-03-18 12:00:00'): BrandPromotion
    {
        return new BrandPromotion([
            'brand' => 'AJAX',
            'discount_percent' => $percent,
            'starts_at' => Carbon::parse('2026-03-10 12:00:00', 'UTC'),
            'ends_at' => Carbon::parse($endsAt, 'UTC'),
            'is_active' => true,
        ]);
    }

    public function test_no_promotion_returns_only_price(): void
    {
        $this->assertSame(['price' => 90.0], BrandPromotions::pricing($this->product('90.00'), []));
    }

    public function test_active_promotion_shape_and_rounding(): void
    {
        $this->assertSame([
            'price' => 76.5,
            'original_price' => 90.0,
            'discount_percent' => 15,
            'promotion_ends_at' => '2026-03-18T12:00:00.000000Z',
        ], BrandPromotions::pricing($this->product('90.00'), ['AJAX' => $this->promotion(15)]));

        // 33% of 9.99 = 6.6933 -> 6.69
        $this->assertSame(6.69, BrandPromotions::pricing($this->product('9.99'), ['AJAX' => $this->promotion(33)])['price']);
        // 15% off 0.05 => 0.0425 -> 0.04
        $this->assertSame(0.04, BrandPromotions::pricing($this->product('0.05'), ['AJAX' => $this->promotion(15)])['price']);
    }

    public function test_zero_price_products_are_never_discounted(): void
    {
        $this->assertSame(['price' => 0.0], BrandPromotions::pricing($this->product('0.00'), ['AJAX' => $this->promotion(15)]));
    }

    public function test_other_brand_and_null_brand_are_not_discounted(): void
    {
        $promotions = ['AJAX' => $this->promotion(15)];

        $this->assertSame(['price' => 90.0], BrandPromotions::pricing($this->product('90.00', 'Dahua'), $promotions));
        $this->assertSame(['price' => 90.0], BrandPromotions::pricing($this->product('90.00', null), $promotions));
    }

    public function test_promotion_ending_exactly_now_is_not_applied(): void
    {
        $promotions = ['AJAX' => $this->promotion(15, '2026-03-10 12:00:00')];

        $this->assertSame(['price' => 90.0], BrandPromotions::pricing($this->product('90.00'), $promotions));
    }

    public function test_promotion_ending_one_second_later_is_applied(): void
    {
        $promotions = ['AJAX' => $this->promotion(15, '2026-03-10 12:00:01')];

        $this->assertSame(76.5, BrandPromotions::pricing($this->product('90.00'), $promotions)['price']);
    }

    public function test_max_discount_ninety_percent(): void
    {
        $this->assertSame(9.0, BrandPromotions::pricing($this->product('90.00'), ['AJAX' => $this->promotion(90)])['price']);
    }
}
