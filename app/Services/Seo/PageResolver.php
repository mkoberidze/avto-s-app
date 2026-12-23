<?php

namespace App\Services\Seo;

use App\Models\Category;
use App\Models\Product;
use App\Models\PromoCode;
use App\Models\Setting;
use App\Support\BrandPromotions;
use App\Support\CatalogPaths;
use App\Support\PromoCodes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Mews\Purifier\Facades\Purifier;

/**
 * Maps a storefront URL to its SeoPage: the same routes as the SPA
 * (resources/js/app/router.jsx), with real 404s and 301s to canonical URLs.
 */
class PageResolver
{
    private const LIST_LIMIT = 48;

    private const DESCRIPTION_LENGTH = 160;

    /** Signed-in or transactional pages: rendered by the SPA, never indexed. */
    private const PRIVATE_PATHS = ['cart', 'checkout', 'login', 'account'];

    /** @var array<string, mixed>|null */
    private ?array $settings = null;

    /** @var Collection<int, Category>|null */
    private ?Collection $categories = null;

    /** @var array<int, int>|null */
    private ?array $counts = null;

    public function __construct(
        private readonly StructuredData $schema,
        private readonly SearchTopics $topics,
    ) {}

    public function resolve(Request $request): SeoPage
    {
        $path = trim($request->path(), '/');
        $segments = $path === '' ? [] : explode('/', $path);

        return match (true) {
            $segments === [] => $this->home(),
            $segments === ['products'] => $this->catalog($request),
            count($segments) === 3 && $segments[0] === 'products' && $segments[1] === 'category' => $this->category($segments[2]),
            count($segments) === 2 && $segments[0] === 'products' => $this->product($segments[1]),
            $segments === ['about'], $segments === ['contact'] => $this->staticPage($segments[0]),
            $segments === ['services'], $segments[0] === 'forms' => SeoPage::redirect('/'),
            $segments[0] === 'admin', count($segments) === 1 && in_array($segments[0], self::PRIVATE_PATHS, true) => $this->privatePage(),
            count($segments) === 1 => $this->promoLink($segments[0]),
            default => $this->notFound(),
        };
    }

    /**
     * The category and its ancestors, root first.
     *
     * @return list<Category>
     */
    public function categoryChain(?int $categoryId): array
    {
        $byId = $this->categories()->keyBy('id');
        $chain = [];
        while ($categoryId !== null && $byId->has($categoryId) && count($chain) < 10) {
            $category = $byId->get($categoryId);
            array_unshift($chain, $category);
            $categoryId = $category->parent_id === null ? null : (int) $category->parent_id;
        }

        return $chain;
    }

    private function home(): SeoPage
    {
        $settings = $this->settings();

        return new SeoPage(
            title: (string) config('seo.home_title'),
            description: (string) config('seo.home_description'),
            canonical: url('/'),
            image: $this->logo(),
            jsonLd: [$this->schema->store($settings), $this->schema->website($settings)],
            snapshot: 'home',
            snapshotData: [
                'heading' => (string) config('seo.home_description'),
                'categories' => $this->rootCategories(),
                'products' => $this->productCards($this->visibleProducts()->limit(self::LIST_LIMIT / 2)->get()),
            ],
        );
    }

    private function catalog(Request $request): SeoPage
    {
        $searching = trim((string) $request->query('q', '')) !== '';

        return new SeoPage(
            title: (string) config('seo.catalog_title'),
            description: (string) config('seo.catalog_description'),
            canonical: url('/products'),
            image: $this->logo(),
            // Search result pages are thin duplicates of the catalog.
            indexable: ! $searching,
            snapshot: 'listing',
            snapshotData: [
                'heading' => 'პროდუქციის კატალოგი',
                'intro' => (string) config('seo.catalog_description'),
                'crumbs' => $this->crumbs([]),
                'categories' => $this->rootCategories(),
                'products' => $this->productCards($this->visibleProducts()->limit(self::LIST_LIMIT)->get()),
            ],
        );
    }

