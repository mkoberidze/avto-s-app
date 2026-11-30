import React from 'react';
import { X } from 'lucide-react';
import { useCart } from '../../contexts/CartContext.jsx';
import { useI18n } from '../../contexts/i18n.js';
import { PromotionCountdown } from './ui.jsx';

export default function PromoCodeBanner() {
    const t = useI18n();
    const { promo, promoExpiresAt, promoActive, promoNotice, clearPromoNotice } = useCart();

    if (!promoActive && !promoNotice) return null;

    const message = promoNotice === 'replaced'
        ? t('cart.promo_replaced')
        : promoNotice === 'applied'
            ? t('cart.promo_applied_home')
            : promoNotice === 'expired'
                ? t('cart.promo_expired_notice')
                : t('cart.promo_active_notice');

    return (
        <div className="border-b border-emerald-200 bg-emerald-50/90">
            <div className="container-shell flex items-center justify-between gap-3 py-2.5 text-xs sm:text-sm">
                <p role={promoNotice ? 'status' : 'note'} className="min-w-0 text-emerald-900">
                    <span className="font-semibold">{message}</span>
                    {promoActive ? (
                        <span className="ml-1 inline-flex flex-wrap items-center gap-x-2">
                            <strong>{promo.code} · −{promo.discount_percent}%</strong>
                            {promo.applies_to === 'brands' && promo.brands?.length ? (
                                <span>{t('cart.promo_brands')}: {promo.brands.join(', ')}</span>
                            ) : null}
                            <span>{t('cart.promo_remaining')} <PromotionCountdown endsAt={promoExpiresAt} /></span>
                        </span>
                    ) : null}
                </p>
                {promoNotice ? (
                    <button
                        type="button"
                        onClick={clearPromoNotice}
                        aria-label={t('common.close')}
                        className="grid size-8 shrink-0 place-items-center rounded-lg text-emerald-900 hover:bg-emerald-100"
                    >
                        <X size={16} />
                    </button>
                ) : null}
            </div>
        </div>
    );
}
