<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListProductsRequest;
use App\Http\Resources\ProductDetailResource;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\Catalog\ProductListing;
use App\Support\BrandPromotions;
use Illuminate\Http\JsonResponse;

class ProductController extends Controller
{
    public function index(ListProductsRequest $request, ProductListing $listing): JsonResponse
    {
        $ids = $request->ids();
        $page = $request->page();
        // An ids[] lookup (cart refresh) returns every requested product at once.
        $perPage = $ids !== null ? max(1, count($ids)) : $request->perPage(default: 24, max: 60);

        $query = $listing->withActivePromotion(Product::query()->visible());
        $listing->applyFilters($query, $request, $ids);
        $listing->applySort($query, (string) $request->validated('sort', 'newest'));

        $total = (clone $query)->count();
        $products = $query->forPage($page, $perPage)->get();

        return response()->json([
            'products' => ProductResource::listWithPromotions($products, BrandPromotions::activeMap()),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ]);
    }

    public function show(Product $product): ProductDetailResource
    {
        return new ProductDetailResource($product, BrandPromotions::activeMap());
    }
}
