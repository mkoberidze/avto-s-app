import { randomHex } from '../../lib/random.js';
import { readJson, writeJson } from '../../lib/storage.js';

// `client_token` makes order submission idempotent: a retried submission of the
// same cart (double click, lost response, reload) reuses the token so the
// server returns the existing order instead of creating a second one.
const KEY = 'sentra_checkout_token';

/** Identifies the cart content the token belongs to. */
export function cartSignature(items, promoCode) {
    return `${items.map((item) => `${item.id}x${item.quantity}`).join(',')}|${promoCode || ''}`;
}

export function checkoutToken(signature) {
    const stored = readJson(KEY, 'session');
    if (stored?.signature === signature && /^[a-f0-9]{64}$/.test(stored.token || '')) return stored.token;
    const token = randomHex(64);
    writeJson(KEY, { signature, token }, 'session');
    return token;
}

export function clearCheckoutToken() {
    writeJson(KEY, null, 'session');
}
