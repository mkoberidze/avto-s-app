import { formatMoney } from '../../../lib/money.js';
import { useI18n } from '../../../lib/i18n.js';
import Price from '../../../ui/Price.jsx';
import { useCart } from '../CartContext.jsx';

/**
 * Subtotal, promo discount and total of the current cart, plus the note that
 * the server recalculates. Shared by the cart page, the drawer and checkout.
 */
export default function OrderSummary({ showDelivery = false, compact = false }) {
    const t = useI18n();
    const { promo, promoActive, promoDiscount, subtotal, total } = useCart();
    const showSubtotal = !compact || promoActive;

    return (
        <div>
            {showSubtotal ? (
                <dl className="space-y-2 border-b border-line pb-4 text-sm">
                    <div className="flex justify-between gap-2 text-muted">
                        <dt>{t('cart.subtotal')}</dt>
                        <dd className="shrink-0 whitespace-nowrap">{formatMoney(subtotal)}</dd>
                    </div>
                    {promoActive ? (
                        <div className="flex justify-between gap-2 font-semibold text-emerald-700">
                            <dt>{t('cart.promo_total_discount')} ({promo.code})</dt>
                            <dd className="shrink-0 whitespace-nowrap">−{formatMoney(promoDiscount)}</dd>
                        </div>
                    ) : null}
                    {showDelivery ? (
                        <div className="flex justify-between gap-2 text-muted">
                            <dt>{t('cart.delivery')}</dt>
                            <dd>—</dd>
                        </div>
                    ) : null}
                </dl>
            ) : null}
            <div className="my-4 flex items-center justify-between">
                <strong>{t('cart.total')}</strong>
                <Price value={total} size="large" />
            </div>
            <p className="mb-4 text-xs text-muted">{t('cart.display_note')}</p>
        </div>
    );
}
