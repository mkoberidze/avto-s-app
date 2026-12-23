<?php

namespace App\Services\Catalog;

use App\Http\Requests\ListProductsRequest;
use App\Models\Category;
use App\Services\Seo\SearchTopics;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

/**
 * Storefront product listing query: active promotion join, filters and sorting.
 */
class ProductListing
{
    /**
     * Price after the active brand promotion, for filtering and sorting in SQL.
     */
    private const DISCOUNTED_PRICE = 'CASE WHEN active_promotions.id IS NOT NULL AND products.price > 0 '
        .'THEN ROUND(products.price * (100 - active_promotions.discount_percent) / 100, 2) '
        .'ELSE products.price END';

    public function __construct(private readonly SearchTopics $topics) {}

    public function withActivePromotion(Builder $query): Builder
    {
        $now = now();

        return $query
            ->leftJoin('brand_promotions as active_promotions', function (JoinClause $join) use ($now) {
                $join->on('products.brand', '=', 'active_promotions.brand')
                    ->where('active_promotions.is_active', true)
                    ->where('active_promotions.starts_at', '<=', $now)
                    ->where('active_promotions.ends_at', '>', $now);
            })
            ->select('products.*');
    }

    /**
     * @param  list<int>|null  $ids
     */
    public function applyFilters(Builder $query, ListProductsRequest $request, ?array $ids): void
    {
        $filters = $request->validated();

        if ($ids !== null) {
            $query->whereIn('products.id', $ids);
        }
        if (isset($filters['category_id'])) {
            $query->whereIn('products.category_id', Category::descendantIds((int) $filters['category_id']));
        }
        if (isset($filters['q']) && $filters['q'] !== '') {
            $this->applySearch($query, (string) $filters['q']);
        }
        if (! empty($filters['brand'])) {
            $query->whereIn('products.brand', array_values($filters['brand']));
        }
        if (isset($filters['min_price'])) {
            $query->whereRaw(self::DISCOUNTED_PRICE.' >= ?', [(float) $filters['min_price']]);
        }
        if (isset($filters['max_price'])) {
            $query->whereRaw(self::DISCOUNTED_PRICE.' <= ?', [(float) $filters['max_price']]);
        }
        if ($request->boolean('in_stock')) {
            $query->where('products.in_stock', true);
        }
        if ($request->boolean('featured')) {
            $query->where('products.is_featured', true);
        }
    }

    /**
     * Name, code and brand match the text; a query about a topic ("shlagbaumi",
     * "smart lock", "კამერა") also finds that topic's categories.
     */
    private function applySearch(Builder $query, string $term): void
    {
        $topicCategoryIds = $this->topics->categoryIdsFor($term);
        if ($topicCategoryIds === []) {
            $query->search($term);

            return;
        }

        $query->where(fn (Builder $inner) => $inner
            ->search($term)
            ->orWhereIn('products.category_id', $topicCategoryIds));
    }

    public function applySort(Builder $query, string $sort): void
    {
        $query->orderByDesc('products.in_stock');

        match ($sort) {
            'priceAsc' => $query->orderByRaw(self::DISCOUNTED_PRICE.' asc')->orderBy('products.id'),
            'priceDesc' => $query->orderByRaw(self::DISCOUNTED_PRICE.' desc')->orderBy('products.id'),
            'name' => $query->orderBy('products.name_ka')->orderBy('products.id'),
            default => $query->orderByDesc('products.first_seen_at')->orderByDesc('products.id'),
        };
    }
}
