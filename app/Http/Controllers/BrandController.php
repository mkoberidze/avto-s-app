<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\JsonResponse;

class BrandController extends Controller
{
    /**
     * Brands of visible products with their product counts, most common first.
     */
    public function index(): JsonResponse
    {
        $brands = Product::query()
            ->visible()
            ->branded()
            ->selectRaw('brand as name, count(*) as count')
            ->groupBy('brand')
            ->orderByDesc('count')
            ->orderBy('brand')
            ->toBase()
            ->get()
            ->map(fn (object $row) => [
                'name' => (string) $row->name,
                'count' => (int) $row->count,
            ]);

        return response()->json($brands);
    }
}
