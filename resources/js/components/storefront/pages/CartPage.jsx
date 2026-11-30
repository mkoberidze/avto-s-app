import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { ChevronRight } from 'lucide-react';
import { useI18n } from '../../../contexts/i18n.js';
import { useCart } from '../../../contexts/CartContext.jsx';
import { Button, CartLines, EmptyState, Price, PromotionCountdown } from '../ui.jsx';

export default function CartPage() {
    const t = useI18n();
    const { items, promo, promoExpiresAt, promoActive, promoDiscount, applyPromoCode, validatePromoCode, removePromoCode } = useCart();
    const [code, setCode] = useState('');
    const [busy, setBusy] = useState(false);
    const [promoError, setPromoError] = useState('');
    const [promoNotice, setPromoNotice] = useState('');

    useEffect(() => {
        if (promo) setCode(promo.code);
    }, [promo]);

    useEffect(() => {
        validatePromoCode();
    }, [validatePromoCode, promo?.code, promo?.applied_at]);

    async function submitPromo(event) {
        event.preventDefault();
        setBusy(true);
        setPromoError('');
        setPromoNotice('');
        try {
            const result = await applyPromoCode(code);
            setCode(result.promo.code);
            setPromoNotice(t(result.replaced ? 'cart.promo_replaced' : 'cart.promo_applied'));
        } catch (error) {
            setPromoError(error?.response?.status === 404 ? t('cart.promo_invalid') : t('cart.promo_error'));
        } finally {
            setBusy(false);
        }
    }

    function removePromo() {
        removePromoCode();
        setPromoNotice('');
        setPromoError('');
        setCode('');
    }

    return (
        <div className="container-shell py-10">
            <div className="mb-8 flex items-center gap-2 text-sm text-muted">
                <Link to="/">{t('nav.home')}</Link>
                <ChevronRight size={14} />
                <span className="text-navy">{t('cart.title')}</span>
            </div>
            <h1 className="section-title mb-8">{t('cart.title')}</h1>
            <form onSubmit={submitPromo} className="mb-8 max-w-xl rounded-xl border border-line bg-surface p-4">
                <label className="form-label">
                    {t('cart.promo_label')}
                    <div className="mt-2 flex gap-2">
                        <input
                            value={code}
                            onChange={(event) => setCode(event.target.value)}
                            className="form-input min-w-0 bg-white"
                            maxLength={32}
                            autoComplete="off"
                            aria-label={t('cart.promo_label')}
                        />
                        <Button type="submit" className="shrink-0 px-3" disabled={busy || !code.trim()}>
                            {busy ? t('cart.promo_applying') : t('cart.promo_apply')}
                        </Button>
                    </div>
                </label>
                {promo && promoActive ? (
                    <div className="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm text-emerald-700">
                        <span className="font-semibold">{promo.code} · −{promo.discount_percent}%</span>
                        <button type="button" onClick={removePromo} className="font-semibold underline">{t('cart.promo_remove')}</button>
                        <PromotionCountdown endsAt={promoExpiresAt} />
                    </div>
                ) : null}
                {promoNotice ? <p role="status" className="mt-3 text-sm font-semibold text-emerald-700">{promoNotice}</p> : null}
                {promoError ? <p role="alert" className="mt-3 text-sm font-semibold text-red-600">{promoError}</p> : null}
            </form>
            {items.length ? (
                <div className="grid gap-8 lg:grid-cols-[1fr_22rem]">
                    <div className="rounded-xl border border-line bg-white px-5">
                        <CartLines />
                    </div>
                    <aside className="h-fit rounded-xl bg-surface p-6">
                        <h2 className="text-lg font-bold text-navy">{t('cart.total')}</h2>
                        <div className="my-5 space-y-3 border-y border-line py-5">
                            <div className="flex justify-between text-sm text-muted">
                                <span>{t('cart.subtotal')}</span>
                                <Price value={subtotal} />
                            </div>
                            {promo && promoActive ? (
                                <div className="flex justify-between gap-2 text-sm font-semibold text-emerald-700">
                                    <span>{t('cart.promo_total_discount')} ({promo.code})</span>
                                    <span className="shrink-0 whitespace-nowrap">−{promoDiscount.toFixed(2)} ₾</span>
                                </div>
                            ) : null}
                            <div className="flex justify-between text-sm text-muted">
                                <span>{t('home.delivery')}</span>
                                <span>—</span>
                            </div>
                        </div>
                        <div className="mb-6 flex items-center justify-between">
                            <strong>{t('cart.total')}</strong>
                            <Price value={total} size="large" />
                        </div>
                        <p className="mb-4 text-xs text-muted">{t('cart.display_note')}</p>
                        <Link to="/checkout"><Button className="w-full">{t('cart.proceed')}</Button></Link>
                    </aside>
                </div>
            ) : (
                <>
                    <EmptyState cart />
                    <div className="mt-5 text-center">
                        <Link to="/products"><Button variant="ghost">{t('cart.continue')}</Button></Link>
                    </div>
                </>
            )}
        </div>
    );
}