    private function category(string $segment): SeoPage
    {
        $id = CatalogPaths::idFromSegment($segment);
        $category = $id === null ? null : $this->categories()->firstWhere('id', $id);
        if (! $category || $category->is_hidden || ($this->counts()[$category->id] ?? 0) === 0) {
            return $this->notFound();
        }

        $path = CatalogPaths::category($category);
        if ('/products/category/'.$segment !== $path) {
            return SeoPage::redirect($path);
        }

        $topic = $this->topics->forCategory((int) $category->id);
        $count = $this->counts()[$category->id];
        $intro = $topic['intro'] ?? '';
        $chain = $this->categoryChain((int) $category->id);
        $crumbs = $this->crumbs($chain);
        $products = $this->visibleProducts()
            ->whereIn('category_id', Category::descendantIds((int) $category->id))
            ->limit(self::LIST_LIMIT)
            ->get();

        return new SeoPage(
            title: $this->title($category->name_ka, $topic['label'] ?? null),
            description: $this->clip(trim($intro.' '.$category->name_ka.": {$count} პროდუქტი ფასებით, მიწოდება საქართველოში.")),
            canonical: url($path),
            image: $this->firstImage($products) ?? $this->logo(),
            jsonLd: [$this->schema->breadcrumbs($crumbs)],
            snapshot: 'listing',
            snapshotData: [
                'heading' => $category->name_ka,
                'intro' => $intro,
                'crumbs' => $crumbs,
                'categories' => $this->childCategories((int) $category->id),
                'products' => $this->productCards($products),
            ],
        );
    }

    private function product(string $segment): SeoPage
    {
        $id = CatalogPaths::idFromSegment($segment);
        $product = $id === null ? null : Product::query()->visible()->find($id);
        if (! $product) {
            return $this->notFound();
        }

        $path = CatalogPaths::product($product);
        if ('/products/'.$segment !== $path) {
            return SeoPage::redirect($path);
        }

        $pricing = BrandPromotions::pricing($product);
        $topic = $this->topics->forCategory($product->category_id === null ? null : (int) $product->category_id);
        $summary = Product::plainText($product->short_description_ka) ?: Product::plainText($product->description_ka);
        $crumbs = $this->crumbs($this->categoryChain($product->category_id === null ? null : (int) $product->category_id), $product);
        $description = (string) ($product->description_ka ?? '');

        return new SeoPage(
            title: $this->title($product->name_ka, $topic['label'] ?? $product->brand),
            description: $this->clip($this->productDescription($product, $pricing, $summary)),
            canonical: url($path),
            image: $product->imageList()[0] ?? $this->logo(),
            jsonLd: [
                $this->schema->product($product, $pricing, $this->clip($summary, 500)),
                $this->schema->breadcrumbs($crumbs),
            ],
            snapshot: 'product',
            snapshotData: [
                'product' => $product,
                'price' => $this->priceText($product, $pricing),
                'summary' => $summary,
                'description' => $description === '' ? '' : (string) Purifier::clean($description),
                'crumbs' => $crumbs,
            ],
            ogType: 'product',
        );
    }

    private function staticPage(string $key): SeoPage
    {
        return new SeoPage(
            title: (string) config("seo.pages.{$key}.title"),
            description: (string) config("seo.pages.{$key}.description"),
            canonical: url($key),
            image: $this->logo(),
            jsonLd: [$this->schema->store($this->settings())],
        );
    }

    private function privatePage(): SeoPage
    {
        return new SeoPage(title: (string) config('seo.site_name'), indexable: false);
    }

    /**
     * A top-level slug is a promo-code link (the SPA's `/:promoCode` route).
     */
    private function promoLink(string $code): SeoPage
    {
        $exists = ! PromoCodes::isReserved($code)
            && preg_match('/^[A-Za-z0-9_-]{3,32}$/', $code) === 1
            && PromoCode::findActiveByCode($code) !== null;

        return $exists ? $this->privatePage() : $this->notFound();
    }

    private function notFound(): SeoPage
    {
        return new SeoPage(title: 'გვერდი ვერ მოიძებნა | '.config('seo.site_name'), status: 404, indexable: false);
    }

