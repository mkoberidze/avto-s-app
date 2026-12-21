import { useI18n } from '../../../lib/i18n.js';

export const DEFAULT_DURATIONS = [1, 3, 7, 8, 14, 30];

export function DurationSelect({ value, onChange, durations }) {
    const t = useI18n();
    return (
        <label className="form-label">
            {t('admin.promotion_duration')}
            <select value={value} onChange={(event) => onChange(event.target.value)} className="form-input">
                {durations.map((days) => <option key={days} value={days}>{days} {t('admin.days')}</option>)}
            </select>
        </label>
    );
}

export function DiscountInput({ value, onChange }) {
    const t = useI18n();
    return (
        <label className="form-label">
            {t('admin.promotion_discount')}
            <div className="relative">
                <input required type="number" min="1" max="90" value={value} onChange={(event) => onChange(event.target.value)} className="form-input pr-10" />
                <span aria-hidden="true" className="absolute right-4 top-3 text-muted">%</span>
            </div>
        </label>
    );
}
