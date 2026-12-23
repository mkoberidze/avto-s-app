import { Link } from 'react-router-dom';
import { Trash2 } from 'lucide-react';
import { formatMoney } from '../../../lib/money.js';
import { useI18n } from '../../../lib/i18n.js';
import QuantityStepper from '../../../ui/QuantityStepper.jsx';
import ProductImage from '../../catalog/components/ProductImage.jsx';
import ProductPrice from '../../catalog/components/ProductPrice.jsx';
import { useCart } from '../CartContext.jsx';
import { productPath } from '../../catalog/paths.js';

/** Editable cart lines (cart page and drawer). */
export default function CartLines({ onNavigate }) {
    const t = useI18n();
    const { items, unavailableIds, promo, promoActive, linePromoDiscounts, setQuantity, removeItem } = useCart();

    return (
        <ul className="divide-y divide-line">
            {items.map((item, index) => (
                <li key={item.id} className="flex gap-4 py-5">
                    <Link to={productPath({ id: item.id, name: item.snapshot.name })} onClick={onNavigate} tabIndex={-1} aria-hidden="true" className="size-20 shrink-0 overflow-hidden rounded-lg bg-surface">
                        <ProductImage src={item.snapshot.image} alt="" className="h-full w-full object-cover" />
                    </Link>
                    <div className="min-w-0 flex-1">
                        <Link to={productPath({ id: item.id, name: item.snapshot.name })} onClick={onNavigate} className="line-clamp-2 text-sm font-semibold text-navy">
                            {item.snapshot.name}
                        </Link>
                        {unavailableIds.has(item.id) ? (
                            <p className="mt-1 text-xs font-semibold text-red-600">{t('cart.line_unavailable')}</p>
                        ) : null}
                        <div className="mt-3 flex flex-wrap items-center justify-between gap-3">
                            <QuantityStepper value={item.quantity} onChange={(qty) => setQuantity(item.id, qty)} />
                            <ProductPrice product={item.snapshot} quantity={item.quantity} />
                        </div>
                        {promoActive && linePromoDiscounts[index] > 0 ? (
                            <p className="mt-2 text-xs font-semibold text-emerald-700">
                                {t('cart.promo_item_discount')} ({promo.code}): −{formatMoney(linePromoDiscounts[index])}
                            </p>
                        ) : null}
                    </div>
                    <button type="button" aria-label={`${t('cart.remove')}: ${item.snapshot.name}`} onClick={() => removeItem(item.id)} className="self-start p-2 text-muted hover:text-red-600">
                        <Trash2 size={17} />
                    </button>
                </li>
            ))}
        </ul>
    );
}
