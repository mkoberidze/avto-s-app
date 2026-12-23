import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';
import { getProductsByIds } from '../../api/catalog.js';
import { errorStatus } from '../../api/http.js';
import { getPromoCode, recordPromoVisit } from '../../api/promoCodes.js';
import { useDeadlineNow } from '../../hooks/useNow.js';
import { timestamp } from '../../lib/dates.js';
import { onLogout } from '../../lib/session.js';
import { isPurchasable } from '../catalog/product.js';
import {
    buildPromo, localExpiry, PROMO_KEY, promoVisitorKey, readStoredPromo, samePromo, writeStoredPromo,
} from '../promo/promoStorage.js';
import { CART_KEY, clampQuantity, readCart, snapshotFor, withFreshSnapshots, withServerQuote, writeCart } from './cartStorage.js';
import { cartTotals, isPromoActive, promoExpiresAt } from './pricing.js';

export { livePrice, promoLineDiscounts } from './pricing.js';

const CartContext = createContext(null);
const PRICE_REFRESH_MS = 60_000;
const PROMO_RECHECK_MS = 60_000;

export function CartProvider({ children }) {
    // Lazy initializers: the stored cart is there on the first render (no empty flash).
    const [items, setItems] = useState(readCart);
    const [promo, setPromo] = useState(() => readStoredPromo());
    const [promoNotice, setPromoNotice] = useState('');
    const [drawerOpen, setDrawerOpen] = useState(false);
    // Ids the last price refresh did not return (hidden, out of feed or deleted).
    const [unavailableIds, setUnavailableIds] = useState(() => new Set());
    const itemsRef = useRef(items);
    const promoRef = useRef(promo);

    // Re-render only when something expires (a promo code or a brand promotion).
    const { now, refreshNow } = useDeadlineNow([
        timestamp(promoExpiresAt(promo)),
        localExpiry(promo),
        ...items.map((item) => timestamp(item.snapshot.promotion_ends_at)),
    ]);

    useEffect(() => { itemsRef.current = items; writeCart(items); }, [items]);
    useEffect(() => { promoRef.current = promo; }, [promo]);

    // Keep the applied promo across reloads, but only for its local TTL.
    useEffect(() => {
        writeStoredPromo(promo && localExpiry(promo) > now ? promo : null);
    }, [promo, now]);

    const replacePromo = useCallback((next, notice) => {
        promoRef.current = next;
        setPromo(next);
        if (notice !== undefined) setPromoNotice(notice);
    }, []);

    const clearPromo = useCallback((notice = '') => replacePromo(null, notice), [replacePromo]);

    // An expired promo is dropped with a notice.
    useEffect(() => {
        if (promo && !isPromoActive(promo, now)) clearPromo('expired');
    }, [promo, now, clearPromo]);

    // Other tabs: mirror their cart and promo changes.
    useEffect(() => {
        function onStorage(event) {
            if (event.key === null || event.key === CART_KEY) setItems(readCart());
            if (event.key === null || event.key === PROMO_KEY) {
                const stored = readStoredPromo();
                const current = promoRef.current;
                if (stored) {
                    if (!samePromo(stored, current)) replacePromo(stored);
                } else if (current && localExpiry(current) > Date.now()) {
                    replacePromo(null, '');
                }
            }
        }
        window.addEventListener('storage', onStorage);
        return () => window.removeEventListener('storage', onStorage);
    }, [replacePromo]);

    /** Re-fetch every cart product in ONE request and update the snapshots. */
    const refreshPrices = useCallback(async ({ signal } = {}) => {
        const ids = itemsRef.current.map((item) => item.id);
        if (!ids.length) return;
        const products = await getProductsByIds(ids, { signal });
        const returned = new Set(products.map((product) => String(product.id)));
        setUnavailableIds(new Set(ids.filter((id) => !returned.has(id))));
        setItems((current) => withFreshSnapshots(current, products));
    }, []);

    const itemIds = items.map((item) => item.id).join(',');
    useEffect(() => {
        if (!itemIds) return undefined;
        const controller = new AbortController();
        const refresh = () => refreshPrices({ signal: controller.signal }).catch(() => {});
        refresh();
        const interval = window.setInterval(refresh, PRICE_REFRESH_MS);
        return () => {
            controller.abort();
            window.clearInterval(interval);
        };
    }, [itemIds, refreshPrices]);

    /** Ask the server whether the applied promo code is still valid. */
    const validatePromoCode = useCallback(async () => {
        const current = promoRef.current;
        if (!current) return false;
        if (!isPromoActive(current)) {
            clearPromo('expired');
            return false;
        }
        try {
            const payload = await getPromoCode(current.code);
            if (!samePromo(promoRef.current, current)) return false;
            const validated = buildPromo(payload, {
                appliedAt: current.applied_at,
                localExpiresAt: current.local_expires_at,
                linkVisitKey: current.link_visit_key || null,
            });
            if (!isPromoActive(validated)) {
                clearPromo('expired');
                return false;
            }
            replacePromo(validated);
            return true;
        } catch (error) {
            if (errorStatus(error) === 404 && samePromo(promoRef.current, current)) clearPromo('expired');
            return false;
        }
    }, [clearPromo, replacePromo]);

    // A promo restored from storage is re-checked once on start.
    useEffect(() => {
        validatePromoCode();
    }, [validatePromoCode]);

    // ...and again when the tab comes back and every minute.
    const hasPromo = Boolean(promo);
    useEffect(() => {
        if (!hasPromo) return undefined;
        const recheck = () => {
            if (document.visibilityState !== 'visible') return;
            refreshNow();
            validatePromoCode();
        };
        const interval = window.setInterval(() => {
            if (document.visibilityState === 'visible') validatePromoCode();
        }, PROMO_RECHECK_MS);
        window.addEventListener('focus', recheck);
        document.addEventListener('visibilitychange', recheck);
        return () => {
            window.clearInterval(interval);
            window.removeEventListener('focus', recheck);
            document.removeEventListener('visibilitychange', recheck);
        };
    }, [hasPromo, validatePromoCode, refreshNow]);

    /**
     * Apply a promo code. `viaLink` records a promo-link visit (POST) instead of
     * a plain lookup; only use it for a code that is known to exist.
     */
    const applyPromoCode = useCallback(async (code, { viaLink = false } = {}) => {
        const normalized = String(code || '').trim();
        if (!normalized) throw new Error('promo_code_required');
        const visitorKey = viaLink ? promoVisitorKey() : null;
        const payload = viaLink ? await recordPromoVisit(normalized, visitorKey) : await getPromoCode(normalized);
        const previous = promoRef.current;
        const sameCode = previous?.code === payload.code;
        const next = buildPromo(payload, {
            linkVisitKey: viaLink ? visitorKey : (sameCode ? previous.link_visit_key || null : null),
        });
        const replaced = Boolean(previous && !sameCode);
        replacePromo(next, sameCode ? undefined : (replaced ? 'replaced' : 'applied'));
        return { promo: next, replaced, sameCode };
    }, [replacePromo]);

    const removePromoCode = useCallback(() => clearPromo(''), [clearPromo]);
    const clearPromoNotice = useCallback(() => setPromoNotice(''), []);

    const addItem = useCallback((product, quantity = 1) => {
        if (!isPurchasable(product)) return;
        const id = String(product.id);
        const qty = clampQuantity(quantity);
        setItems((current) => {
            const existing = current.find((item) => item.id === id);
            if (!existing) return [...current, { id, quantity: qty, snapshot: snapshotFor(product) }];
            return current.map((item) => (item.id === id
                ? { ...item, quantity: clampQuantity(item.quantity + qty), snapshot: snapshotFor(product) }
                : item));
        });
        setDrawerOpen(true);
    }, []);

    const setQuantity = useCallback((id, quantity) => {
        const qty = clampQuantity(quantity);
        setItems((current) => current.map((item) => (item.id === String(id) ? { ...item, quantity: qty } : item)));
    }, []);

    const removeItem = useCallback((id) => {
        setItems((current) => current.filter((item) => item.id !== String(id)));
    }, []);

    /** Use the server's prices from a 409 `order_total_changed` response. */
    const applyServerQuote = useCallback((quoteItems) => {
        setItems((current) => withServerQuote(current, quoteItems));
    }, []);

    const clear = useCallback(() => {
        setItems([]);
        clearPromo('');
        setDrawerOpen(false);
    }, [clearPromo]);

    // Signing out empties the cart and the promo for the next person on this device.
    useEffect(() => onLogout(clear), [clear]);

    const openDrawer = useCallback(() => setDrawerOpen(true), []);
    const closeDrawer = useCallback(() => setDrawerOpen(false), []);

    const totals = useMemo(() => cartTotals(items, promo, now), [items, promo, now]);

    const value = useMemo(() => ({
        items,
        unavailableIds,
        promo,
        promoExpiresAt: promo ? promoExpiresAt(promo) : null,
        promoNotice,
        drawerOpen,
        ...totals,
        openDrawer,
        closeDrawer,
        addItem,
        setQuantity,
        removeItem,
        clear,
        applyPromoCode,
        validatePromoCode,
        removePromoCode,
        clearPromoNotice,
        refreshPrices,
        applyServerQuote,
    }), [
        items, unavailableIds, promo, promoNotice, drawerOpen, totals, openDrawer, closeDrawer, addItem, setQuantity, removeItem, clear,
        applyPromoCode, validatePromoCode, removePromoCode, clearPromoNotice, refreshPrices, applyServerQuote,
    ]);

    return <CartContext.Provider value={value}>{children}</CartContext.Provider>;
}

export function useCart() {
    const ctx = useContext(CartContext);
    if (!ctx) throw new Error('useCart must be used within a CartProvider');
    return ctx;
}
