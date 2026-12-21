import { getJson, postJson } from './http.js';

const path = (code) => `/promo-codes/${encodeURIComponent(code)}`;

/** Active promo code, or a 404 when it does not exist or is not active. */
export const getPromoCode = (code, options) => getJson(path(code), undefined, options);

/** Record a promo-link visit (only call it for a code that exists). */
export const recordPromoVisit = (code, visitorKey) => postJson(`${path(code)}/visit`, { visitor_key: visitorKey });
