<?php

namespace App\Support;

use App\Models\BrandPromotion;
use App\Models\Product;

class BrandPromotions
{
    /**
     * Currently active promotions keyed by brand.
     *
     * @return array<string, BrandPromotion>
     */
    public static function activeMap(): array
    {
        return BrandPromotion::query()->active()->get()->keyBy('brand')->all();
    }

    /**
     * Price of a product after its brand promotion. Only priced products
     * (price > 0) are discounted.
     *
     * @param  array<string, BrandPromotion>|null  $promotions
     * @return array{price: float, original_price?: float, discount_percent?: int, promotion_ends_at?: string}
     */
    public static function pricing(Product $product, ?array $promotions = null): array
    {
        $price = Money::toFloat($product->price);
        $promotions ??= self::activeMap();
        $promotion = $promotions[$product->brand] ?? null;

        if (! $product->isPriced() || ! $promotion || $promotion->ends_at->lte(now())) {
            return ['price' => $price];
        }

        return [
            'price' => round($price * (100 - $promotion->discount_percent) / 100, 2),
            'original_price' => $price,
            'discount_percent' => $promotion->discount_percent,
            'promotion_ends_at' => $promotion->ends_at->toISOString(),
        ];
    }
}
