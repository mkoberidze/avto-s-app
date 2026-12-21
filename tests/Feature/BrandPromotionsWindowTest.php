<?php

namespace Tests\Feature;

use App\Models\BrandPromotion;
use App\Support\BrandPromotions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * BrandPromotions::activeMap() window boundaries: starts_at <= now < ends_at and is_active.
 */
class BrandPromotionsWindowTest extends TestCase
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
        $this->travelTo(Carbon::parse('2026-03-10 12:00:00', 'UTC'));
    }

    private function promo(string $brand, string $starts, string $ends, bool $active = true): void
    {
        BrandPromotion::query()->create([
            'brand' => $brand,
            'discount_percent' => 10,
            'duration_days' => 1,
            'starts_at' => Carbon::parse($starts, 'UTC'),
            'ends_at' => Carbon::parse($ends, 'UTC'),
            'is_active' => $active,
        ]);
    }

    public function test_window_boundaries(): void
    {
        $this->promo('STARTS_NOW', '2026-03-10 12:00:00', '2026-03-11 12:00:00');
        $this->promo('ENDS_NOW', '2026-03-09 12:00:00', '2026-03-10 12:00:00');
        $this->promo('ENDS_LATER', '2026-03-09 12:00:00', '2026-03-10 12:00:01');
        $this->promo('FUTURE', '2026-03-10 12:00:01', '2026-03-11 12:00:00');
        $this->promo('INACTIVE', '2026-03-09 12:00:00', '2026-03-11 12:00:00', false);

        $keys = array_keys(BrandPromotions::activeMap());
        sort($keys);

        $this->assertSame(['ENDS_LATER', 'STARTS_NOW'], $keys);
    }

    public function test_promotion_expires_as_time_passes(): void
    {
        $this->promo('AJAX', '2026-03-10 12:00:00', '2026-03-10 13:00:00');
        $this->assertArrayHasKey('AJAX', BrandPromotions::activeMap());

        $this->travelTo(Carbon::parse('2026-03-10 13:00:00', 'UTC'));
        $this->assertSame([], BrandPromotions::activeMap());
    }
}
