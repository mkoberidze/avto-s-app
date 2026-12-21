import { useEffect, useState } from 'react';
import { Link, useBlocker, useParams } from 'react-router-dom';
import { downloadAdminAttachment, getAdminOrder, updateAdminOrder } from '../../../api/admin.js';
import { errorStatus } from '../../../api/http.js';
import { useAsync } from '../../../hooks/useAsync.js';
import { useFlash } from '../../../hooks/useFlash.js';
import { useUnsavedChangesWarning } from '../../../hooks/useUnsavedChangesWarning.js';
import { formatDateTime } from '../../../lib/dates.js';
import { useI18n } from '../../../lib/i18n.js';
import { ORDER_STATUSES, orderStatusLabelKey } from '../../../lib/orderStatus.js';
import Button from '../../../ui/Button.jsx';
import ErrorState from '../../../ui/ErrorState.jsx';
import Skeleton from '../../../ui/Skeleton.jsx';
import OrderStatusBadge from '../../orders/OrderStatusBadge.jsx';
import NotFoundPage from '../../storefront/pages/NotFoundPage.jsx';
import Flash from '../components/Flash.jsx';
import OrderItemsTable from './OrderItemsTable.jsx';

function CustomerCard({ order, onError }) {
    const t = useI18n();
    const [copied, setCopied] = useState(false);

    useEffect(() => {
        if (!copied) return undefined;
        const timer = window.setTimeout(() => setCopied(false), 2000);
        return () => window.clearTimeout(timer);
    }, [copied]);

    async function copyPhone() {
        try {
            await navigator.clipboard.writeText(order.phone || '');
            setCopied(true);
        } catch {
            onError();
        }
    }

    return (
        <section className="rounded-2xl border border-line bg-white p-5 sm:p-6">
            <h2 className="font-bold text-navy">{t('admin.customer')}</h2>
            <p className="mt-3 text-lg font-black text-navy">{order.customer_name}</p>
            <p className="mt-2 flex flex-wrap items-center gap-3 text-sm">
                <a href={`tel:${order.phone}`} className="font-semibold text-accent">{order.phone}</a>
                <button type="button" onClick={copyPhone} className="text-xs font-bold text-muted hover:text-navy">
                    <span aria-live="polite">{copied ? t('admin.copied') : t('admin.copy')}</span>
                </button>
            </p>
            <p className="mt-3 text-sm text-muted">{t('checkout.address')}: {order.address}</p>
            {order.comment ? <p className="mt-2 text-sm text-muted">{t('checkout.comment')}: {order.comment}</p> : null}
            {order.attachment_url ? (
                <p className="mt-2 text-sm">
                    <button
                        type="button"
                        onClick={() => downloadAdminAttachment(order.attachment_url, t('admin.attachment')).catch(onError)}
                        className="font-bold text-accent"
                    >
                        {t('admin.attachment')} · {t('admin.download')}
                    </button>
                </p>
            ) : null}
            <p className="mt-4 text-xs text-muted">{t('admin.created')}: {formatDateTime(order.created_at)}</p>
            <p className="text-xs text-muted">{t('admin.updated')}: {formatDateTime(order.updated_at)}</p>
        </section>
    );
}

export default function OrderDetailSection() {
    const { id } = useParams();
    return <OrderDetail key={id} id={id} />;
}

function OrderDetail({ id }) {
    const t = useI18n();
    const [status, setStatus] = useState('');
    const [note, setNote] = useState('');
    const [saving, setSaving] = useState(null);
    const { message, flash } = useFlash();
    const { data: order, setData: setOrder, loading, error, reload } = useAsync(
        ({ signal }) => getAdminOrder(id, { signal }).then((row) => {
            setStatus(row.status);
            setNote(row.admin_note || '');
            return row;
        }),
        [id]
    );

    const dirty = Boolean(order) && (status !== order.status || note !== (order.admin_note || ''));
    useUnsavedChangesWarning(dirty);
    const blocker = useBlocker(dirty);

    useEffect(() => {
        if (blocker.state !== 'blocked') return;
        if (window.confirm(t('admin.unsaved'))) blocker.proceed();
        else blocker.reset();
    }, [blocker, t]);

    async function save(field, payload) {
        setSaving(field);
        try {
            const saved = await updateAdminOrder(id, payload);
            setOrder(saved);
            // Only the saved field is reset; an unsaved edit of the other one is kept.
            if (field === 'status') setStatus(saved.status);
            else setNote(saved.admin_note || '');
            flash(t('admin.saved'), 'success');
        } catch {
            flash(t('admin.failed'));
        } finally {
            setSaving(null);
        }
    }

    if (loading) {
        return (
            <div>
                <Skeleton className="h-8 w-40" />
                <Skeleton className="mt-6 h-80 rounded-2xl" />
            </div>
        );
    }

    if (errorStatus(error) === 404) {
        return <NotFoundPage title={t('admin.order_not_found')} actionTo="/admin/orders" actionLabel={t('admin.back_orders')} secondaryTo={null} />;
    }

    if (error || !order) return <ErrorState onRetry={reload} className="rounded-2xl border border-line bg-white p-8" />;

    return (
        <div>
            <Flash message={message} />
            <Link to="/admin/orders" className="text-sm font-bold text-accent">{t('admin.back_orders')}</Link>
            <div className="mt-3 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <p className="section-kicker">{t('admin.orders')}</p>
                    <h1 className="section-title">{order.number}</h1>
                </div>
                <OrderStatusBadge status={order.status} className="px-3 py-1.5" />
            </div>
            <div className="mt-7 grid gap-7 lg:grid-cols-[1fr_20rem]">
                <div className="space-y-7">
                    <CustomerCard order={order} onError={() => flash(t('admin.failed'))} />
                    <OrderItemsTable order={order} />
                </div>
                <aside className="space-y-5">
                    <section className="rounded-2xl border border-line bg-white p-5">
                        <label className="form-label">{t('admin.status')}
                            <select value={status} onChange={(e) => setStatus(e.target.value)} className="form-input">
                                {ORDER_STATUSES.map((value) => <option key={value} value={value}>{t(orderStatusLabelKey(value))}</option>)}
                            </select>
                        </label>
                        <Button className="mt-4 w-full" disabled={saving === 'status' || status === order.status} onClick={() => save('status', { status })}>
                            {saving === 'status' ? t('account.saving') : t('admin.save')}
                        </Button>
                    </section>
                    <section className="rounded-2xl border border-line bg-white p-5">
                        <label className="form-label">{t('admin.internal_note')}
                            <span className="mb-2 block text-xs font-normal text-muted">{t('admin.internal_note_hint')}</span>
                            <textarea value={note} onChange={(e) => setNote(e.target.value)} rows={6} maxLength={2000} className="form-input resize-none" />
                        </label>
                        <Button className="mt-4 w-full" disabled={saving === 'note' || note === (order.admin_note || '')} onClick={() => save('note', { admin_note: note })}>
                            {saving === 'note' ? t('account.saving') : t('admin.save')}
                        </Button>
                    </section>
                </aside>
            </div>
        </div>
    );
}
