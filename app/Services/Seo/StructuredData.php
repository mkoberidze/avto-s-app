<?php

namespace App\Services\Seo;

use App\Models\Product;
use App\Support\CatalogPaths;
use Illuminate\Support\Str;

/**
 * schema.org JSON-LD for search engines (rich results: price, stock,
 * breadcrumbs, the store and its search box).
 */
class StructuredData
{
    /**
     * The business. A Store (a LocalBusiness) only when the settings hold a
     * real street address; without one it is a plain Organization, so the
     * markup never claims an address the shop has not given.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function organization(array $settings): array
    {
        $address = trim((string) ($settings['address'] ?? ''));
        $store = [
            '@context' => 'https://schema.org',
            '@type' => $address !== '' ? 'Store' : 'Organization',
            '@id' => self::organizationId(),
            'name' => $this->storeName($settings),
            'url' => url('/'),
            'areaServed' => ['@type' => 'Country', 'name' => 'Georgia'],
        ];
        if ($address !== '') {
            $store['address'] = [
                '@type' => 'PostalAddress',
                'streetAddress' => $address,
                'addressLocality' => 'Tbilisi',
                'addressCountry' => 'GE',
            ];
            $store['currenciesAccepted'] = 'GEL';
        }
        if (! empty($settings['logo_url'])) {
            $store['logo'] = $store['image'] = (string) $settings['logo_url'];
        }
        if (! empty($settings['phone'])) {
            $store['telephone'] = (string) $settings['phone'];
        }
        if (! empty($settings['contact_email'])) {
            $store['email'] = (string) $settings['contact_email'];
        }

        return $store;
    }

    public static function organizationId(): string
    {
        return url('/').'#organization';
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function website(array $settings): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => $this->storeName($settings),
            'url' => url('/'),
            'inLanguage' => 'ka',
            'publisher' => ['@id' => self::organizationId()],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => ['@type' => 'EntryPoint', 'urlTemplate' => url('/products').'?q={search_term_string}'],
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $pricing  BrandPromotions::pricing()
     * @return array<string, mixed>
     */
    public function product(Product $product, array $pricing, string $description, ?string $name = null, ?string $category = null): array
    {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $name ?? Str::squish((string) $product->name_ka),
            'url' => url(CatalogPaths::product($product)),
            'sku' => (string) $product->product_code,
            'image' => array_values(array_filter($product->imageList(), 'is_string')),
        ];
        if ($description !== '') {
            $data['description'] = $description;
        }
        if ((string) $product->brand !== '' && ! BrandPages::ignored($product->brand)) {
            $data['brand'] = ['@type' => 'Brand', 'name' => (string) $product->brand];
        }
        if ($category !== null && trim($category) !== '') {
            $data['category'] = Str::squish($category);
        }
        // The feed's spec table, as is (the brand is already above).
        $properties = [];
        foreach ((array) ($product->features ?? []) as $label => $value) {
            $label = Str::squish((string) $label);
            $value = is_scalar($value) ? Str::squish((string) $value) : '';
            if ($label !== '' && $value !== '' && $label !== 'ბრენდი') {
                $properties[] = ['@type' => 'PropertyValue', 'name' => $label, 'value' => $value];
            }
        }
        if ($properties) {
            $data['additionalProperty'] = $properties;
        }
        // "Price on request" products have no price to offer.
        if ($product->isPriced()) {
            $offer = [
                '@type' => 'Offer',
                'url' => url(CatalogPaths::product($product)),
                'priceCurrency' => 'GEL',
                'price' => number_format((float) $pricing['price'], 2, '.', ''),
                'availability' => $product->in_stock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'itemCondition' => 'https://schema.org/NewCondition',
                'seller' => ['@id' => self::organizationId()],
            ];
            if (isset($pricing['promotion_ends_at'])) {
                $offer['priceValidUntil'] = substr((string) $pricing['promotion_ends_at'], 0, 10);
            }
            $data['offers'] = $offer;
        }

        return $data;
    }

    /**
     * @param  list<array{name: string, url: string}>  $crumbs
     * @return array<string, mixed>
     */
    public function breadcrumbs(array $crumbs): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn (array $crumb, int $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $crumb['name'],
                'item' => $crumb['url'],
            ], $crumbs, array_keys($crumbs)),
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function storeName(array $settings): string
    {
        $name = trim((string) ($settings['store_name'] ?? ''));

        return $name !== '' ? $name : (string) config('seo.site_name');
    }
}
