<?php

namespace App\Http\Resources\Admin;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Order */
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status->value,
            'customer_name' => $this->customer_name,
            'phone' => $this->phone,
            'address' => $this->address,
            'total' => Money::toFloat($this->total),
            'promo_code' => $this->promo_code,
            'promo_discount' => Money::toFloat($this->promo_discount),
            'item_count' => (int) ($this->items_count ?? $this->items()->count()),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
