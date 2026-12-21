import { formatDateTime } from '../../../lib/dates.js';
import { useI18n } from '../../../lib/i18n.js';
import Countdown from '../../../ui/Countdown.jsx';

/** Countdown (while active) and start/end times of a promotion or promo code. */
export default function CampaignPeriod({ campaign }) {
    const t = useI18n();
    return (
        <>
            {campaign.is_active ? (
                <p className="mt-3 text-sm font-semibold text-accent">
                    {t('admin.promotion_ends')} <Countdown endsAt={campaign.ends_at} />
                </p>
            ) : null}
            <p className="mt-2 text-xs text-muted">{t('admin.promotion_start_time')}: {formatDateTime(campaign.starts_at)}</p>
            <p className="mt-1 text-xs text-muted">{t('admin.promotion_end_time')}: {formatDateTime(campaign.ends_at)}</p>
        </>
    );
}
