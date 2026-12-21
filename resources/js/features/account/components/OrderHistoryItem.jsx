import { useState } from 'react';
import { getMyOrder, downloadOrderAttachment } from '../../../api/orders.js';
import { formatDate } from '../../../lib/dates.js';
import { formatMoney } from '../../../lib/money.js';
import { useI18n } from '../../../lib/i18n.js';
import { FieldError } from '../../../ui/Alert.jsx';
import Price from '../../../ui/Price.jsx';
import Skeleton from '../../../ui/Skeleton.jsx';
import OrderStatusBadge from '../../orders/OrderStatusBadge.jsx';

/** One order in the history; the details are loaded the first time it is opened. */
export default function OrderHistoryItem({ order }) {
    const t = useI18n();
    const [open, setOpen] = useState(false);
    const [detail, setDetail] = useState(null);
    const [error, setError] = useState('');
    const panelId = `order-${order.id}`;

    async function toggle() {
        const next = !open;
        setOpen(next);
        if (!next || detail) return;
        setError('');
        try {
            setDetail(await getMyOrder(order.id));
        } catch {
            setError(t('account.load_error'));
        }
    }

    function download() {
        downloadOrderAttachment(detail.attachment_url, t('admin.attachment')).catch(() => setError(t('account.load_error')));
    }

    return (
        <li className="rounded-xl border border-line p-5">
            <button type="button" aria-expanded={open} aria-controls={panelId} className="flex w-full flex-wrap items-center justify-between gap-4 text-left" onClick={toggle}>
                <span>
                    <span className="block text-xs text-muted">{t('account.order')}</span>
                    <span className="block font-bold text-navy">{order.number}</span>
                </span>
                <span>
                    <span className="block text-xs text-muted">{formatDate(order.created_at)}</span>
                    <Price value={order.total} />
                </span>
                <OrderStatusBadge status={order.status} className="px-3 py-1.5" />
            </button>
            {open ? (
                <div id={panelId} className="mt-4 border-t border-line pt-4 text-sm text-muted">
                    <FieldError>{error}</FieldError>
                    {!detail && !error ? <Skeleton className="h-16" /> : null}
                    {detail ? (
                        <>
                            <p>{t('checkout.address')}: {detail.address}</p>
                            {detail.comment ? <p className="mt-1">{t('checkout.comment')}: {detail.comment}</p> : null}
                            {detail.attachment_url ? (
                                <p className="mt-2">
                                    <button type="button" className="font-bold text-accent" onClick={download}>
                                        {t('admin.attachment')} · {t('admin.download')}
                                    </button>
                                </p>
                            ) : null}
                            <ul className="mt-3 space-y-1">
                                {(detail.items || []).map((item, i) => (
                                    <li key={`${item.product_id}-${i}`}>{item.quantity} × {item.name} — {formatMoney(item.price)}</li>
                                ))}
                            </ul>
                        </>
                    ) : null}
                </div>
            ) : null}
        </li>
    );
}
