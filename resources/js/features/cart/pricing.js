import { timestamp } from '../../lib/dates.js';
import { toCents } from '../../lib/money.js';

// Client-side mirror of the server pricing. The server always recomputes the
// total; these numbers are for display and for `expected_total`.

/** Unit price of a cart snapshot at `now`: the promotion price while it runs, otherwise the regular price. */
export function livePrice(snapshot, now = Date.now()) {
    const discounted = Number(snapshot?.price) || 0;
    if (snapshot?.discount_percent && timestamp(snapshot?.promotion_ends_at) > now) return discounted;
    return Number(snapshot?.original_price) || discounted;
}

export function promoExpiresAt(promo) {
    const expires = timestamp(promo?.expires_at || promo?.ends_at);
    return Number.isFinite(expires) ? new Date(expires).toISOString() : null;
}

export function isPromoActive(promo, now = Date.now()) {
    const expires = promoExpiresAt(promo);
    return Boolean(expires) && timestamp(expires) > now;
}

/**
 * Promo discount per cart line, in money units. Same algorithm as the server's
 * PromoDiscountAllocator: integer cents, largest-remainder distribution.
 */
export function promoLineDiscounts(items, promo, now = Date.now()) {
    const discounts = items.map(() => 0);
    if (!promo || !promo.expires_at || timestamp(promo.expires_at) <= now) return discounts;

    const percent = Number(promo.discount_percent);
    const eligibleLines = items
        .map((item, index) => ({
            index,
            totalCents: toCents(livePrice(item.snapshot, now)) * item.quantity,
            eligible: promo.applies_to !== 'brands'
                || (Array.isArray(promo.brands) && promo.brands.includes(item.snapshot.brand)),
        }))
        .filter((line) => line.eligible);
    const eligibleTotalCents = eligibleLines.reduce((sum, line) => sum + line.totalCents, 0);
    const targetDiscountCents = Math.floor((eligibleTotalCents * percent + 50) / 100);
    let allocatedCents = 0;
    const remainders = eligibleLines.map((line) => {
        const numerator = line.totalCents * percent;
        const discountCents = Math.floor(numerator / 100);
        discounts[line.index] = discountCents;
        allocatedCents += discountCents;
        return { index: line.index, remainder: numerator % 100 };
    });

    remainders.sort((left, right) => right.remainder - left.remainder || left.index - right.index);
    for (let remaining = targetDiscountCents - allocatedCents, i = 0; remaining > 0; remaining -= 1, i += 1) {
        discounts[remainders[i].index] += 1;
    }

    return discounts.map((cents) => cents / 100);
}

/** Totals of a cart at `now`. All sums are done in cents. */
export function cartTotals(items, promo, now = Date.now()) {
    const lineTotals = items.map((item) => toCents(livePrice(item.snapshot, now)) * item.quantity / 100);
    const subtotalCents = items.reduce((sum, item) => sum + toCents(livePrice(item.snapshot, now)) * item.quantity, 0);
    const promoActive = isPromoActive(promo, now);
    const linePromoDiscounts = promoActive ? promoLineDiscounts(items, promo, now) : items.map(() => 0);
    const promoDiscountCents = linePromoDiscounts.reduce((sum, discount) => sum + toCents(discount), 0);
    return {
        count: items.reduce((sum, item) => sum + item.quantity, 0),
        lineTotals,
        linePromoDiscounts,
        promoActive,
        subtotal: subtotalCents / 100,
        promoDiscount: promoDiscountCents / 100,
        total: Math.max(0, subtotalCents - promoDiscountCents) / 100,
    };
}
