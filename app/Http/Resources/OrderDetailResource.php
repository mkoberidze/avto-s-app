<?php

namespace App\Http\Resources;

use App\Services\Orders\OrderAttachments;
use Illuminate\Http\Request;

/**
 * Customer order page. Item prices are strings here (admin uses numbers).
 *
 * @mixin \App\Models\Order
 */
class OrderDetailResource extends OrderResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'customer_name' => $this->customer_name,
            'phone' => $this->phone,
            'address' => $this->address,
            'comment' => $this->comment,
            'attachment_url' => app(OrderAttachments::class)->url($this->resource, admin: false),
            'items' => $this->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'product_code' => $item->product_code,
                'name' => $item->name_snapshot,
                'price' => (string) $item->price_snapshot,
                'quantity' => (int) $item->quantity,
            ])->values(),
        ];
    }
}
