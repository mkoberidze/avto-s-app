<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin product list item: raw feed price, admin flags, first image.
 *
 * @mixin \App\Models\Product
 */
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'product_code' => $this->product_code,
            'name_ka' => $this->name_ka,
            'brand' => $this->brand,
            'category_id' => $this->category_id === null ? null : (string) $this->category_id,
            'price' => (float) $this->price,
            'in_stock' => (bool) $this->in_stock,
            'stock_level' => $this->stock_level,
            'in_feed' => (bool) $this->in_feed,
            'is_hidden' => (bool) $this->is_hidden,
            'is_featured' => (bool) $this->is_featured,
            'image' => $this->imageList()[0] ?? null,
        ];
    }
}
