<?php

namespace App\Http\Resources;

use App\Models\BrandPromotion;
use App\Models\Product;
use App\Support\BrandPromotions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Storefront product list item. Prices include the active brand promotion.
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @param  array<string, BrandPromotion>|null  $promotions  active promotions by brand; null loads them
     */
    public function __construct(Product $resource, protected ?array $promotions = null)
    {
        parent::__construct($resource);
    }

    /**
     * @param  iterable<Product>  $products
     * @param  array<string, BrandPromotion>  $promotions
     * @return Collection<int, static>
     */
    public static function listWithPromotions(iterable $products, array $promotions): Collection
    {
        return collect($products)->map(fn (Product $product) => new static($product, $promotions))->values();
    }

    public function toArray(Request $request): array
    {
        $pricing = BrandPromotions::pricing($this->resource, $this->promotions);
        $images = $this->imageList();

        return [
            'id' => (string) $this->id,
            'product_code' => $this->product_code,
            'category_id' => $this->category_id === null ? null : (string) $this->category_id,
            'name' => $this->name_ka ?? '',
            'short_description' => Product::plainText($this->short_description_ka),
            'price' => $pricing['price'],
            'price_on_request' => ! $this->isPriced(),
            'in_stock' => (bool) $this->in_stock,
            'stock_level' => $this->stock_level,
            'brand' => $this->brand,
            'images' => $images === [] ? [] : [$images[0]],
            ...array_diff_key($pricing, ['price' => true]),
        ];
    }
}
