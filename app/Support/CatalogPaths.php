<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Product;

/**
 * Canonical storefront paths: /products/{id}-{slug} and
 * /products/category/{id}-{slug}. The id is the key; the slug is decoration
 * that is computed, never stored. Mirrors features/catalog/paths.js.
 */
class CatalogPaths
{
    public static function product(Product $product): string
    {
        return '/products/'.self::segment($product->id, $product->name_ka);
    }

    public static function category(Category $category): string
    {
        return '/products/category/'.self::segment($category->id, $category->name_ka);
    }

    /**
     * The id from a path segment such as "123" or "123-ip-kamera", or null.
     */
    public static function idFromSegment(string $segment): ?int
    {
        return preg_match('/^(\d+)(?:-[a-z0-9-]*)?$/', $segment, $matches) === 1 ? (int) $matches[1] : null;
    }

    private static function segment(int|string $id, ?string $name): string
    {
        $slug = GeorgianSlug::make($name);

        return $slug === '' ? (string) $id : $id.'-'.$slug;
    }
}
