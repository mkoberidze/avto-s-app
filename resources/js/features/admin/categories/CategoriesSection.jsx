import { useMemo, useState } from 'react';
import { getAdminCategories, updateAdminCategory } from '../../../api/admin.js';
import { useAsync } from '../../../hooks/useAsync.js';
import { useFlash } from '../../../hooks/useFlash.js';
import { useUnsavedChangesWarning } from '../../../hooks/useUnsavedChangesWarning.js';
import { useI18n } from '../../../lib/i18n.js';
import Button from '../../../ui/Button.jsx';
import ErrorState from '../../../ui/ErrorState.jsx';
import { SkeletonList } from '../../../ui/Skeleton.jsx';
import Switch from '../../../ui/Switch.jsx';
import { categoryDepth } from '../../catalog/categories.js';
import AdminPageHeader from '../components/AdminPageHeader.jsx';
import Flash from '../components/Flash.jsx';

const COLUMNS = ['admin.name_ka', 'admin.nav_order', 'admin.product_count', 'admin.hidden', 'admin.actions'];
const navOrderText = (row) => (row.nav_order == null ? '' : String(row.nav_order));

export default function CategoriesSection() {
    const t = useI18n();
    const { data: rows, setData: setRows, loading, error, reload } = useAsync(
        ({ signal }) => getAdminCategories({ signal }).then((data) => (Array.isArray(data) ? data : [])),
        [],
        { initialData: [] }
    );
    // Unsaved nav_order edits by category id.
    const [drafts, setDrafts] = useState({});
    const [saving, setSaving] = useState({});
    const { message, flash } = useFlash();

    const ordered = useMemo(() => rows
        .slice()
        .sort((a, b) => String(a.id).localeCompare(String(b.id), undefined, { numeric: true }))
        .map((row) => ({ ...row, depth: categoryDepth(rows, row) })), [rows]);

    const draftOf = (row) => drafts[row.id] ?? navOrderText(row);
    const dirty = rows.some((row) => drafts[row.id] !== undefined && drafts[row.id] !== navOrderText(row));
    useUnsavedChangesWarning(dirty);

    function replaceRow(id, patch) {
        setRows((list) => list.map((item) => (item.id === id ? { ...item, ...patch, product_count: item.product_count } : item)));
    }

    async function saveRow(row) {
        const draft = draftOf(row);
        setSaving((s) => ({ ...s, [row.id]: true }));
        try {
            replaceRow(row.id, await updateAdminCategory(row.id, { is_hidden: Boolean(row.is_hidden), nav_order: draft === '' ? null : Number(draft) }));
            setDrafts(({ [row.id]: _saved, ...rest }) => rest);
        } catch {
            flash(t('admin.failed'));
        } finally {
            setSaving((s) => ({ ...s, [row.id]: false }));
        }
    }

    /** Hiding is saved immediately (optimistic, rolled back on failure). */
    async function toggleHidden(row) {
        const next = !row.is_hidden;
        replaceRow(row.id, { is_hidden: next });
        try {
            await updateAdminCategory(row.id, { is_hidden: next });
        } catch {
            replaceRow(row.id, { is_hidden: !next });
            flash(t('admin.failed'));
        }
    }

    return (
        <div>
            <Flash message={message} />
            <AdminPageHeader kicker={t('admin.categories')} title={t('admin.categories')} text={t('admin.categories_text')} />
            <section className="mt-7 overflow-hidden rounded-2xl border border-line bg-white">
                {error ? <ErrorState onRetry={reload} /> : loading ? (
                    <div className="p-5"><SkeletonList count={8} className="h-12 rounded-lg" /></div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-4xl text-left text-sm">
                            <thead className="bg-surface text-xs uppercase tracking-wider text-muted">
                                <tr>
                                    {COLUMNS.map((key, i) => (
                                        <th key={key} scope="col" className={`px-5 py-3 font-semibold ${i === COLUMNS.length - 1 ? 'text-right' : ''}`}>{t(key)}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {ordered.map((row) => (
                                    <tr key={row.id} className="hover:bg-surface/60">
                                        <td className="px-5 py-3 font-semibold text-navy" style={{ paddingLeft: `${1.25 + row.depth * 1.25}rem` }}>{row.name_ka}</td>
                                        <td className="px-3 py-3">
                                            <input
                                                aria-label={`${t('admin.nav_order')}: ${row.name_ka}`}
                                                inputMode="numeric"
                                                value={draftOf(row)}
                                                onChange={(e) => setDrafts((current) => ({ ...current, [row.id]: e.target.value }))}
                                                placeholder={t('admin.nav_order_hint')}
                                                className="h-10 w-24 rounded-lg border border-line px-2 text-sm"
                                            />
                                        </td>
                                        <td className="px-5 py-3 text-muted">{row.product_count}</td>
                                        <td className="px-5 py-3">
                                            <Switch checked={Boolean(row.is_hidden)} label={`${t('admin.hidden')}: ${row.name_ka}`} onChange={() => toggleHidden(row)} />
                                        </td>
                                        <td className="px-5 py-3 text-right">
                                            <Button variant="ghost" disabled={saving[row.id]} onClick={() => saveRow(row)}>{t('admin.save')}</Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>
        </div>
    );
}
