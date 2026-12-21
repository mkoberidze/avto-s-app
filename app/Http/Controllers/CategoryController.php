<?php

namespace App\Http\Controllers;

use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\JsonResponse;

class CategoryController extends Controller
{
    /**
     * Visible categories that contain at least one visible product (counting
     * descendant categories).
     */
    public function index(): JsonResponse
    {
        $counts = Category::productCountsWithDescendants(Product::query()->visible());

        $categories = Category::query()
            ->where('is_hidden', false)
            ->navigationOrder()
            ->get()
            ->each(fn (Category $category) => $category->product_count = $counts[$category->id] ?? 0)
            ->filter(fn (Category $category) => $category->product_count > 0)
            ->values();

        return response()->json(CategoryResource::collection($categories));
    }
}
