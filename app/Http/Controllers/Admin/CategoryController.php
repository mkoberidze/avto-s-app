<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateCategoryRequest;
use App\Http\Resources\Admin\CategoryResource;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\JsonResponse;

class CategoryController extends Controller
{
    /**
     * Every category with its product count (all products, descendants included).
     */
    public function index(): JsonResponse
    {
        $counts = Category::productCountsWithDescendants(Product::query());

        $categories = Category::query()
            ->navigationOrder()
            ->get()
            ->each(fn (Category $category) => $category->product_count = $counts[$category->id] ?? 0);

        return response()->json(CategoryResource::collection($categories));
    }

    public function update(UpdateCategoryRequest $request, Category $category): CategoryResource
    {
        $category->update($request->validated());

        return new CategoryResource($category->refresh());
    }
}
