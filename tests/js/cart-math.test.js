import { describe, expect, it } from 'vitest';
import cases from '../fixtures/promo-allocation-cases.json';
import { livePrice, promoLineDiscounts } from './support/modules.js';

const FUTURE = new Date(Date.now() + 86_400_000).toISOString();
const PAST = new Date(Date.now() - 1000).toISOString();

function item(priceCents, quantity = 1, brand = 'AJAX') {
    return { id: String(priceCents), quantity, snapshot: { price: priceCents / 100, brand } };
}

function promo(percent, extra = {}) {
    return { code: 'X', discount_percent: percent, applies_to: 'all', brands: [], expires_at: FUTURE, ...extra };
}

describe('promoLineDiscounts must match the server PromoDiscountAllocator', () => {
    // Same cases as tests/Unit/PromoDiscountAllocatorTest::test_shared_fixture_cases_match
    it.each(cases)('$name', ({ lines, percent, expected }) => {
        const discounts = promoLineDiscounts(lines.map((cents) => item(cents)), promo(percent));
        expect(discounts.map((d) => Math.round(d * 100))).toEqual(expected);
    });

    it('quantity is applied before allocating (line total = unit cents x qty)', () => {
        // 2 x 100.00 + 1 x 76.50 at 10% => 20.00 and 7.65 (same as backend OrderTest)
        expect(promoLineDiscounts([item(10000, 2), item(7650, 1)], promo(10))).toEqual([20, 7.65]);
    });

    it('brand-scoped promo only discounts eligible lines', () => {
        const items = [item(10000, 1, 'Hikvision'), item(9000, 1, 'AJAX')];
        expect(promoLineDiscounts(items, promo(10, { applies_to: 'brands', brands: ['AJAX'] }))).toEqual([0, 9]);
    });

    it('brand-scoped promo with no eligible lines gives zero discount', () => {
        const items = [item(10000, 1, 'Hikvision')];
        expect(promoLineDiscounts(items, promo(10, { applies_to: 'brands', brands: ['AJAX'] }))).toEqual([0]);
    });

    it('expired or missing promo gives zero discounts', () => {
        expect(promoLineDiscounts([item(10000)], promo(10, { expires_at: PAST }))).toEqual([0]);
        expect(promoLineDiscounts([item(10000)], null)).toEqual([0]);
        expect(promoLineDiscounts([], promo(10))).toEqual([]);
    });

    it('discounts always sum to the rounded order discount', () => {
        const lines = [1999, 1, 1, 4567, 333, 12345];
        for (const percent of [1, 7, 13, 33, 90]) {
            const discounts = promoLineDiscounts(lines.map((c) => item(c)), promo(percent));
            const sumCents = discounts.reduce((sum, d) => sum + Math.round(d * 100), 0);
            const total = lines.reduce((a, b) => a + b, 0);
            expect(sumCents).toBe(Math.floor((total * percent + 50) / 100));
        }
    });
});

describe('livePrice', () => {
    it('uses the discounted price while the brand promotion runs', () => {
        expect(livePrice({ price: 76.5, original_price: 90, discount_percent: 15, promotion_ends_at: FUTURE })).toBe(76.5);
    });

    it('falls back to the original price once the promotion ended', () => {
        expect(livePrice({ price: 76.5, original_price: 90, discount_percent: 15, promotion_ends_at: PAST })).toBe(90);
    });

    it('plain price without promotion', () => {
        expect(livePrice({ price: 100 })).toBe(100);
        expect(livePrice(undefined)).toBe(0);
    });
});