    /**
     * @param  list<Category>  $chain
     * @return list<array{name: string, url: string}>
     */
    private function crumbs(array $chain, ?Product $product = null): array
    {
        $crumbs = [
            ['name' => 'მთავარი', 'url' => url('/')],
            ['name' => 'პროდუქცია', 'url' => url('/products')],
        ];
        foreach ($chain as $category) {
            $crumbs[] = ['name' => (string) $category->name_ka, 'url' => url(CatalogPaths::category($category))];
        }
        if ($product) {
            $crumbs[] = ['name' => (string) $product->name_ka, 'url' => url(CatalogPaths::product($product))];
        }

        return $crumbs;
    }

    /**
     * @param  array<string, mixed>  $pricing
     */
    private function productDescription(Product $product, array $pricing, string $summary): string
    {
        $parts = [(string) $product->name_ka];
        if ((string) $product->brand !== '') {
            $parts[] = $product->brand;
        }
        $parts[] = 'კოდი '.$product->product_code;
        $line = implode(', ', $parts).'. '.$this->priceText($product, $pricing).'.';
        $line .= $product->in_stock ? ' მარაგშია.' : ' არ არის მარაგში.';

        return trim($line.' '.$summary);
    }

    /**
     * @param  array<string, mixed>  $pricing
     */
    private function priceText(Product $product, array $pricing): string
    {
        if (! $product->isPriced()) {
            return 'ფასი მოთხოვნით';
        }

        return 'ფასი '.number_format((float) $pricing['price'], 2, '.', '').' ₾';
    }

    private function title(?string $name, ?string $suffix): string
    {
        $parts = array_filter(array_map(Str::squish(...), [(string) $name, (string) $suffix, (string) config('seo.site_name')]), fn ($part) => $part !== '');

        return implode(' | ', array_unique($parts));
    }

    private function clip(string $text, int $length = self::DESCRIPTION_LENGTH): string
    {
        return Str::limit(trim(preg_replace('/\s+/u', ' ', $text) ?? $text), $length - 1, '…');
    }

    /**
     * @param  iterable<Product>  $products
     * @return list<array{name: string, url: string, price: string, image: string|null}>
     */
    private function productCards(iterable $products): array
    {
        $promotions = BrandPromotions::activeMap();
        $cards = [];
        foreach ($products as $product) {
            $cards[] = [
                'name' => (string) $product->name_ka,
                'url' => CatalogPaths::product($product),
                'price' => $this->priceText($product, BrandPromotions::pricing($product, $promotions)),
                'image' => $product->imageList()[0] ?? null,
            ];
        }

        return $cards;
    }

    /**
     * @return list<array{name: string, url: string}>
     */
    private function rootCategories(): array
    {
        return $this->categoryLinks($this->categories()->whereNull('parent_id'));
    }

    /**
     * @return list<array{name: string, url: string}>
     */
    private function childCategories(int $parentId): array
    {
        return $this->categoryLinks($this->categories()->where('parent_id', $parentId));
    }

    /**
     * @param  iterable<Category>  $categories
     * @return list<array{name: string, url: string}>
     */
    private function categoryLinks(iterable $categories): array
    {
        $links = [];
        foreach ($categories as $category) {
            if (! $category->is_hidden && ($this->counts()[$category->id] ?? 0) > 0) {
                $links[] = ['name' => (string) $category->name_ka, 'url' => CatalogPaths::category($category)];
            }
        }

        return $links;
    }

    /**
     * Newest visible products first, like the catalog's default sort.
     */
    private function visibleProducts(): Builder
    {
        return Product::query()->visible()
            ->orderByDesc('in_stock')
            ->orderByDesc('first_seen_at')
            ->orderByDesc('id');
    }

    /**
     * @param  iterable<Product>  $products
     */
    private function firstImage(iterable $products): ?string
    {
        foreach ($products as $product) {
            if ($image = $product->imageList()[0] ?? null) {
                return (string) $image;
            }
        }

        return null;
    }

    private function logo(): ?string
    {
        $logo = (string) ($this->settings()['logo_url'] ?? '');

        return $logo !== '' ? $logo : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        return $this->settings ??= Setting::allAsArray();
    }

    /**
     * @return Collection<int, Category>
     */
    private function categories(): Collection
    {
        return $this->categories ??= Category::query()->navigationOrder()->get();
    }

    /**
     * @return array<int, int>
     */
    private function counts(): array
    {
        return $this->counts ??= Category::productCountsWithDescendants(Product::query()->visible());
    }
}
