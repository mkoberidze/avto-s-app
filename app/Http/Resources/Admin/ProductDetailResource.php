<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;

/**
 * Admin product page: raw (unsanitized) feed HTML for inspection.
 *
 * @mixin \App\Models\Product
 */
class ProductDetailResource extends ProductResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'short_description_ka' => $this->short_description_ka,
            'description_ka' => $this->description_ka,
            'features' => (object) (is_array($this->features) ? $this->features : []),
            'images' => $this->imageList(),
        ];
    }
}
