import { useState } from 'react';
import { getAdminProduct, updateAdminProduct } from '../../../api/admin.js';
import { useAsync } from '../../../hooks/useAsync.js';
import { useUnsavedChangesWarning } from '../../../hooks/useUnsavedChangesWarning.js';
import { formatMoney } from '../../../lib/money.js';
import { useI18n } from '../../../lib/i18n.js';
import Button from '../../../ui/Button.jsx';
import Drawer from '../../../ui/Drawer.jsx';
import ErrorState from '../../../ui/ErrorState.jsx';
import Skeleton from '../../../ui/Skeleton.jsx';

/** Side panel: feed data is read-only, only the admin flags (hidden, featured) can change. */
export default function ProductEditor({ id, onClose, onSaved, onFail }) {
    const t = useI18n();
    const [flags, setFlags] = useState(null);
    const [saving, setSaving] = useState(false);
    const { data: product, error, reload } = useAsync(
        ({ signal }) => getAdminProduct(id, { signal }).then((row) => {
            setFlags({ is_hidden: Boolean(row.is_hidden), is_featured: Boolean(row.is_featured) });
            return row;
        }),
        [id]
    );
    const dirty = Boolean(product && flags)
        && (flags.is_hidden !== Boolean(product.is_hidden) || flags.is_featured !== Boolean(product.is_featured));
    useUnsavedChangesWarning(dirty);

    function close() {
        if (dirty && !window.confirm(t('admin.unsaved'))) return;
        onClose();
    }

    async function submit(event) {
        event.preventDefault();
        setSaving(true);
        try {
            await updateAdminProduct(id, flags);
            onSaved();
        } catch {
            onFail();
            setSaving(false);
        }
    }

    const readOnly = (label, value, multiline = false) => (
        <label className="form-label">{label}
            {multiline
                ? <textarea readOnly rows={multiline} value={value || ''} className="form-input resize-none bg-surface" />
                : <input readOnly value={value || ''} className="form-input bg-surface" />}
        </label>
    );

    return (
        <Drawer open onClose={close} title={t('admin.edit_product')} width="w-full max-w-2xl" bodyClassName="p-6">
            {error ? <ErrorState onRetry={reload} /> : !product || !flags ? <Skeleton className="h-40 rounded-xl" /> : (
                <form onSubmit={submit} className="grid gap-5">
                    <p className="rounded-lg bg-surface px-4 py-3 text-xs leading-5 text-muted"><strong className="text-navy">{t('admin.synced')}.</strong> {t('admin.synced_note')}</p>
                    {readOnly(t('admin.product_name'), product.name_ka)}
                    <div className="grid gap-5 sm:grid-cols-2">
                        {readOnly(t('admin.sku'), product.product_code)}
                        {readOnly(t('catalog.brands'), product.brand)}
                        {readOnly(t('catalog.price'), formatMoney(product.price))}
                        {readOnly(t('stock.in'), product.in_stock ? product.stock_level || t('stock.in') : t('stock.out'))}
                    </div>
                    {readOnly(t('admin.short_description'), product.short_description_ka, 3)}
                    {readOnly(t('admin.description'), product.description_ka, 5)}
                    {[['is_hidden', 'admin.hidden'], ['is_featured', 'admin.featured']].map(([field, label]) => (
                        <label key={field} className="flex items-center gap-2 text-sm font-semibold text-navy">
                            <input
                                type="checkbox"
                                checked={flags[field]}
                                onChange={(e) => setFlags((current) => ({ ...current, [field]: e.target.checked }))}
                                className="size-4 accent-accent"
                            />
                            {t(label)}
                        </label>
                    ))}
                    <div className="flex justify-end gap-3 border-t border-line pt-5">
                        <Button variant="ghost" onClick={close}>{t('admin.cancel')}</Button>
                        <Button type="submit" disabled={saving}>{t('admin.save')}</Button>
                    </div>
                </form>
            )}
        </Drawer>
    );
}
