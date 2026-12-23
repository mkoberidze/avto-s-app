<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListProductsRequest;
use App\Http\Requests\Admin\UpdateProductRequest;
use App\Http\Resources\Admin\ProductDetailResource;
use App\Http\Resources\Admin\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;

class ProductController extends Controller
{
    /**
     * All products, including hidden and out-of-feed ones.
     */
    public function index(ListProductsRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $page = $request->page();
        $perPage = $request->perPage();

        $query = Product::query()
            ->adminFilter($filters, $request->boolean('featured'))
            ->sortBy($filters['sort'] ?? 'newest');

        return response()->json([
            'products' => ProductResource::collection((clone $query)->forPage($page, $perPage)->get()),
            'total' => $query->count(),
            'page' => $page,
            'per_page' => $perPage,
        ]);
    }

    public function show(Product $product): ProductDetailResource
    {
        return new ProductDetailResource($product);
    }

    /**
     * Only the admin-owned flags can change; feed columns are synced.
     */
    public function update(UpdateProductRequest $request, Product $product): ProductDetailResource
    {
        $product->update($request->validated());

        return new ProductDetailResource($product->refresh());
    }
}
