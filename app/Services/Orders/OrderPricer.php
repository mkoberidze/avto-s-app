<?php

namespace App\Services\Orders;

use App\Models\Product;
use App\Models\PromoCode;
use App\Support\BrandPromotions;
use App\Support\Money;

class OrderPricer
{
    public const UNAVAILABLE_NOT_FOUND = 'not_found';

    public const UNAVAILABLE_OUT_OF_STOCK = 'out_of_stock';

    public const UNAVAILABLE_PRICE_ON_REQUEST = 'price_on_request';

    /**
     * @param  array<int, int>  $quantities  product id => quantity, in cart order
     */
    public function quote(array $quantities, ?PromoCode $promoCode = null): OrderQuote
    {
        $products = Product::query()->whereIn('id', array_keys($quantities))->get()->keyBy('id');
        $promotions = BrandPromotions::activeMap();

        $lines = [];
        $unavailable = [];
        foreach ($quantities as $productId => $quantity) {
            $product = $products->get($productId);
            $reason = $this->unavailableReason($product);
            if ($reason !== null) {
                $unavailable[] = ['product_id' => (string) $productId, 'reason' => $reason];

                continue;
            }

            $lines[] = new QuoteLine(
                product: $product,
                quantity: $quantity,
                unitPriceCents: Money::toCents(BrandPromotions::pricing($product, $promotions)['price']),
                promoEligible: $promoCode?->appliesToBrand($product->brand) ?? true,
            );
        }

        return new OrderQuote($lines, $unavailable, $promoCode);
    }

    private function unavailableReason(?Product $product): ?string
    {
        return match (true) {
            $product === null || ! $product->isVisible() => self::UNAVAILABLE_NOT_FOUND,
            ! $product->in_stock => self::UNAVAILABLE_OUT_OF_STOCK,
            ! $product->isPriced() => self::UNAVAILABLE_PRICE_ON_REQUEST,
            default => null,
        };
    }
}
