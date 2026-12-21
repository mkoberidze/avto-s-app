import { useNow } from '../hooks/useNow.js';
import { timestamp } from '../lib/dates.js';
import { useI18n } from '../lib/i18n.js';

const pad = (n) => String(n).padStart(2, '0');

/** "N left" until `endsAt`. Only this component re-renders every second. */
export default function Countdown({ endsAt, className = 'text-xs font-semibold text-accent' }) {
    const t = useI18n();
    const end = timestamp(endsAt);
    const now = useNow(1000, Number.isFinite(end));
    const seconds = Math.floor((end - now) / 1000);
    if (!Number.isFinite(seconds) || seconds <= 0) return null;

    const days = Math.floor(seconds / 86400);
    const hours = Math.floor((seconds % 86400) / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    const time = days
        ? t('countdown.days_format', { d: days, h: hours, m: minutes })
        : `${pad(hours)}:${pad(minutes)}:${pad(seconds % 60)}`;

    return <span className={className}>{t('countdown.left', { time })}</span>;
}
