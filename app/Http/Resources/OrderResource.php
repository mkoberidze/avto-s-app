<?php

namespace App\Http\Resources;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Customer order list item (also the response of POST /api/orders).
 *
 * @mixin \App\Models\Order
 */
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status->value,
            'total' => Money::toFloat($this->total),
            'promo_code' => $this->promo_code,
            'promo_discount' => Money::toFloat($this->promo_discount),
            'item_count' => (int) ($this->items_count ?? $this->items()->count()),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
