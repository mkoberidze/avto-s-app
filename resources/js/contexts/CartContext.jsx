import React, { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';
import axios from 'axios';
import { getProduct } from '../api/catalog.js';

const CartContext = createContext(null);
const STORAGE_KEY = 'sentra_cart';
const PROMO_STORAGE_KEY = 'sentra_promo_code';
const PROMO_VISITOR_KEY = 'sentra_promo_visitor';
const PROMO_TTL_MS = 60 * 60 * 1000;

function promoExpiration(promo) {
    const expiresAt = Date.parse(promo?.expires_at || promo?.ends_at || '');
    return Number.isFinite(expiresAt) ? new Date(expiresAt).toISOString() : null;
}

function isPromoExpired(promo, currentTime = Date.now()) {
    const expiresAt = promoExpiration(promo);
    return !expiresAt || Date.parse(expiresAt) <= currentTime;
}

function removeStoredPromoIfExpired(promo, currentTime = Date.now()) {
    const localExpiresAt = Date.parse(promo?.local_expires_at || '');
    if (!Number.isFinite(localExpiresAt) || localExpiresAt > currentTime) return;

    const stored = storedPromo();
    if (stored?.promo?.applied_at === promo.applied_at) persistPromoCode(null);
}

function hydrateStoredPromo(promo, currentTime = Date.now()) {
    if (!promo || typeof promo.code !== 'string') return null;

    const expiresAt = promo.expires_at || promo.ends_at;
    if (!Number.isFinite(Date.parse(expiresAt || '')) || Date.parse(expiresAt) <= currentTime) return null;

    const appliedAt = Number.isFinite(Date.parse(promo.applied_at || ''))
        ? promo.applied_at
        : new Date(currentTime).toISOString();
    const localExpiresAt = Number.isFinite(Date.parse(promo.local_expires_at || ''))
        ? promo.local_expires_at
        : new Date(Date.parse(appliedAt) + PROMO_TTL_MS).toISOString();
    const hydrated = {
        ...promo,
        applied_at: appliedAt,
        expires_at: expiresAt,
        local_expires_at: localExpiresAt,
    };

    return isPromoExpired(hydrated, currentTime) ? null : hydrated;
}

function getPromoVisitorKey() {
    try {
        const existing = sessionStorage.getItem(PROMO_VISITOR_KEY);
        if (existing && /^[a-f0-9]{64}$/i.test(existing)) return existing;
        const key = crypto.randomUUID().replace(/-/g, '') + crypto.randomUUID().replace(/-/g, '');
        sessionStorage.setItem(PROMO_VISITOR_KEY, key);
        return key;
    } catch (error) {
        console.error('Unable to persist promo visit session', error);
        return crypto.randomUUID().replace(/-/g, '') + crypto.randomUUID().replace(/-/g, '');
    }
}

function storedPromo() {
    try {
        const stored = localStorage.getItem(PROMO_STORAGE_KEY);
        if (!stored) return null;
        try {
            const parsed = JSON.parse(stored);
            if (parsed && typeof parsed === 'object' && typeof parsed.code === 'string') {
                return { code: parsed.code, promo: parsed };
            }
        } catch {
            return { code: stored, promo: null };
        }
        return { code: stored, promo: null };
    } catch (error) {
        console.error('Unable to read stored promo code', error);
        return null;
    }
}

function persistPromoCode(promo) {
    try {
        if (promo) localStorage.setItem(PROMO_STORAGE_KEY, JSON.stringify(promo));
        else localStorage.removeItem(PROMO_STORAGE_KEY);
    } catch (error) {
        console.error('Unable to persist promo code', error);
    }
}

function clampQty(value) {
    const n = parseInt(value, 10);
    if (Number.isNaN(n) || n < 1) return 1;
    return Math.min(99, n);
}

export function livePrice(snapshot, now = Date.now()) {
    const discounted = Number(snapshot?.price) || 0;
    const endsAt = Date.parse(snapshot?.promotion_ends_at || '');
    if (snapshot?.discount_percent && endsAt > now) return discounted;
    return Number(snapshot?.original_price) || discounted;
}

export function promoLineDiscounts(items, promo, now = Date.now()) {
    const discounts = items.map(() => 0);
    if (!promo || !promo.expires_at || Date.parse(promo.expires_at) <= now) return discounts;

    const eligibleLines = items
        .map((item, index) => ({
            index,
            totalCents: Math.round(livePrice(item.snapshot, now) * 100) * item.quantity,
            eligible: promo.applies_to !== 'brands'
                || (Array.isArray(promo.brands) && promo.brands.includes(item.snapshot.brand)),
        }))
        .filter((line) => line.eligible);
    const eligibleTotalCents = eligibleLines.reduce((sum, line) => sum + line.totalCents, 0);
    const targetDiscountCents = Math.floor((eligibleTotalCents * Number(promo.discount_percent) + 50) / 100);
    let allocatedCents = 0;
    const remainders = eligibleLines.map((line) => {
        const numerator = line.totalCents * Number(promo.discount_percent);
        const discountCents = Math.floor(numerator / 100);
        discounts[line.index] = discountCents;
        allocatedCents += discountCents;
        return { index: line.index, remainder: numerator % 100 };
    });

    remainders.sort((left, right) => right.remainder - left.remainder || left.index - right.index);
    for (let remaining = targetDiscountCents - allocatedCents, index = 0; remaining > 0; remaining -= 1, index += 1) {
        discounts[remainders[index].index] += 1;
    }

    return discounts.map((discountCents) => discountCents / 100);
}

function readCart() {
    try {
        const raw = JSON.parse(localStorage.getItem(STORAGE_KEY) || '[]');
        if (!Array.isArray(raw)) return [];
        return raw
            .filter((item) => item && item.id)
            .map((item) => ({
                id: String(item.id),
                quantity: clampQty(item.quantity),
                snapshot: {
                    name: item.snapshot?.name || '',
                    price: Number(item.snapshot?.price) || 0,
                    original_price: Number(item.snapshot?.original_price) || Number(item.snapshot?.price) || 0,
                    discount_percent: Number(item.snapshot?.discount_percent) || 0,
                    promotion_ends_at: item.snapshot?.promotion_ends_at || null,
                    image: item.snapshot?.image || '',
                    product_code: item.snapshot?.product_code || '',
                    brand: item.snapshot?.brand || '',
                },
            }));
    } catch {
        return [];
    }
}

export function CartProvider({ children }) {
    const [items, setItems] = useState([]);
    const [promo, setPromo] = useState(null);
    const [promoNotice, setPromoNotice] = useState('');
    const [drawerOpen, setDrawerOpen] = useState(false);
    const [now, setNow] = useState(Date.now());
    const promoRef = useRef(null);

    useEffect(() => {
        promoRef.current = promo;
    }, [promo]);

    const clearPromo = useCallback((notice = '') => {
        promoRef.current = null;
        setPromo(null);
        persistPromoCode(null);
        if (notice) setPromoNotice(notice);
    }, []);

    const validatePromoCode = useCallback(async () => {
        const currentPromo = promoRef.current;
        if (!currentPromo) return false;
        if (isPromoExpired(currentPromo)) {
            clearPromo('expired');
            return false;
        }

        try {
            const response = await axios.get(`/api/promo-codes/${encodeURIComponent(currentPromo.code)}`);
            if (
                promoRef.current?.code !== currentPromo.code
                || promoRef.current?.applied_at !== currentPromo.applied_at
            ) {
                return false;
            }

            const validated = {
                ...response.data,
                applied_at: currentPromo.applied_at,
                expires_at: response.data.ends_at,
                local_expires_at: currentPromo.local_expires_at,
                link_visit_key: currentPromo.link_visit_key || null,
            };
            if (isPromoExpired(validated)) {
                clearPromo('expired');
                return false;
            }

            promoRef.current = validated;
            setPromo(validated);
            removeStoredPromoIfExpired(validated);
            if (Date.parse(validated.local_expires_at) > Date.now()) persistPromoCode(validated);
            return true;
        } catch (error) {
            if (error?.response?.status === 404) {
                if (
                    promoRef.current?.code === currentPromo.code
                    && promoRef.current?.applied_at === currentPromo.applied_at
                ) {
                    clearPromo('expired');
                }
                return false;
            }
            console.error('Unable to validate active promo code', error);
            return false;
        }
    }, [clearPromo]);

    useEffect(() => {
        setItems(readCart());
        const stored = storedPromo();
        if (!stored) return;
        const hydrated = hydrateStoredPromo(stored.promo);
        if (!hydrated || hydrated.code !== stored.code) {
            persistPromoCode(null);
            return;
        }
        promoRef.current = hydrated;
        setPromo(hydrated);
        persistPromoCode(hydrated);
    }, []);

    useEffect(() => {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(items));
        } catch {}
    }, [items]);

    const itemIds = items.map((item) => item.id).join(',');
    useEffect(() => {
        if (!itemIds) return undefined;
        let cancelled = false;
        const refresh = async () => {
            try {
                const products = await Promise.all(itemIds.split(',').map((id) => getProduct(id)));
                if (cancelled) return;
                const byId = new Map(products.map((product) => [String(product.id), product]));
                setItems((current) => current.map((item) => {
                    const product = byId.get(item.id);
                    if (!product) return item;
                    return { ...item, snapshot: snapshotFor(product) };
                }));
            } catch (error) {
                if (!cancelled) console.error('Unable to refresh cart prices', error);
            }
        };
        refresh();
        const interval = window.setInterval(refresh, 60_000);
        return () => {
            cancelled = true;
            window.clearInterval(interval);
        };
    }, [itemIds]);

    useEffect(() => {
        if (!items.length && !promo) return undefined;
        const interval = window.setInterval(() => setNow(Date.now()), 1000);
        return () => window.clearInterval(interval);
    }, [items.length, Boolean(promo)]);

    useEffect(() => {
        if (!promo) return undefined;
        if (isPromoExpired(promo, now)) clearPromo('expired');
    }, [promo, now, clearPromo]);

    useEffect(() => {
        if (promo) removeStoredPromoIfExpired(promo, now);
    }, [promo, now]);

    useEffect(() => {
        const recheck = () => {
            setNow(Date.now());
            if (document.visibilityState === 'visible') validatePromoCode();
        };
        window.addEventListener('focus', recheck);
        document.addEventListener('visibilitychange', recheck);
        return () => {
            window.removeEventListener('focus', recheck);
            document.removeEventListener('visibilitychange', recheck);
        };
    }, [validatePromoCode]);

    useEffect(() => {
        if (!promo) return undefined;
        const interval = window.setInterval(validatePromoCode, 60_000);
        return () => window.clearInterval(interval);
    }, [promo?.code, promo?.applied_at, validatePromoCode]);

    function addItem(product, quantity = 1) {
        if (!product?.in_stock || !(Number(product.price) > 0) || product.price_on_request) {
            return;
        }
        const id = String(product.id);
        const qty = clampQty(quantity);
        setItems((prev) => {
            const existing = prev.find((item) => item.id === id);
            if (existing) {
                return prev.map((item) =>
                    item.id === id
                        ? { ...item, quantity: clampQty(item.quantity + qty), snapshot: snapshotFor(product) }
                        : item
                );
            }
            return [
                ...prev,
                {
                    id,
                    quantity: qty,
                    snapshot: snapshotFor(product),
                },
            ];
        });
        setDrawerOpen(true);
    }

    function setQuantity(id, quantity) {
        const qty = clampQty(quantity);
        setItems((prev) => prev.map((item) => (item.id === String(id) ? { ...item, quantity: qty } : item)));
    }

    function removeItem(id) {
        setItems((prev) => prev.filter((item) => item.id !== String(id)));
    }

    function clear() {
        setItems([]);
        promoRef.current = null;
        setPromo(null);
        setPromoNotice('');
        persistPromoCode(null);
    }

    const applyPromoCode = useCallback(async (code, { viaLink = false } = {}) => {
        const normalizedCode = String(code || '').trim();
        if (!normalizedCode) throw new Error('Promo code is required.');
        const visitorKey = viaLink ? getPromoVisitorKey() : null;
        const response = viaLink
            ? await axios.post(`/api/promo-codes/${encodeURIComponent(normalizedCode)}/visit`, { visitor_key: visitorKey })
            : await axios.get(`/api/promo-codes/${encodeURIComponent(normalizedCode)}`);
        const previous = promoRef.current;
        const sameCode = previous?.code === response.data.code;
        const appliedAt = new Date().toISOString();
        const appliedAtTime = Date.parse(appliedAt);
        const nextPromo = {
            ...response.data,
            applied_at: appliedAt,
            expires_at: response.data.ends_at,
            local_expires_at: new Date(appliedAtTime + PROMO_TTL_MS).toISOString(),
            link_visit_key: viaLink ? visitorKey : sameCode ? previous.link_visit_key || null : null,
        };
        promoRef.current = nextPromo;
        setPromo(nextPromo);
        persistPromoCode(nextPromo);
        const replaced = Boolean(previous && !sameCode);
        if (!sameCode) setPromoNotice(replaced ? 'replaced' : 'applied');
        return { promo: nextPromo, replaced, sameCode };
    }, []);

    const removePromoCode = useCallback(() => {
        clearPromo();
        setPromoNotice('');
    }, [clearPromo]);

    const refreshPrices = useCallback(async () => {
        if (!items.length) return;
        try {
            const products = await Promise.all(items.map((item) => getProduct(item.id)));
            const byId = new Map(products.map((product) => [String(product.id), product]));
            setItems((current) => current.map((item) => {
                const product = byId.get(item.id);
                return product ? { ...item, snapshot: snapshotFor(product) } : item;
            }));
        } catch (error) {
            console.error('Unable to refresh cart prices', error);
        }
    }, [items]);

    const count = items.reduce((sum, item) => sum + item.quantity, 0);
    const subtotalCents = items.reduce(
        (sum, item) => sum + Math.round(livePrice(item.snapshot, now) * 100) * item.quantity,
        0
    );
    const subtotal = subtotalCents / 100;
    const promoExpiresAt = promo ? promoExpiration(promo) : null;
    const promoActive = promo && promoExpiresAt && Date.parse(promoExpiresAt) > now;
    const linePromoDiscounts = promoActive ? promoLineDiscounts(items, promo, now) : items.map(() => 0);
    const promoDiscountCents = linePromoDiscounts.reduce((sum, discount) => sum + Math.round(discount * 100), 0);
    const promoDiscount = promoDiscountCents / 100;
    const total = Math.max(0, subtotalCents - promoDiscountCents) / 100;

    const value = useMemo(
        () => ({
            items,
            promo,
            promoExpiresAt,
            promoNotice,
            promoActive,
            promoDiscount,
            linePromoDiscounts,
            subtotal,
            now,
            count,
            total,
            drawerOpen,
            openDrawer: () => setDrawerOpen(true),
            closeDrawer: () => setDrawerOpen(false),
            addItem,
            setQuantity,
            removeItem,
            clear,
            applyPromoCode,
            validatePromoCode,
            removePromoCode,
            refreshPrices,
            clearPromoNotice: () => setPromoNotice(''),
        }),
        [items, promo, promoExpiresAt, promoNotice, promoActive, promoDiscount, linePromoDiscounts, subtotal, count, total, drawerOpen, now, applyPromoCode, validatePromoCode, removePromoCode, refreshPrices]
    );

    return <CartContext.Provider value={value}>{children}</CartContext.Provider>;
}

function snapshotFor(product) {
    return {
        name: product.name || '',
        price: Number(product.price) || 0,
        original_price: Number(product.original_price) || Number(product.price) || 0,
        discount_percent: Number(product.discount_percent) || 0,
        promotion_ends_at: product.promotion_ends_at || null,
        image: product.images?.[0] || '',
        product_code: product.product_code || '',
        brand: product.brand || '',
    };
}

export function useCart() {
    const ctx = useContext(CartContext);
    if (!ctx) throw new Error('useCart must be used within a CartProvider');
    return ctx;
}
