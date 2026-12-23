<?php

namespace App\Services\Seo;

use App\Models\Category;
use App\Models\Product;
use App\Support\CatalogPaths;
use Illuminate\Support\Facades\Cache;
use XMLWriter;

/**
 * XML sitemaps: an index plus pages, categories, brands and products (with images).
 * Each is cached for an hour, the same rhythm as the hourly catalog sync.
 */
class Sitemap
{
    public const SECTIONS = ['pages', 'categories', 'brands', 'products'];

    private const CACHE_SECONDS = 3600;

    private const IMAGES_PER_PRODUCT = 5;

    public function __construct(private readonly BrandPages $brands) {}

    public function index(): string
    {
        return Cache::remember('seo.sitemap.index', self::CACHE_SECONDS, function () {
            $xml = $this->start('sitemapindex');
            $lastmod = $this->lastSync();
            foreach (self::SECTIONS as $section) {
                $xml->startElement('sitemap');
                $xml->writeElement('loc', url("sitemaps/{$section}.xml"));
                if ($lastmod) {
                    $xml->writeElement('lastmod', $lastmod);
                }
                $xml->endElement();
            }

            return $this->finish($xml);
        });
    }

    public function section(string $section): string
    {
        return Cache::remember("seo.sitemap.{$section}", self::CACHE_SECONDS, fn () => match ($section) {
            'pages' => $this->pages(),
            'categories' => $this->categories(),
            'brands' => $this->brandPages(),
            'products' => $this->products(),
        });
    }

    private function pages(): string
    {
        $xml = $this->start('urlset');
        foreach (['/', '/products', '/brands', '/about', '/contact'] as $path) {
            $this->url($xml, url($path));
        }

        return $this->finish($xml);
    }

    private function categories(): string
    {
        $counts = Category::productCountsWithDescendants(Product::query()->visible());
        $xml = $this->start('urlset');
        Category::query()->where('is_hidden', false)->navigationOrder()->get()
            ->filter(fn (Category $category) => ($counts[$category->id] ?? 0) > 0)
            ->each(fn (Category $category) => $this->url($xml, url(CatalogPaths::category($category)), $category->synced_at?->toDateString()));

        return $this->finish($xml);
    }

    private function brandPages(): string
    {
        $xml = $this->start('urlset');
        foreach ($this->brands->all() as $brand) {
            $this->url($xml, url(BrandPages::path($brand['slug'])));
        }

        return $this->finish($xml);
    }

    private function products(): string
    {
        $xml = $this->start('urlset', images: true);
        Product::query()->visible()->orderBy('id')
            ->select(['id', 'name_ka', 'images', 'synced_at'])
            ->chunk(500, function ($products) use ($xml) {
                foreach ($products as $product) {
                    $images = array_slice(array_filter($product->imageList(), 'is_string'), 0, self::IMAGES_PER_PRODUCT);
                    $this->url($xml, url(CatalogPaths::product($product)), $product->synced_at?->toDateString(), $images);
                }
            });

        return $this->finish($xml);
    }

    /**
     * @param  list<string>  $images
     */
    private function url(XMLWriter $xml, string $loc, ?string $lastmod = null, array $images = []): void
    {
        $xml->startElement('url');
        $xml->writeElement('loc', $loc);
        if ($lastmod) {
            $xml->writeElement('lastmod', $lastmod);
        }
        foreach ($images as $image) {
            $xml->startElement('image:image');
            $xml->writeElement('image:loc', $image);
            $xml->endElement();
        }
        $xml->endElement();
    }

    private function start(string $root, bool $images = false): XMLWriter
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement($root);
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        if ($images) {
            $xml->writeAttribute('xmlns:image', 'http://www.google.com/schemas/sitemap-image/1.1');
        }

        return $xml;
    }

    private function finish(XMLWriter $xml): string
    {
        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    private function lastSync(): ?string
    {
        $last = Product::query()->max('synced_at');

        return $last === null ? null : substr((string) $last, 0, 10);
    }
}
