<?php

namespace App\Exceptions\Orders;

use App\Services\Orders\OrderQuote;
use App\Services\Orders\QuoteLine;
use App\Support\Money;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * The server total differs from the client's expected_total (or the promo
 * code is no longer valid). The client must show the current prices.
 */
class OrderTotalChanged extends RuntimeException implements ShouldntReport
{
    public const REASON_PRICES_CHANGED = 'prices_changed';

    public const REASON_PROMO_CODE_INVALID = 'promo_code_invalid';

    public function __construct(
        public readonly OrderQuote $quote,
        public readonly int $expectedTotalCents,
        public readonly string $reason,
    ) {
        parent::__construct('order_total_changed');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => 'order_total_changed',
            'reason' => $this->reason,
            'expected_total' => Money::centsToFloat($this->expectedTotalCents),
            'current_subtotal' => Money::centsToFloat($this->quote->subtotalCents()),
            'current_promo_discount' => Money::centsToFloat($this->quote->discountCents()),
            'current_total' => Money::centsToFloat($this->quote->totalCents()),
            'items' => array_map(fn (QuoteLine $line) => [
                'product_id' => (string) $line->product->id,
                'unit_price' => Money::centsToFloat($line->unitPriceCents),
                'quantity' => $line->quantity,
            ], $this->quote->lines),
        ], 409);
    }
}
