<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = [
        'id',
        'parent_id',
        'name_ka',
        'nav_order',
        'is_hidden',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'is_hidden' => 'boolean',
            'nav_order' => 'integer',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * Navigation order: pinned categories first (by nav_order), then by name.
     */
    public function scopeNavigationOrder(Builder $query): Builder
    {
        return $query->orderByRaw('nav_order is null')
            ->orderBy('nav_order')
            ->orderBy('name_ka');
    }

    /**
     * Category id => ids of the category and all its descendants.
     *
     * @return array<int, list<int>>
     */
    public static function descendantIdMap(): array
    {
        $all = static::query()->get(['id', 'parent_id']);
        $byParent = [];
        foreach ($all as $category) {
            $byParent[(int) $category->parent_id][] = (int) $category->id;
        }

        $map = [];
        foreach ($all as $category) {
            $id = (int) $category->id;
            $ids = [$id];
            $stack = [$id];
            while ($stack) {
                $parent = array_pop($stack);
                foreach ($byParent[$parent] ?? [] as $child) {
                    $ids[] = $child;
                    $stack[] = $child;
                }
            }
            $map[$id] = $ids;
        }

        return $map;
    }

    /**
     * @return list<int>
     */
    public static function descendantIds(int $rootId): array
    {
        return static::descendantIdMap()[$rootId] ?? [$rootId];
    }

    /**
     * Product count per category, including products in descendant categories.
     *
     * @param  Builder<Product>  $products
     * @return array<int, int>
     */
    public static function productCountsWithDescendants(Builder $products): array
    {
        $direct = $products
            ->selectRaw('category_id, count(*) as aggregate')
            ->groupBy('category_id')
            ->toBase()
            ->pluck('aggregate', 'category_id');

        $counts = [];
        foreach (static::descendantIdMap() as $id => $ids) {
            $counts[$id] = 0;
            foreach ($ids as $descendantId) {
                $counts[$id] += (int) $direct->get($descendantId, 0);
            }
        }

        return $counts;
    }
}
