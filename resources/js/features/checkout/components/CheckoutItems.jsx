import { formatMoney } from '../../../lib/money.js';
import { useI18n } from '../../../lib/i18n.js';
import { useCart } from '../../cart/CartContext.jsx';

/** Read-only order lines in the checkout summary. Unavailable lines are marked. */
export default function CheckoutItems({ unavailableIds }) {
    const t = useI18n();
    const { items, promo, promoActive, lineTotals, linePromoDiscounts } = useCart();

    return (
        <ul className="mb-4 space-y-3 border-b border-line pb-5">
            {items.map((item, index) => {
                const unavailable = unavailableIds.has(item.id);
                return (
                    <li key={item.id} className={`flex justify-between gap-4 text-sm ${unavailable ? 'text-red-600' : ''}`}>
                        <div className="min-w-0">
                            <span className={`line-clamp-1 ${unavailable ? '' : 'text-muted'}`}>{item.quantity} × {item.snapshot.name}</span>
                            {unavailable ? <span className="block text-xs font-semibold">{t('cart.line_unavailable')}</span> : null}
                            {promoActive && linePromoDiscounts[index] > 0 ? (
                                <span className="mt-1 block text-xs font-semibold text-emerald-700">
                                    {t('cart.promo_item_discount')} ({promo.code}): −{formatMoney(linePromoDiscounts[index])}
                                </span>
                            ) : null}
                        </div>
                        <strong className="shrink-0">{formatMoney(lineTotals[index])}</strong>
                    </li>
                );
            })}
        </ul>
    );
}
