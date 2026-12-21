<?php

namespace App\Models;

use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Product extends Model
{
    public $incrementing = false;

    protected $keyType = 'int';

    /**
     * Feed-owned columns are written by the catalog sync (query-builder upserts);
     * admins may only change the flags.
     */
    protected $fillable = [
        'id',
        'product_code',
        'category_id',
        'name_ka',
        'short_description_ka',
        'description_ka',
        'price',
        'in_stock',
        'stock_level',
        'brand',
        'features',
        'images',
        'in_feed',
        'is_hidden',
        'is_featured',
        'first_seen_at',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'in_stock' => 'boolean',
            'in_feed' => 'boolean',
            'is_hidden' => 'boolean',
            'is_featured' => 'boolean',
            'features' => 'array',
            'images' => 'array',
            'first_seen_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('in_feed'), true)
            ->where($this->qualifyColumn('is_hidden'), false);
    }

    public function scopeBranded(Builder $query): Builder
    {
        return $query->whereNotNull($this->qualifyColumn('brand'))
            ->where($this->qualifyColumn('brand'), '!=', '');
    }

    /**
     * Case-insensitive "contains" search over name, code and brand. LIKE
     * wildcards in the term are matched literally.
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $pattern = Like::contains($term);

        return $query->where(function (Builder $inner) use ($pattern) {
            foreach (['name_ka', 'product_code', 'brand'] as $column) {
                $inner->orWhereRaw($this->qualifyColumn($column)." LIKE ? ESCAPE '!'", [$pattern]);
            }
        });
    }

    /**
     * Distinct, sorted brand names.
     *
     * @return Collection<int, string>
     */
    public static function brandNames(bool $visibleOnly = true): Collection
    {
        return static::query()
            ->when($visibleOnly, fn (Builder $query) => $query->visible())
            ->branded()
            ->distinct()
            ->orderBy('brand')
            ->pluck('brand')
            ->values();
    }

    public function isPriced(): bool
    {
        return (float) $this->price > 0;
    }

    public function isVisible(): bool
    {
        return $this->in_feed && ! $this->is_hidden;
    }

    /**
     * @return list<string>
     */
    public function imageList(): array
    {
        return array_values($this->images ?? []);
    }

    public static function plainText(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }

        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }
}
