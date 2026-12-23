<?php

namespace App\Services\Seo;

use App\Models\Product;
use App\Support\GeorgianSlug;

/**
 * Brand landing pages (/brands/{slug}). The brand is a free-text feed value,
 * so the slug is computed from it, never stored. Names that give the same
 * slug ("HIKVISION", "Hikvision") share one page; values in
 * seo.ignored_brands ("NO_Name") get none.
 */
class BrandPages
{
    /** @var array<string, array{slug: string, name: string, names: list<string>, count: int}>|null */
    private ?array $brands = null;

    public static function path(string $slug): string
    {
        return '/brands/'.$slug;
    }

    /**
     * The page slug for a brand name, or null when it gets no page.
     */
    public static function slugFor(?string $name): ?string
    {
        $name = trim((string) $name);
        if ($name === '' || self::ignored($name)) {
            return null;
        }
        $slug = GeorgianSlug::make($name);

        return $slug === '' ? null : $slug;
    }

    public static function ignored(?string $name): bool
    {
        $name = mb_strtolower(trim((string) $name));
        foreach ((array) config('seo.ignored_brands', []) as $ignored) {
            if ($name === mb_strtolower((string) $ignored)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Brands of visible products, most products first.
     *
     * @return array<string, array{slug: string, name: string, names: list<string>, count: int}> keyed by slug
     */
    public function all(): array
    {
        if ($this->brands !== null) {
            return $this->brands;
        }

        $rows = Product::query()->visible()->branded()
            ->selectRaw('brand, count(*) as aggregate')
            ->groupBy('brand')
            ->orderByDesc('aggregate')
            ->orderBy('brand')
            ->toBase()
            ->get();

        $brands = [];
        foreach ($rows as $row) {
            $slug = self::slugFor((string) $row->brand);
            if ($slug === null) {
                continue;
            }
            // Rows come most common first, so the first name is the one shown.
            $brands[$slug] ??= ['slug' => $slug, 'name' => (string) $row->brand, 'names' => [], 'count' => 0];
            $brands[$slug]['names'][] = (string) $row->brand;
            $brands[$slug]['count'] += (int) $row->aggregate;
        }
        uasort($brands, fn (array $a, array $b) => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);

        return $this->brands = $brands;
    }

    /**
     * @return array{slug: string, name: string, names: list<string>, count: int}|null
     */
    public function find(string $slug): ?array
    {
        return $this->all()[$slug] ?? null;
    }
}
