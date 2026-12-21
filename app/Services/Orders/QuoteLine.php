<?php

namespace App\Services\Orders;

use App\Models\Product;

/**
 * One priced order line. Money in integer cents.
 */
final class QuoteLine
{
    public function __construct(
        public readonly Product $product,
        public readonly int $quantity,
        public readonly int $unitPriceCents,
        public readonly bool $promoEligible,
    ) {}

    public function totalCents(): int
    {
        return $this->unitPriceCents * $this->quantity;
    }
}
