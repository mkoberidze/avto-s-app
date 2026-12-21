<?php

namespace App\Http\Resources\Admin;

use App\Models\OrderItem;
use App\Services\Orders\OrderAttachments;
use App\Support\Money;
use Illuminate\Http\Request;

/**
 * Expects items.product and user to be loaded.
 *
 * @mixin \App\Models\Order
 */
class OrderDetailResource extends OrderResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'comment' => $this->comment,
            'attachment_url' => app(OrderAttachments::class)->url($this->resource, admin: true),
            'admin_note' => $this->admin_note,
            'updated_at' => $this->updated_at?->toISOString(),
            'user' => $this->user ? [
                'id' => $this->user->id,
                'phone' => $this->user->phone,
                'name' => $this->user->name,
            ] : null,
            'items' => $this->items->map(fn (OrderItem $item) => $this->item($item))->values(),
        ];
    }

    private function item(OrderItem $item): array
    {
        $price = Money::toFloat($item->price_snapshot);
        $quantity = (int) $item->quantity;

        return [
            'product_id' => $item->product_id,
            'product_code' => $item->product_code,
            'name' => $item->name_snapshot,
            'price' => $price,
            'quantity' => $quantity,
            'promo_discount' => $item->promo_discount === null ? null : Money::toFloat($item->promo_discount),
            'line_total' => Money::toFloat($item->final_total ?? $price * $quantity),
            'product_exists' => $item->product_id !== null && $item->product !== null,
        ];
    }
}
