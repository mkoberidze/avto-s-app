import { useI18n } from '../../../lib/i18n.js';

export default function ImageSlot({ label, url, uploading, onFile, onRemove }) {
    const t = useI18n();
    return (
        <div className="rounded-xl border border-line p-3">
            <p className="mb-2 text-xs font-bold text-muted">{label}</p>
            {url ? <img src={url} alt="" className="mb-3 h-24 w-full rounded-lg bg-surface object-contain" /> : <div className="mb-3 h-24 rounded-lg bg-surface" />}
            <div className="flex flex-wrap gap-2">
                <label className="cursor-pointer rounded-lg border border-line px-3 py-2 text-xs font-bold text-navy focus-within:ring-2 focus-within:ring-accent hover:bg-surface">
                    {uploading ? t('admin.uploading') : t('admin.upload')}
                    <input
                        type="file"
                        accept="image/*"
                        className="sr-only"
                        disabled={uploading}
                        onChange={(e) => { onFile(e.target.files?.[0]); e.target.value = ''; }}
                    />
                </label>
                {url ? <button type="button" onClick={onRemove} className="rounded-lg px-3 py-2 text-xs font-bold text-red-700 hover:bg-red-50">{t('admin.remove')}</button> : null}
            </div>
        </div>
    );
}
