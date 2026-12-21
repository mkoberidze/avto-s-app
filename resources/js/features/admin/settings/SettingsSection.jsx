import { useState } from 'react';
import { getAdminSettings, saveAdminSettings, uploadFavicon, uploadLogo } from '../../../api/admin.js';
import { useAsync } from '../../../hooks/useAsync.js';
import { useFlash } from '../../../hooks/useFlash.js';
import { useUnsavedChangesWarning } from '../../../hooks/useUnsavedChangesWarning.js';
import { useI18n } from '../../../lib/i18n.js';
import Button from '../../../ui/Button.jsx';
import ErrorState from '../../../ui/ErrorState.jsx';
import Skeleton from '../../../ui/Skeleton.jsx';
import AdminPageHeader from '../components/AdminPageHeader.jsx';
import Flash from '../components/Flash.jsx';
import ImageSlot from './ImageSlot.jsx';

const FIELDS = ['store_name', 'contact_email', 'phone', 'address', 'delivery_note', 'logo_url', 'favicon_url'];
const UPLOADERS = { logo: [uploadLogo, 'logo_url'], favicon: [uploadFavicon, 'favicon_url'] };

const toForm = (data = {}) => Object.fromEntries(FIELDS.map((key) => [key, data[key] || '']));

export default function SettingsSection() {
    const t = useI18n();
    const [form, setForm] = useState(null);
    const [saved, setSaved] = useState(false);
    const [uploading, setUploading] = useState({});
    const { message, flash } = useFlash();
    // `initial` is the last saved state; `form` holds the edits.
    const { data: initial, setData: setInitial, loading, error, reload } = useAsync(
        ({ signal }) => getAdminSettings({ signal }).then((data) => {
            const values = toForm(data);
            setForm(values);
            return values;
        }),
        []
    );

    const dirty = Boolean(form && initial) && FIELDS.some((key) => form[key] !== initial[key]);
    useUnsavedChangesWarning(dirty);

    function setField(key, value) {
        setSaved(false);
        setForm((current) => ({ ...current, [key]: value }));
    }

    async function upload(kind, file) {
        if (!file) return;
        const [uploader, field] = UPLOADERS[kind];
        setUploading((u) => ({ ...u, [kind]: true }));
        try {
            const url = (await uploader(file))[field];
            setField(field, url);
            setInitial((current) => ({ ...current, [field]: url }));
        } catch {
            flash(t('admin.failed'));
        } finally {
            setUploading((u) => ({ ...u, [kind]: false }));
        }
    }

    async function submit(event) {
        event.preventDefault();
        try {
            const values = toForm(await saveAdminSettings({ ...form, contact_email: form.contact_email || null }));
            setInitial(values);
            setForm(values);
            setSaved(true);
        } catch {
            flash(t('admin.failed'));
        }
    }

    if (loading) return <Skeleton className="h-64 rounded-2xl bg-white" />;
    if (error || !form) return <ErrorState onRetry={reload} className="rounded-2xl border border-line bg-white p-8" />;

    const input = (key, label, type = 'text') => (
        <label className="form-label">{t(label)}
            <input type={type} value={form[key]} onChange={(e) => setField(key, e.target.value)} className="form-input" />
        </label>
    );

    return (
        <div>
            <Flash message={message} />
            <AdminPageHeader kicker={t('admin.settings')} title={t('admin.business_settings')} text={t('admin.settings_text')} />
            <form onSubmit={submit} className="mt-7 max-w-2xl space-y-5 rounded-2xl border border-line bg-white p-6 sm:p-8">
                {input('store_name', 'admin.store_name')}
                {input('contact_email', 'admin.contact_email', 'email')}
                {input('phone', 'admin.phone')}
                {input('address', 'admin.address')}
                <label className="form-label">{t('admin.delivery_note')}
                    <textarea rows={4} value={form.delivery_note} onChange={(e) => setField('delivery_note', e.target.value)} className="form-input resize-none" />
                </label>
                <ImageSlot label={t('admin.logo')} url={form.logo_url} uploading={uploading.logo} onFile={(file) => upload('logo', file)} onRemove={() => setField('logo_url', '')} />
                <ImageSlot label={t('admin.favicon')} url={form.favicon_url} uploading={uploading.favicon} onFile={(file) => upload('favicon', file)} onRemove={() => setField('favicon_url', '')} />
                <div className="flex items-center gap-4">
                    <Button type="submit">{t('admin.save')}</Button>
                    {saved ? <span role="status" className="text-sm font-bold text-emerald-700">{t('admin.settings_saved')}</span> : null}
                </div>
            </form>
        </div>
    );
}
