import { useEffect, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { Search } from 'lucide-react';
import { getAdminOrders } from '../../../api/admin.js';
import { useAsync } from '../../../hooks/useAsync.js';
import { formatDate } from '../../../lib/dates.js';
import { formatMoney } from '../../../lib/money.js';
import { useI18n } from '../../../lib/i18n.js';
import { ORDER_STATUSES, orderStatusLabelKey } from '../../../lib/orderStatus.js';
import Button from '../../../ui/Button.jsx';
import ErrorState from '../../../ui/ErrorState.jsx';
import Pagination from '../../../ui/Pagination.jsx';
import { SkeletonList } from '../../../ui/Skeleton.jsx';
import OrderStatusBadge from '../../orders/OrderStatusBadge.jsx';
import AdminPageHeader from '../components/AdminPageHeader.jsx';
import FilterTabs from '../components/FilterTabs.jsx';

const PER_PAGE = 25;

export default function OrdersSection() {
    const t = useI18n();
    const navigate = useNavigate();
    const [params, setParams] = useSearchParams();
    const status = params.get('status') || '';
    const q = params.get('q') || '';
    const dateFrom = params.get('date_from') || '';
    const dateTo = params.get('date_to') || '';
    const page = Math.max(1, parseInt(params.get('page') || '1', 10) || 1);
    const [draftQ, setDraftQ] = useState(q);

    useEffect(() => { setDraftQ(q); }, [q]);

    const { data, loading, error, reload } = useAsync(({ signal }) => {
        const query = { page, per_page: PER_PAGE };
        if (status) query.status = status;
        if (q.trim()) query.q = q.trim();
        if (dateFrom) query.date_from = dateFrom;
        if (dateTo) query.date_to = dateTo;
        return getAdminOrders(query, { signal });
    }, [status, q, dateFrom, dateTo, page]);

    /** Merge `next` into the URL filters; any filter change goes back to page 1. */
    function setFilter(next) {
        const merged = { status, q, date_from: dateFrom, date_to: dateTo, page: '1', ...next };
        const search = new URLSearchParams();
        Object.entries(merged).forEach(([key, value]) => {
            if (value && !(key === 'page' && value === '1')) search.set(key, String(value));
        });
        setParams(search);
    }

    const counts = data?.counts || {};
    const pages = Math.max(1, Math.ceil((data?.total || 0) / PER_PAGE));
    const tabs = [
        { id: '', label: t('admin.status_all'), count: ORDER_STATUSES.reduce((sum, id) => sum + (counts[id] || 0), 0) },
        ...ORDER_STATUSES.map((id) => ({ id, label: t(orderStatusLabelKey(id)), count: counts[id] || 0 })),
    ];

    return (
        <div>
            <AdminPageHeader kicker={t('admin.orders')} title={t('admin.order_management')} text={t('admin.order_management_text')} />
            <section className="mt-7 overflow-hidden rounded-2xl border border-line bg-white">
                <FilterTabs tabs={tabs} value={status} onChange={(id) => setFilter({ status: id })} label={t('admin.status')} />
                <form
                    role="search"
                    onSubmit={(e) => { e.preventDefault(); setFilter({ q: draftQ.trim() }); }}
                    className="flex flex-wrap items-end gap-3 border-b border-line p-4"
                >
                    <label className="relative min-w-0 flex-1 sm:max-w-sm">
                        <span className="sr-only">{t('admin.search_orders')}</span>
                        <Search className="absolute left-3 top-3 text-muted" size={17} aria-hidden="true" />
                        <input value={draftQ} onChange={(e) => setDraftQ(e.target.value)} placeholder={t('admin.search_orders')} className="h-11 w-full rounded-lg border border-line bg-surface pl-10 pr-3 text-sm outline-none focus:border-accent" />
                    </label>
                    <label className="text-xs font-semibold text-muted">{t('admin.date_from')}
                        <input type="date" value={dateFrom} onChange={(e) => setFilter({ date_from: e.target.value })} className="mt-1 block h-11 rounded-lg border border-line bg-white px-3 text-sm text-navy" />
                    </label>
                    <label className="text-xs font-semibold text-muted">{t('admin.date_to')}
                        <input type="date" value={dateTo} onChange={(e) => setFilter({ date_to: e.target.value })} className="mt-1 block h-11 rounded-lg border border-line bg-white px-3 text-sm text-navy" />
                    </label>
                    <Button type="submit">{t('catalog.apply')}</Button>
                </form>
                {error ? (
                    <ErrorState onRetry={reload} />
                ) : loading ? (
                    <div className="p-5"><SkeletonList count={6} /></div>
                ) : !data?.orders?.length ? (
                    <p className="p-10 text-center text-sm text-muted">{t('admin.empty_orders')}</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-3xl text-left text-sm">
                            <thead className="bg-surface text-xs uppercase tracking-wider text-muted">
                                <tr>
                                    {['account.order', 'admin.date', 'admin.customer', 'checkout.phone', 'cart.total', 'admin.items', 'admin.status'].map((key) => (
                                        <th key={key} scope="col" className="px-5 py-3 font-semibold">{t(key)}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {data.orders.map((order) => (
                                    <tr key={order.id} className="cursor-pointer hover:bg-surface/60" onClick={() => navigate(`/admin/orders/${order.id}`)}>
                                        <td className="px-5 py-4 font-bold text-navy">
                                            {/* The row is clickable; the link is the keyboard/screen-reader target. */}
                                            <Link to={`/admin/orders/${order.id}`} onClick={(e) => e.stopPropagation()}>{order.number}</Link>
                                        </td>
                                        <td className="whitespace-nowrap px-5 py-4 text-muted">{formatDate(order.created_at)}</td>
                                        <td className="px-5 py-4 font-semibold">{order.customer_name}</td>
                                        <td className="px-5 py-4 text-muted">{order.phone}</td>
                                        <td className="whitespace-nowrap px-5 py-4 font-bold">{formatMoney(order.total)}</td>
                                        <td className="px-5 py-4 text-muted">{order.item_count}</td>
                                        <td className="px-5 py-4"><OrderStatusBadge status={order.status} /></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {!loading ? <Pagination page={page} pages={pages} onChange={(next) => setFilter({ page: String(next) })} /> : null}
            </section>
        </div>
    );
}
