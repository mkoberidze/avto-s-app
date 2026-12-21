import { readJson, writeJson } from '../../lib/storage.js';
import { MAX_QUANTITY } from '../../ui/QuantityStepper.jsx';
import { livePrice } from './pricing.js';

export const CART_KEY = 'sentra_cart';

export function clampQuantity(value) {
    const n = parseInt(value, 10);
    if (Number.isNaN(n) || n < 1) return 1;
    return Math.min(MAX_QUANTITY, n);
}

/** The product fields a cart line keeps (shown in the cart, used for the client-side total). */
export function snapshotFor(product) {
    return {
        name: product.name || '',
        price: Number(product.price) || 0,
        original_price: Number(product.original_price) || Number(product.price) || 0,
        discount_percent: Number(product.discount_percent) || 0,
        promotion_ends_at: product.promotion_ends_at || null,
        image: product.images?.[0] || product.image || '',
        product_code: product.product_code || '',
        brand: product.brand || '',
    };
}

function normalizeLine(raw) {
    const snapshot = raw.snapshot || {};
    return {
        id: String(raw.id),
        quantity: clampQuantity(raw.quantity),
        snapshot: {
            name: snapshot.name || '',
            price: Number(snapshot.price) || 0,
            original_price: Number(snapshot.original_price) || Number(snapshot.price) || 0,
            discount_percent: Number(snapshot.discount_percent) || 0,
            promotion_ends_at: snapshot.promotion_ends_at || null,
            image: snapshot.image || '',
            product_code: snapshot.product_code || '',
            brand: snapshot.brand || '',
        },
    };
}

export function readCart() {
    const raw = readJson(CART_KEY);
    return Array.isArray(raw) ? raw.filter((line) => line && line.id).map(normalizeLine) : [];
}

export function writeCart(items) {
    writeJson(CART_KEY, items);
}

/** Replace snapshots with fresh product data; lines for products not in `products` are left as they are. */
export function withFreshSnapshots(items, products) {
    const byId = new Map(products.map((product) => [String(product.id), product]));
    let changed = false;
    const next = items.map((item) => {
        const product = byId.get(item.id);
        if (!product) return item;
        const snapshot = snapshotFor(product);
        if (JSON.stringify(snapshot) === JSON.stringify(item.snapshot)) return item;
        changed = true;
        return { ...item, snapshot };
    });
    return changed ? next : items;
}

/**
 * Apply the server's prices from a 409 `order_total_changed` response
 * (`items: [{ product_id, unit_price, quantity }]`) so the next submission
 * sends a total the server agrees with.
 */
export function withServerQuote(items, quoteItems, now = Date.now()) {
    const byId = new Map((quoteItems || []).map((row) => [String(row.product_id), row]));
    return items.map((item) => {
        const row = byId.get(item.id);
        if (!row) return item;
        const unitPrice = Number(row.unit_price) || 0;
        let snapshot = { ...item.snapshot, price: unitPrice };
        if (livePrice(snapshot, now) !== unitPrice) {
            snapshot = { ...snapshot, original_price: unitPrice, discount_percent: 0, promotion_ends_at: null };
        }
        return { ...item, quantity: clampQuantity(row.quantity ?? item.quantity), snapshot };
    });
}
