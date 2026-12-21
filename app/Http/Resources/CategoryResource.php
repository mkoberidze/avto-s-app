<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Storefront category. product_count includes descendant categories and is
 * set by the controller.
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
            'name' => $this->name_ka,
            'nav_order' => $this->nav_order,
            'product_count' => (int) $this->product_count,
        ];
    }
}
