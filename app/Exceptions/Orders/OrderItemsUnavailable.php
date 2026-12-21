<?php

namespace App\Exceptions\Orders;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class OrderItemsUnavailable extends RuntimeException implements ShouldntReport
{
    /**
     * @param  list<array{product_id: string, reason: string}>  $items
     */
    public function __construct(public readonly array $items)
    {
        parent::__construct('items_unavailable');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => 'items_unavailable',
            'items' => $this->items,
        ], 422);
    }
}
