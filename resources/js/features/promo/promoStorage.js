import { timestamp } from '../../lib/dates.js';
import { randomHex } from '../../lib/random.js';
import { readItem, readJson, writeItem, writeJson } from '../../lib/storage.js';
import { isPromoActive } from '../cart/pricing.js';

export const PROMO_KEY = 'sentra_promo_code';
const VISITOR_KEY = 'sentra_promo_visitor';
// An applied code is remembered across reloads for one hour.
const PROMO_TTL_MS = 60 * 60 * 1000;

/** Promo codes are 3-32 letters, digits, "_" or "-". */
export function isPromoCodeFormat(code) {
    return /^[A-Za-z0-9_-]{3,32}$/.test(String(code || ''));
}

export function localExpiry(promo) {
    return timestamp(promo?.local_expires_at);
}

/** Build the stored promo object from an API payload. */
export function buildPromo(payload, { appliedAt = new Date().toISOString(), localExpiresAt, linkVisitKey = null } = {}) {
    return {
        ...payload,
        applied_at: appliedAt,
        expires_at: payload.ends_at,
        local_expires_at: localExpiresAt || new Date(timestamp(appliedAt) + PROMO_TTL_MS).toISOString(),
        link_visit_key: linkVisitKey,
    };
}

/** The stored promo, or null when missing, malformed or expired. */
export function readStoredPromo(now = Date.now()) {
    const stored = readJson(PROMO_KEY);
    if (!stored || typeof stored !== 'object' || typeof stored.code !== 'string') return null;
    const appliedAt = Number.isFinite(timestamp(stored.applied_at)) ? stored.applied_at : new Date(now).toISOString();
    const promo = buildPromo(stored, {
        appliedAt,
        localExpiresAt: Number.isFinite(localExpiry(stored)) ? stored.local_expires_at : undefined,
        linkVisitKey: stored.link_visit_key || null,
    });
    promo.expires_at = stored.expires_at || stored.ends_at;
    return isPromoActive(promo, now) && localExpiry(promo) > now ? promo : null;
}

export function writeStoredPromo(promo) {
    writeJson(PROMO_KEY, promo);
}

/** Per-tab visitor key sent with promo-link visits (64 hex chars). */
export function promoVisitorKey() {
    const existing = readItem(VISITOR_KEY, 'session');
    if (existing && /^[a-f0-9]{64}$/i.test(existing)) return existing;
    const key = randomHex(64);
    writeItem(VISITOR_KEY, key, 'session');
    return key;
}

export const samePromo = (a, b) => Boolean(a && b && a.code === b.code && a.applied_at === b.applied_at);
