<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * product_count is only present when the controller set it (index).
 *
 * @mixin \App\Models\Category
 */
class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'parent_id' => $this->parent_id === null ? null : (string) $this->parent_id,
            'name_ka' => $this->name_ka,
            'nav_order' => $this->nav_order,
            'is_hidden' => (bool) $this->is_hidden,
            'product_count' => $this->when(
                array_key_exists('product_count', $this->resource->getAttributes()),
                fn () => (int) $this->product_count
            ),
        ];
    }
}
