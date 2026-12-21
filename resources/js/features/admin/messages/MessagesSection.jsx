import { useState } from 'react';
import { getAdminMessages, updateAdminMessage } from '../../../api/admin.js';
import { useAsync } from '../../../hooks/useAsync.js';
import { useFlash } from '../../../hooks/useFlash.js';
import { formatDateTime } from '../../../lib/dates.js';
import { useI18n } from '../../../lib/i18n.js';
import ErrorState from '../../../ui/ErrorState.jsx';
import Pagination from '../../../ui/Pagination.jsx';
import Skeleton from '../../../ui/Skeleton.jsx';
import AdminPageHeader from '../components/AdminPageHeader.jsx';
import FilterTabs from '../components/FilterTabs.jsx';
import Flash from '../components/Flash.jsx';

const PER_PAGE = 25;
const COLUMNS = ['contact.name', 'admin.phone', 'contact.email_label', 'contact.message', 'admin.date', 'admin.actions'];

export default function MessagesSection() {
    const t = useI18n();
    const [handled, setHandled] = useState('');
    const [page, setPage] = useState(1);
    const { message, flash } = useFlash();
    const { data, setData, loading, error, reload } = useAsync(({ signal }) => {
        const query = { page, per_page: PER_PAGE };
        if (handled !== '') query.handled = handled;
        return getAdminMessages(query, { signal });
    }, [handled, page]);

    async function toggle(row) {
        try {
            const saved = await updateAdminMessage(row.id, { handled: !row.handled });
            setData((current) => ({
                ...current,
                messages: (current?.messages || []).map((item) => (item.id === row.id ? saved : item)),
            }));
        } catch {
            flash(t('admin.failed'));
        }
    }

    const rows = data?.messages || [];
    const pages = Math.max(1, Math.ceil((data?.total || 0) / PER_PAGE));
    const tabs = [
        { id: '', label: t('admin.status_all') },
        { id: '0', label: t('admin.unhandled') },
        { id: '1', label: t('admin.handled') },
    ];

    return (
        <div>
            <Flash message={message} />
            <AdminPageHeader kicker={t('admin.messages')} title={t('admin.messages_title')} text={t('admin.messages_text')} />
            <section className="mt-7 overflow-hidden rounded-2xl border border-line bg-white">
                <FilterTabs tabs={tabs} value={handled} onChange={(id) => { setHandled(id); setPage(1); }} label={t('admin.status')} />
                {error ? <ErrorState onRetry={reload} /> : null}
                {loading ? <Skeleton className="h-48 rounded-none" /> : null}
                {!loading && !error ? (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-3xl text-left text-sm">
                            <thead className="bg-surface text-xs uppercase tracking-wider text-muted">
                                <tr>{COLUMNS.map((key) => <th key={key} scope="col" className="px-5 py-3 font-semibold">{t(key)}</th>)}</tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {rows.length === 0 ? (
                                    <tr><td colSpan={COLUMNS.length} className="px-5 py-10 text-center text-muted">{t('admin.empty_messages')}</td></tr>
                                ) : rows.map((row) => (
                                    <tr key={row.id}>
                                        <td className="px-5 py-3 font-bold text-navy">{row.name}</td>
                                        <td className="whitespace-nowrap px-5 py-3">{row.phone}</td>
                                        <td className="px-5 py-3">{row.email || '—'}</td>
                                        <td className="max-w-sm px-5 py-3 text-muted">{row.message}</td>
                                        <td className="whitespace-nowrap px-5 py-3 text-xs text-muted">{formatDateTime(row.created_at)}</td>
                                        <td className="px-5 py-3">
                                            <button type="button" onClick={() => toggle(row)} className="text-xs font-bold text-accent">
                                                {row.handled ? t('admin.mark_unhandled') : t('admin.mark_handled')}
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : null}
                {!loading ? <Pagination page={page} pages={pages} onChange={setPage} /> : null}
            </section>
        </div>
    );
}
