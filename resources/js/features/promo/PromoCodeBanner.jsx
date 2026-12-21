import { X } from 'lucide-react';
import { useI18n } from '../../lib/i18n.js';
import Countdown from '../../ui/Countdown.jsx';
import { useCart } from '../cart/CartContext.jsx';

const NOTICE_MESSAGES = {
    replaced: 'cart.promo_replaced',
    applied: 'cart.promo_applied_home',
    expired: 'cart.promo_expired_notice',
};

/** Site-wide strip showing the active promo code, or why it changed. */
export default function PromoCodeBanner() {
    const t = useI18n();
    const { promo, promoExpiresAt, promoActive, promoNotice, clearPromoNotice } = useCart();

    if (!promoActive && !promoNotice) return null;

    return (
        <div className="border-b border-emerald-200 bg-emerald-50/90">
            <div className="container-shell flex items-center justify-between gap-3 py-2.5 text-xs sm:text-sm">
                <p role="status" className="min-w-0 text-emerald-900">
                    <span className="font-semibold">{t(NOTICE_MESSAGES[promoNotice] || 'cart.promo_active_notice')}</span>
                    {promoActive ? (
                        <span className="ml-1 inline-flex flex-wrap items-center gap-x-2">
                            <strong>{promo.code} · −{promo.discount_percent}%</strong>
                            {promo.applies_to === 'brands' && promo.brands?.length ? (
                                <span>{t('cart.promo_brands')}: {promo.brands.join(', ')}</span>
                            ) : null}
                            <span>{t('cart.promo_remaining')} <Countdown endsAt={promoExpiresAt} /></span>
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
