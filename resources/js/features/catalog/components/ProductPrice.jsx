import { useDeadlineNow } from '../../../hooks/useNow.js';
import { timestamp } from '../../../lib/dates.js';
import { formatMoney } from '../../../lib/money.js';
import { useI18n } from '../../../lib/i18n.js';
import Countdown from '../../../ui/Countdown.jsx';
import { livePrice } from '../../cart/pricing.js';
import { isPriceOnRequest, promotionActive } from '../product.js';

const SIZES = { normal: 'text-lg', large: 'text-3xl' };

/**
 * Price of a product (or a cart snapshot) times `quantity`. While a brand
 * promotion runs it shows the old price, the percentage and a countdown; it
 * switches back to the regular price when the promotion ends.
 */
export default function ProductPrice({ product, quantity = 1, size = 'normal', className = '' }) {
    const t = useI18n();
    const { now } = useDeadlineNow([timestamp(product?.promotion_ends_at)]);

    if (isPriceOnRequest(product)) {
        return (
            <span className={`min-w-0 font-medium leading-tight text-muted ${size === 'large' ? 'max-w-sm text-sm' : 'flex-1 text-[11px]'} ${className}`}>
                {t('catalog.price_on_request')}
            </span>
        );
    }

    const amount = livePrice(product, now) * quantity;
    const amountClass = `font-bold tracking-tight ${SIZES[size] || SIZES.normal}`;

    if (!promotionActive(product, now)) {
        return <span className={`${amountClass} text-navy ${className}`}>{formatMoney(amount)}</span>;
    }

    return (
        <span className={`flex min-w-0 flex-col gap-1 ${className}`}>
            <span className={`${amountClass} text-accent`}>{formatMoney(amount)}</span>
            <span className="flex flex-wrap items-center gap-2">
                <del className="text-xs font-medium text-muted">{formatMoney(Number(product.original_price) * quantity)}</del>
                <span className="rounded bg-red-50 px-1.5 py-0.5 text-[10px] font-bold text-red-700">-{product.discount_percent}%</span>
            </span>
            <Countdown endsAt={product.promotion_ends_at} />
        </span>
    );
}
