import { Link } from 'react-router-dom';
import { BarChart3, Boxes, ChevronRight, ShoppingBag, TrendingUp } from 'lucide-react';
import { getAdminDashboard } from '../../../api/admin.js';
import { useAsync } from '../../../hooks/useAsync.js';
import { formatDate, timestamp } from '../../../lib/dates.js';
import { formatMoney } from '../../../lib/money.js';
import { useI18n } from '../../../lib/i18n.js';
import ErrorState from '../../../ui/ErrorState.jsx';
import Skeleton from '../../../ui/Skeleton.jsx';
import OrderStatusBadge from '../../orders/OrderStatusBadge.jsx';
import AdminPageHeader from '../components/AdminPageHeader.jsx';

const STALE_SYNC_MS = 36 * 60 * 60 * 1000;

function isStale(iso) {
    const time = timestamp(iso);
    return !Number.isFinite(time) || Date.now() - time > STALE_SYNC_MS;
}

function StatCard({ label, value, note, icon: Icon, tone, highlight }) {
    return (
        <article className={`rounded-2xl border border-line bg-white p-5 ${highlight ? 'ring-2 ring-blue-200' : ''}`}>
            <span className={`grid size-11 place-items-center rounded-xl ${tone}`}><Icon size={20} aria-hidden="true" /></span>
            <p className="mt-5 text-sm font-semibold text-muted">{label}</p>
            <p className="mt-1 text-2xl font-black text-navy">{value}</p>
            {note ? <p className="mt-2 text-xs text-muted">{note}</p> : null}
        </article>
    );
}

function OrdersChart({ days }) {
    const t = useI18n();
    const max = Math.max(1, ...days.map((d) => d.count));
    return (
        <section className="mt-7 overflow-hidden rounded-2xl border border-line bg-white p-5">
            <h2 className="font-bold text-navy">{t('admin.orders_30d')}</h2>
            <div className="mt-5 flex h-40 items-end gap-1">
                {days.map((day) => (
                    <div key={day.date} className="flex min-w-0 flex-1 flex-col items-center justify-end" title={`${day.date}: ${day.count}`}>
                        <span className="w-full rounded-t bg-navy/80" style={{ height: `${Math.max(day.count ? 8 : 2, (day.count / max) * 100)}%` }} />
                    </div>
                ))}
            </div>
            <div className="mt-2 flex justify-between text-[10px] text-muted">
                <span>{days[0] ? formatDate(days[0].date) : ''}</span>
                <span>{days.length ? formatDate(days[days.length - 1].date) : ''}</span>
            </div>
        </section>
    );
}

function DashboardSkeleton() {
    return (
        <div>
            <Skeleton className="h-10 w-72" />
            <div className="mt-8 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                {Array.from({ length: 5 }, (_, i) => <Skeleton key={i} className="h-36 rounded-2xl" />)}
            </div>
            <Skeleton className="mt-7 h-56 rounded-2xl" />
        </div>
    );
}

export default function DashboardSection() {
    const t = useI18n();
    const { data, loading, error, reload } = useAsync(({ signal }) => getAdminDashboard({ signal }), []);

    if (loading) return <DashboardSkeleton />;
    if (error || !data) return <ErrorState onRetry={reload} className="rounded-2xl border border-line bg-white p-8" />;

    const byStatus = data.orders_by_status || {};
    const newCount = byStatus.new || 0;
    const stats = [
        { label: t('admin.orders_total'), value: String(data.orders_total), icon: BarChart3, tone: 'bg-violet-50 text-violet-700' },
        { label: t('admin.new_orders'), value: String(newCount), note: newCount > 0 ? t('admin.needs_review') : '', icon: ShoppingBag, tone: 'bg-blue-50 text-blue-700', highlight: newCount > 0 },
        { label: t('admin.in_progress_orders'), value: String(byStatus.in_progress || 0), icon: Boxes, tone: 'bg-violet-50 text-violet-700' },
        { label: t('admin.completed_orders'), value: String(byStatus.completed || 0), icon: ShoppingBag, tone: 'bg-emerald-50 text-emerald-700' },
        { label: t('admin.completed_revenue'), value: formatMoney(data.completed_revenue), note: t('admin.completed_revenue_note'), icon: TrendingUp, tone: 'bg-emerald-50 text-emerald-700' },
    ];
    const products = data.products || {};
    const recent = data.recent_orders || [];

    return (
        <div>
            <div className="mb-8">
                <AdminPageHeader kicker={t('admin.overview')} title={t('admin.welcome')} text={t('admin.welcome_text')} />
            </div>
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                {stats.map((stat) => <StatCard key={stat.label} {...stat} />)}
            </div>
            <OrdersChart days={data.orders_last_30_days || []} />
            <div className="mt-7 grid gap-7 lg:grid-cols-[1fr_18rem]">
                <section className="overflow-hidden rounded-2xl border border-line bg-white">
                    <div className="flex items-center justify-between border-b border-line px-5 py-4">
                        <h2 className="font-bold text-navy">{t('admin.recent_orders')}</h2>
                        <Link to="/admin/orders" className="inline-flex items-center gap-1 text-sm font-bold text-accent">{t('admin.view_all')}<ChevronRight size={16} aria-hidden="true" /></Link>
                    </div>
                    {recent.length === 0 ? (
                        <p className="p-8 text-center text-sm text-muted">{t('admin.empty_orders')}</p>
                    ) : (
                        <ul className="divide-y divide-line">
                            {recent.map((order) => (
                                <li key={order.id}>
                                    <Link to={`/admin/orders/${order.id}`} className="flex flex-wrap items-center justify-between gap-3 px-5 py-4 hover:bg-surface/60">
                                        <div>
                                            <p className="font-bold text-navy">{order.number}</p>
                                            <p className="text-xs text-muted">{order.customer_name} · {order.phone}</p>
                                        </div>
                                        <div className="flex items-center gap-3">
                                            <span className="font-bold">{formatMoney(order.total)}</span>
                                            <OrderStatusBadge status={order.status} />
                                        </div>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
                <section className="h-fit rounded-2xl border border-line bg-white p-5">
                    <h2 className="font-bold text-navy">{t('admin.catalog_health')}</h2>
                    <dl className="mt-4 space-y-2 text-sm">
                        {[['admin.visible', products.visible], ['admin.hidden', products.hidden], ['admin.gone', products.gone]].map(([key, value]) => (
                            <div key={key} className="flex justify-between"><dt className="text-muted">{t(key)}</dt><dd className="font-bold">{value ?? 0}</dd></div>
                        ))}
                    </dl>
                    <p className="mt-4 text-xs text-muted">
                        {t('admin.last_sync')}: {data.last_sync_at ? formatDate(data.last_sync_at) : t('admin.never_synced')}
                    </p>
                    {isStale(data.last_sync_at) ? <p className="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800">{t('admin.sync_stale')}</p> : null}
                </section>
            </div>
        </div>
    );
}
