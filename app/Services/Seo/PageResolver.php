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

    private const TITLE_NAME_LENGTH = 70;

    private const LISTING_BRANDS = 12;

    /** Signed-in or transactional pages: rendered by the SPA, never indexed. */
    private const PRIVATE_PATHS = ['cart', 'checkout', 'login', 'account'];

    /**
     * Query parameters of the catalog's search, filters and sort. A listing
     * with any of them is a variant of the clean URL: noindex, and the
     * canonical points to the clean URL.
     */
    private const FILTER_PARAMS = ['q', 'sort', 'brand', 'min_price', 'max_price', 'in_stock', 'page', 'per_page'];

    /** @var array<string, mixed>|null */
    private ?array $settings = null;

    /** @var Collection<int, Category>|null */
    private ?Collection $categories = null;

    /** @var array<int, int>|null */
    private ?array $counts = null;

    public function __construct(
        private readonly StructuredData $schema,
        private readonly SearchTopics $topics,
        private readonly BrandPages $brands,
    ) {}

    public function resolve(Request $request): SeoPage
    {
        $path = trim($request->path(), '/');
        $segments = $path === '' ? [] : explode('/', $path);

        return match (true) {
            $segments === [] => $this->home(),
            $segments === ['products'] => $this->catalog($request),
            count($segments) === 3 && $segments[0] === 'products' && $segments[1] === 'category' => $this->category($segments[2], $request),
            count($segments) === 2 && $segments[0] === 'products' => $this->product($segments[1]),
            $segments === ['brands'] => $this->brandIndex($request),
            count($segments) === 2 && $segments[0] === 'brands' => $this->brand($segments[1], $request),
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
            jsonLd: [$this->schema->organization($settings), $this->schema->website($settings)],
            snapshot: 'home',
            snapshotData: [
                'heading' => (string) config('seo.home_description'),
                'categories' => $this->rootCategories(),
                'brands' => $this->brandLinks(array_slice($this->brands->all(), 0, self::LISTING_BRANDS)),
                'products' => $this->productCards($this->visibleProducts()->limit(self::LIST_LIMIT / 2)->get()),
            ],
        );
    }

    private function catalog(Request $request): SeoPage
    {
        return new SeoPage(
            title: (string) config('seo.catalog_title'),
            description: (string) config('seo.catalog_description'),
            canonical: url('/products'),
            image: $this->logo(),
            // Search, filter and sort variants are thin duplicates of the catalog.
            indexable: ! $this->filtered($request),
            snapshot: 'listing',
            snapshotData: [
                'heading' => 'პროდუქციის კატალოგი',
                'intro' => (string) config('seo.catalog_description'),
                'crumbs' => $this->crumbs([]),
                'categories' => $this->rootCategories(),
                'brands' => $this->brandLinks(array_slice($this->brands->all(), 0, self::LISTING_BRANDS)),
                'products' => $this->productCards($this->visibleProducts()->limit(self::LIST_LIMIT)->get()),
            ],
        );
    }

    private function category(string $segment, Request $request): SeoPage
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
        $categoryIds = Category::descendantIds((int) $category->id);
        // Only the topic's own category shows its paragraph; subcategories
        // get a description of their own (name, count, brands).
        $intro = $this->topics->introFor((int) $category->id);
        $chain = $this->categoryChain((int) $category->id);
        $crumbs = $this->crumbs($chain);
        $brands = $this->brandsIn($categoryIds);
        $products = $this->visibleProducts()
            ->whereIn('category_id', $categoryIds)
            ->limit(self::LIST_LIMIT)
            ->get();

        $name = Str::squish((string) $category->name_ka);
        $summary = "{$name}: {$count} პროდუქტი ფასებით".($brands ? ' — '.implode(', ', array_slice(array_column($brands, 'name'), 0, 4)) : '').'.';
        $label = (string) ($topic['label'] ?? '');

        return new SeoPage(
            title: $this->title($this->related($name, $label) ? $name : trim($name.' — '.$label, ' —')),
            description: $this->clip($summary.' '.($intro !== '' ? $intro : ($topic['intro'] ?? 'მიწოდება საქართველოში.'))),
            canonical: url($path),
            image: $this->firstImage($products) ?? $this->logo(),
            indexable: ! $this->filtered($request),
            jsonLd: [$this->schema->breadcrumbs($crumbs)],
            snapshot: 'listing',
            snapshotData: [
                'heading' => $name,
                'intro' => $intro !== '' ? $intro : $summary,
                'crumbs' => $crumbs,
                'categories' => $this->childCategories((int) $category->id),
                'brands' => $this->brandLinks($brands),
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
        $summary = Product::plainText($product->short_description_ka) ?: Product::plainText($product->description_ka);
        $chain = $this->categoryChain($product->category_id === null ? null : (int) $product->category_id);
        $crumbs = $this->crumbs($chain, $product);
        $description = (string) ($product->description_ka ?? '');
        $name = self::productName($product->name_ka);
        $brandSlug = BrandPages::slugFor($product->brand);
        $category = $chain === [] ? null : end($chain);

        return new SeoPage(
            title: $this->title($this->shorten($name, self::TITLE_NAME_LENGTH), $this->brandSuffix($name, $product->brand)),
            description: $this->clip($this->productDescription($product, $name, $pricing, $summary)),
            canonical: url($path),
            image: $product->imageList()[0] ?? $this->logo(),
            jsonLd: [
                $this->schema->product($product, $pricing, $this->clip($summary, 500), $name, $category?->name_ka),
                $this->schema->breadcrumbs($crumbs),
            ],
            snapshot: 'product',
            snapshotData: [
                'product' => $product,
                'name' => $name,
                'price' => $this->priceText($product, $pricing),
                'summary' => $summary,
                'description' => $description === '' ? '' : (string) Purifier::clean($description),
                'specs' => $this->specs($product),
                'brand' => $brandSlug === null ? null : ['name' => (string) $product->brand, 'url' => BrandPages::path($brandSlug)],
                'category' => $category ? ['name' => (string) $category->name_ka, 'url' => CatalogPaths::category($category)] : null,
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
            jsonLd: [$this->schema->organization($this->settings())],
        );
    }

    private function brandIndex(Request $request): SeoPage
    {
        $brands = $this->brands->all();
        $crumbs = $this->brandCrumbs();

        return new SeoPage(
            title: $this->title((string) config('seo.brands_title')),
            description: (string) config('seo.brands_description'),
            canonical: url('/brands'),
            image: $this->logo(),
            indexable: ! $this->filtered($request),
            jsonLd: [$this->schema->breadcrumbs($crumbs)],
            snapshot: 'listing',
            snapshotData: [
                'heading' => 'ბრენდები',
                'intro' => (string) config('seo.brands_description'),
                'crumbs' => $crumbs,
                'categories' => [],
                'brands' => $this->brandLinks($brands, withCount: true),
                'products' => [],
            ],
        );
    }

    private function brand(string $slug, Request $request): SeoPage
    {
        $brand = $this->brands->find($slug);
        if ($brand === null) {
            // A brand name typed into the URL ("/brands/HikVision") moves to its slug.
            $canonical = BrandPages::slugFor(urldecode($slug));

            return $canonical !== null && $canonical !== $slug && $this->brands->find($canonical) !== null
                ? SeoPage::redirect(BrandPages::path($canonical))
                : $this->notFound();
        }

        $products = $this->visibleProducts()->whereIn('brand', $brand['names'])->limit(self::LIST_LIMIT)->get();
        $topCategories = $this->brandCategories($brand['names']);
        $categoryNames = array_column(array_slice($topCategories, 0, 3), 'name');
        $crumbs = $this->brandCrumbs($brand);
        $intro = "{$brand['name']} SENTRA-ზე: {$brand['count']} პროდუქტი".($categoryNames ? ' — '.implode(', ', $categoryNames) : '').'. ფასები ლარში, მიწოდება საქართველოში.';

        return new SeoPage(
            title: $this->title($brand['name'].($categoryNames ? ' — '.implode(', ', array_slice($categoryNames, 0, 2)) : ' — პროდუქცია და ფასები')),
            description: $this->clip($intro),
            canonical: url(BrandPages::path($brand['slug'])),
            image: $this->firstImage($products) ?? $this->logo(),
            indexable: ! $this->filtered($request),
            jsonLd: [$this->schema->breadcrumbs($crumbs)],
            snapshot: 'listing',
            snapshotData: [
                'heading' => $brand['name'],
                'intro' => $intro,
                'crumbs' => $crumbs,
                'categories' => $topCategories,
                'brands' => [],
                'products' => $this->productCards($products),
            ],
        );
    }

    /**
     * @param  array{name: string, slug: string}|null  $brand
     * @return list<array{name: string, url: string}>
     */
    private function brandCrumbs(?array $brand = null): array
    {
        $crumbs = [
            ['name' => 'მთავარი', 'url' => url('/')],
            ['name' => 'ბრენდები', 'url' => url('/brands')],
        ];
        if ($brand) {
            $crumbs[] = ['name' => $brand['name'], 'url' => url(BrandPages::path($brand['slug']))];
        }

        return $crumbs;
    }

    /**
     * The categories a brand's visible products are in, most products first.
     *
     * @param  list<string>  $names
     * @return list<array{name: string, url: string}>
     */
    private function brandCategories(array $names): array
    {
        $counts = Product::query()->visible()->whereIn('brand', $names)->whereNotNull('category_id')
            ->selectRaw('category_id, count(*) as aggregate')
            ->groupBy('category_id')
            ->orderByDesc('aggregate')
            ->toBase()
            ->pluck('aggregate', 'category_id');

        $byId = $this->categories()->keyBy('id');
        $links = [];
        foreach ($counts as $categoryId => $count) {
            $category = $byId->get((int) $categoryId);
            if ($category && ! $category->is_hidden && count($links) < self::LISTING_BRANDS) {
                $links[] = ['name' => Str::squish((string) $category->name_ka), 'url' => CatalogPaths::category($category)];
            }
        }

        return $links;
    }

    /**
     * Brands with a page among the visible products of these categories,
     * most products first.
     *
     * @param  list<int>  $categoryIds
     * @return list<array{slug: string, name: string, names: list<string>, count: int}>
     */
    private function brandsIn(array $categoryIds): array
    {
        $counts = Product::query()->visible()->branded()->whereIn('category_id', $categoryIds)
            ->selectRaw('brand, count(*) as aggregate')
            ->groupBy('brand')
            ->toBase()
            ->pluck('aggregate', 'brand');

        $brands = [];
        foreach ($counts as $name => $count) {
            $slug = BrandPages::slugFor((string) $name);
            if ($slug !== null && ($brand = $this->brands->find($slug))) {
                $brands[$slug] ??= [...$brand, 'count' => 0];
                $brands[$slug]['count'] += (int) $count;
            }
        }
        usort($brands, fn (array $a, array $b) => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);

        return array_slice($brands, 0, self::LISTING_BRANDS);
    }

    /**
     * @param  iterable<array{slug: string, name: string, count: int}>  $brands
     * @return list<array{name: string, url: string}>
     */
    private function brandLinks(iterable $brands, bool $withCount = false): array
    {
        $links = [];
        foreach ($brands as $brand) {
            $links[] = [
                'name' => $withCount ? "{$brand['name']} ({$brand['count']})" : $brand['name'],
                'url' => BrandPages::path($brand['slug']),
            ];
        }

        return $links;
    }

    /**
     * The feed's features as label/value rows (the "მახასიათებლები" table).
     *
     * @return list<array{label: string, value: string}>
     */
    private function specs(Product $product): array
    {
        $rows = [];
        foreach ((array) ($product->features ?? []) as $label => $value) {
            $value = is_scalar($value) ? Str::squish((string) $value) : '';
            $label = Str::squish((string) $label);
            if ($label !== '' && $value !== '') {
                $rows[] = ['label' => $label, 'value' => $value];
            }
        }

        return $rows;
    }

    private function filtered(Request $request): bool
    {
        foreach (self::FILTER_PARAMS as $param) {
            $value = $request->query($param);
            if (is_array($value) ? array_filter($value, fn ($v) => $v !== null && $v !== '') !== [] : trim((string) $value) !== '') {
                return true;
            }
        }

        return false;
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
            $crumbs[] = ['name' => self::productName($product->name_ka), 'url' => url(CatalogPaths::product($product))];
        }

        return $crumbs;
    }

    /**
     * @param  array<string, mixed>  $pricing
     */
    private function productDescription(Product $product, string $name, array $pricing, string $summary): string
    {
        $brand = $this->brandSuffix($name, $product->brand);
        $line = $name.($brand !== null ? ', '.$brand : '').'. კოდი '.$product->product_code.'. ';
        $line .= $this->priceText($product, $pricing).($product->in_stock ? ', მარაგშია.' : ', არ არის მარაგში.');

        return trim($line.' '.($summary !== '' ? $summary : 'შეკვეთა SENTRA-ზე, მიწოდება საქართველოში.'));
    }

    /**
     * A feed product name made readable: "კამერა,IP,Hikvision,DS-2CD2043G2-I,"
     * becomes "კამერა, IP, Hikvision, DS-2CD2043G2-I".
     */
    public static function productName(?string $name): string
    {
        $name = preg_replace('/\s*,\s*/u', ', ', (string) $name) ?? (string) $name;

        return trim(Str::squish($name), ' ,;');
    }

    /**
     * The brand, when the product name does not already say it.
     */
    private function brandSuffix(string $name, ?string $brand): ?string
    {
        $brand = Str::squish((string) $brand);
        if ($brand === '' || BrandPages::ignored($brand) || mb_stripos($name, $brand) !== false) {
            return null;
        }

        return $brand;
    }

    /**
     * Whether one text contains the other (case-insensitive), e.g. a category
     * name and its topic label.
     */
    private function related(string $a, string $b): bool
    {
        return $a === '' || $b === '' || mb_stripos($a, $b) !== false || mb_stripos($b, $a) !== false;
    }

    /**
     * Cut at a word or comma boundary, without an ellipsis (titles).
     */
    private function shorten(string $text, int $length): string
    {
        if (mb_strlen($text) <= $length) {
            return $text;
        }
        $cut = mb_substr($text, 0, $length);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space !== false && $space > $length / 2 ? mb_substr($cut, 0, $space) : $cut, ' ,;-–—/');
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

    private function title(?string $name, ?string $suffix = null): string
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
                'name' => self::productName($product->name_ka),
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
