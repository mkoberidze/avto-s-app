<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListProductsRequest;
use App\Http\Requests\Admin\UpdateProductRequest;
use App\Http\Resources\Admin\ProductDetailResource;
use App\Http\Resources\Admin\ProductResource;
use App\Models\Category;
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

        $query = Product::query();
        if (isset($filters['category_id'])) {
            $query->whereIn('category_id', Category::descendantIds((int) $filters['category_id']));
        }
        if (isset($filters['q']) && $filters['q'] !== '') {
            $query->search($filters['q']);
        }
        if (isset($filters['brand']) && $filters['brand'] !== '') {
            $query->where('brand', $filters['brand']);
        }
        match ($filters['status'] ?? 'all') {
            'visible' => $query->visible(),
            'hidden' => $query->where('is_hidden', true),
            'gone' => $query->where('in_feed', false),
            default => null,
        };
        if ($request->boolean('featured')) {
            $query->where('is_featured', true);
        }
        match ($filters['sort'] ?? 'newest') {
            'priceAsc' => $query->orderBy('price')->orderBy('id'),
            'priceDesc' => $query->orderByDesc('price')->orderBy('id'),
            'name' => $query->orderBy('name_ka')->orderBy('id'),
            default => $query->orderByDesc('first_seen_at')->orderByDesc('id'),
        };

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
