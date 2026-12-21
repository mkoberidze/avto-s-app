import { formatMoney } from '../../../lib/money.js';
import { useI18n } from '../../../lib/i18n.js';

const COUNTS = [
    ['admin.promo_link_visits', 'link_visits'],
    ['admin.promo_orders_placed', 'orders_placed'],
    ['admin.promo_orders_completed', 'orders_completed'],
];
const AMOUNTS = [
    ['admin.promo_revenue_before', 'revenue_before_discount'],
    ['admin.promo_discount_total', 'promo_discounts_given'],
    ['admin.promo_net_revenue', 'net_revenue'],
    ['admin.promo_average_order', 'average_completed_order_value'],
];

function Stat({ label, children }) {
    return <div><dt className="text-muted">{label}</dt><dd className="mt-1 font-bold">{children}</dd></div>;
}

export default function PromoCodeStats({ statistics = {} }) {
    const t = useI18n();
    return (
        <details className="mt-4 border-t border-line pt-3">
            <summary className="cursor-pointer text-sm font-semibold text-navy">{t('admin.promo_code_statistics')}</summary>
            <dl className="mt-3 grid grid-cols-2 gap-x-4 gap-y-3 text-xs">
                {COUNTS.map(([label, key]) => <Stat key={key} label={t(label)}>{statistics[key] ?? 0}</Stat>)}
                <Stat label={t('admin.promo_link_conversions')}>
                    {statistics.link_conversions ?? 0} ({Number(statistics.link_conversion_rate || 0).toFixed(2)}%)
                </Stat>
                {AMOUNTS.map(([label, key]) => <Stat key={key} label={t(label)}>{formatMoney(statistics[key] || 0)}</Stat>)}
            </dl>
        </details>
    );
}
