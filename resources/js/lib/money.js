/** Integer cents for a money amount (all cart math is done in cents). */
export function toCents(value) {
    const n = Number(value);
    return Number.isFinite(n) ? Math.round(n * 100) : 0;
}

/** "12.50 ₾". Used for every price shown in the storefront and the admin panel. */
export function formatMoney(value) {
    const n = Number(value);
    return `${(Number.isFinite(n) ? n : 0).toFixed(2)} ₾`;
}
