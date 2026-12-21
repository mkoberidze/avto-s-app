import { useI18n } from '../lib/i18n.js';
import Button from './Button.jsx';

export default function Pagination({ page, pages, onChange }) {
    const t = useI18n();
    if (pages <= 1) return null;
    return (
        <nav aria-label={t('common.pagination')} className="flex items-center justify-between border-t border-line px-5 py-4 text-sm">
            <span className="text-muted">{t('admin.page_of', { page, pages })}</span>
            <div className="flex gap-2">
                <Button variant="ghost" disabled={page <= 1} onClick={() => onChange(page - 1)}>{t('common.prev')}</Button>
                <Button variant="ghost" disabled={page >= pages} onClick={() => onChange(page + 1)}>{t('common.next')}</Button>
            </div>
        </nav>
    );
}
