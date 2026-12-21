import { formatMoney } from '../../../lib/money.js';
import { useI18n } from '../../../lib/i18n.js';

const COLUMNS = ['admin.sku', 'admin.product_name', 'catalog.price', 'admin.qty', 'admin.promo_discount', 'admin.line_total'];

export default function OrderItemsTable({ order }) {
    const t = useI18n();
    return (
        <section className="overflow-hidden rounded-2xl border border-line bg-white">
            <div className="overflow-x-auto">
                <table className="w-full min-w-2xl text-left text-sm">
                    <thead className="bg-surface text-xs uppercase tracking-wider text-muted">
                        <tr>{COLUMNS.map((key) => <th key={key} scope="col" className="px-5 py-3 font-semibold">{t(key)}</th>)}</tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {(order.items || []).map((item, i) => (
                            <tr key={`${item.product_id}-${i}`}>
                                <td className="px-5 py-3 font-semibold text-muted">{item.product_code}</td>
                                <td className="px-5 py-3">
                                    {item.product_exists && item.product_id ? (
                                        <a href={`/products/${item.product_id}`} target="_blank" rel="noreferrer" className="font-bold text-navy hover:text-accent">{item.name}</a>
                                    ) : (
                                        <span>
                                            <span className="font-bold text-navy">{item.name}</span>
                                            <span className="ml-2 text-xs text-muted">{t('admin.product_missing')}</span>
                                        </span>
                                    )}
                                </td>
                                <td className="whitespace-nowrap px-5 py-3">{formatMoney(item.price)}</td>
                                <td className="px-5 py-3">{item.quantity}</td>
                                <td className="whitespace-nowrap px-5 py-3 text-emerald-700">
                                    {item.promo_discount == null ? '—' : `−${formatMoney(item.promo_discount)}`}
                                </td>
                                <td className="whitespace-nowrap px-5 py-3 font-bold">{formatMoney(item.line_total)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <div className="flex flex-col items-end gap-2 border-t border-line px-5 py-4">
                {order.promo_code && Number(order.promo_discount) > 0 ? (
                    <p className="text-sm font-semibold text-emerald-700">
                        {t('cart.promo_discount')} ({order.promo_code}): −{formatMoney(order.promo_discount)}
                    </p>
                ) : null}
                <strong>{t('cart.total')}: {formatMoney(order.total)}</strong>
            </div>
        </section>
    );
}
