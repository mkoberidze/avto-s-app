<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Mews\Purifier\Facades\Purifier;

/**
 * Storefront product page: the list item plus all images, sanitized HTML
 * description and the feature table.
 *
 * @mixin \App\Models\Product
 */
class ProductDetailResource extends ProductResource
{
    public function toArray(Request $request): array
    {
        $description = (string) ($this->description_ka ?? '');

        return [
            ...parent::toArray($request),
            'images' => $this->imageList(),
            'description' => $description === '' ? '' : (string) Purifier::clean($description),
            'features' => (object) (is_array($this->features) ? $this->features : []),
        ];
    }
}
