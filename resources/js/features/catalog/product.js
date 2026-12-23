import { timestamp } from '../../lib/dates.js';

/** Zero-price products are "price on request" and cannot be ordered online. */
export function isPriceOnRequest(product) {
    return Boolean(product?.price_on_request) || !(Number(product?.price) > 0);
}

export function isPurchasable(product) {
    return Boolean(product?.in_stock) && !isPriceOnRequest(product);
}

export function hasPromotion(product) {
    return Number(product?.discount_percent) > 0 && Number(product?.original_price) > 0;
}

/** True while the product's brand promotion is running at `now`. */
export function promotionActive(product, now = Date.now()) {
    return hasPromotion(product) && timestamp(product?.promotion_ends_at) > now;
}

export function stockLevel(product) {
    if (!product?.in_stock) return 'out';
    return product.stock_level === '*' ? 'low' : 'in';
}

/**
 * A feed product name made readable: "კამერა,IP,Hikvision,DS-2CD2043G2-I,"
 * becomes "კამერა, IP, Hikvision, DS-2CD2043G2-I". Mirrors
 * App\Services\Seo\PageResolver::productName.
 */
export function displayName(name) {
    return String(name ?? '').replace(/\s*,\s*/g, ', ').replace(/\s+/g, ' ').trim().replace(/^[\s,;]+|[\s,;]+$/g, '');
}
