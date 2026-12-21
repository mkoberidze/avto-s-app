<?php

namespace App\Services\Orders;

use App\Models\PromoCode;
use App\Support\Money;
use App\Support\PromoDiscountAllocator;

/**
 * Server-side price of a cart: lines, subtotal, promo discount and total,
 * plus the products that can't be ordered.
 */
final class OrderQuote
{
    /**
     * @param  list<QuoteLine>  $lines
     * @param  list<array{product_id: string, reason: string}>  $unavailable
     */
    public function __construct(
        public readonly array $lines,
        public readonly array $unavailable,
        public readonly ?PromoCode $promoCode,
    ) {}

    public function hasUnavailableItems(): bool
    {
        return $this->unavailable !== [];
    }

    public function subtotalCents(): int
    {
        return array_sum(array_map(fn (QuoteLine $line) => $line->totalCents(), $this->lines));
    }

    /**
     * The promo percentage of the eligible lines, rounded once at order level.
     */
    public function discountCents(): int
    {
        if (! $this->promoCode) {
            return 0;
        }

        $eligible = array_sum(array_map(
            fn (QuoteLine $line) => $line->promoEligible ? $line->totalCents() : 0,
            $this->lines
        ));

        return intdiv($eligible * $this->promoCode->discount_percent + 50, 100);
    }

    public function totalCents(): int
    {
        return max(0, $this->subtotalCents() - $this->discountCents());
    }

    /**
     * Order item rows (price snapshots and each line's share of the discount).
     *
     * @return list<array<string, mixed>>
     */
    public function itemRows(): array
    {
        $eligibleIndexes = [];
        $eligibleTotals = [];
        foreach ($this->lines as $index => $line) {
            if ($line->promoEligible) {
                $eligibleIndexes[] = $index;
                $eligibleTotals[] = $line->totalCents();
            }
        }

        $allocated = PromoDiscountAllocator::allocate($eligibleTotals, $this->promoCode?->discount_percent ?? 0);
        $lineDiscounts = array_fill(0, count($this->lines), 0);
        foreach ($eligibleIndexes as $position => $index) {
            $lineDiscounts[$index] = $allocated[$position];
        }

        $rows = [];
        foreach ($this->lines as $index => $line) {
            $rows[] = [
                'product_id' => $line->product->id,
                'product_code' => $line->product->product_code,
                'name_snapshot' => $line->product->name_ka,
                'price_snapshot' => Money::fromCents($line->unitPriceCents),
                'quantity' => $line->quantity,
                'promo_discount' => Money::fromCents($lineDiscounts[$index]),
                'final_total' => Money::fromCents($line->totalCents() - $lineDiscounts[$index]),
            ];
        }

        return $rows;
    }
}
