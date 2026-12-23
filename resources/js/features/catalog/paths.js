// Canonical storefront paths: /products/{id}-{slug} and /products/category/{id}-{slug}.
// The id is the key; the slug is computed from the Georgian name. Mirrors the
// server's App\Support\GeorgianSlug and CatalogPaths (tests/fixtures/slug-cases.json).

const LETTERS = {
    ა: 'a', ბ: 'b', გ: 'g', დ: 'd', ე: 'e', ვ: 'v', ზ: 'z', თ: 't', ი: 'i', კ: 'k', ლ: 'l',
    მ: 'm', ნ: 'n', ო: 'o', პ: 'p', ჟ: 'zh', რ: 'r', ს: 's', ტ: 't', უ: 'u', ფ: 'p', ქ: 'k',
    ღ: 'gh', ყ: 'q', შ: 'sh', ჩ: 'ch', ც: 'ts', ძ: 'dz', წ: 'ts', ჭ: 'ch', ხ: 'kh', ჯ: 'j', ჰ: 'h',
};
const MAX_LENGTH = 80;

export function slugify(text) {
    const latin = Array.from(String(text ?? '').toLowerCase(), (char) => LETTERS[char] ?? char).join('');
    const slug = latin.replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
    return slug.slice(0, MAX_LENGTH).replace(/-+$/, '');
}

function segment(id, name) {
    const slug = slugify(name);
    return slug ? `${id}-${slug}` : String(id);
}

/** `product` needs `id` and `name` (API product or cart line snapshot with an id). */
export const productPath = (product) => `/products/${segment(product.id, product.name)}`;

/** `category` needs `id` and `name`. */
export const categoryPath = (category) => `/products/category/${segment(category.id, category.name)}`;

/** The id from a route param such as "123" or "123-ip-kamera", or null. */
export function idFromParam(param) {
    const match = /^(\d+)(?:-[a-z0-9-]*)?$/.exec(String(param ?? ''));
    return match ? match[1] : null;
}

/**
 * Slug of a brand's page (/brands/{slug}), or null when the brand has none.
 * Mirrors App\Services\Seo\BrandPages::slugFor.
 */
export function brandSlug(name, ignored = []) {
    const brand = String(name ?? '').trim();
    if (!brand || ignored.includes(brand.toLowerCase())) return null;
    return slugify(brand) || null;
}

export const brandPath = (slug) => `/brands/${slug}`;
