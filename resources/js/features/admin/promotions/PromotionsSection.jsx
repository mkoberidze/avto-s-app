import { useState } from 'react';
import { endAdminPromotion, getAdminPromotions, saveAdminPromotion } from '../../../api/admin.js';
import { errorBody } from '../../../api/http.js';
import { useAsync } from '../../../hooks/useAsync.js';
import { timestamp } from '../../../lib/dates.js';
import { useI18n } from '../../../lib/i18n.js';
import Alert from '../../../ui/Alert.jsx';
import Button from '../../../ui/Button.jsx';
import Skeleton from '../../../ui/Skeleton.jsx';
import AdminPageHeader from '../components/AdminPageHeader.jsx';
import { DEFAULT_DURATIONS, DiscountInput, DurationSelect } from '../components/CampaignFields.jsx';
import CampaignPeriod from '../components/CampaignPeriod.jsx';

function statusKey(promotion) {
    if (promotion.is_active) return 'admin.promotion_active';
    return timestamp(promotion.ends_at) <= Date.now() ? 'admin.promotion_expired' : 'admin.promotion_ended';
}

export default function PromotionsSection() {
    const t = useI18n();
    const [brand, setBrand] = useState('');
    const [discount, setDiscount] = useState('15');
    const [duration, setDuration] = useState('8');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const { data, loading, error: loadError, reload } = useAsync(({ signal }) => getAdminPromotions({ signal }).then((payload) => {
        setBrand((current) => current || payload.brands?.[0] || '');
        return payload;
    }), [], { keepPreviousData: true });

    const brands = data?.brands || [];
    const promotions = data?.promotions || [];
    const durations = data?.durations || DEFAULT_DURATIONS;

    /** Run a write, then show `successKey` and reload the list. */
    async function run(action, successKey, errorMessage) {
        setBusy(true);
        setError('');
        setNotice('');
        try {
            await action();
            setNotice(t(successKey));
            reload();
        } catch (err) {
            setError(errorMessage(err));
        } finally {
            setBusy(false);
        }
    }

    function save(event) {
        event.preventDefault();
        run(
            () => saveAdminPromotion({ brand, discount_percent: Number(discount), duration_days: Number(duration) }),
            'admin.promotion_started',
            (err) => errorBody(err).message || t('admin.promotion_save_error')
        );
    }

    function end(id) {
        run(() => endAdminPromotion(id), 'admin.promotion_ended', () => t('admin.promotion_save_error'));
    }

    if (loading && !data) return <Skeleton className="h-64 rounded-2xl bg-white" />;

    return (
        <div>
            <AdminPageHeader kicker={t('admin.promotions')} title={t('admin.promotions_title')} text={t('admin.promotions_text')} />
            <Alert className="mt-5">{error || (loadError ? t('admin.promotions_load_error') : '')}</Alert>
            <Alert tone="success" className="mt-5">{notice}</Alert>

            <form onSubmit={save} className="mt-7 grid gap-4 rounded-2xl border border-line bg-white p-5 sm:grid-cols-2 lg:grid-cols-4">
                <label className="form-label">
                    {t('admin.promotion_brand')}
                    <select required value={brand} onChange={(event) => setBrand(event.target.value)} className="form-input" disabled={!brands.length}>
                        {brands.map((name) => <option key={name} value={name}>{name}</option>)}
                    </select>
                </label>
                <DiscountInput value={discount} onChange={setDiscount} />
                <DurationSelect value={duration} onChange={setDuration} durations={durations} />
                <div className="flex items-end">
                    <Button type="submit" className="w-full" disabled={busy || !brand}>
                        {busy ? t('admin.promotion_saving') : t('admin.promotion_start')}
                    </Button>
                </div>
            </form>

            <h2 className="mt-9 text-lg font-bold text-navy">{t('admin.promotion_list')}</h2>
            {promotions.length ? (
                <div className="mt-4 grid gap-4 lg:grid-cols-2">
                    {promotions.map((promotion) => (
                        <article key={promotion.id} className="rounded-xl border border-line bg-white p-5">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h3 className="font-bold text-navy">{promotion.brand} · {promotion.discount_percent}%</h3>
                                    <p className="mt-1 text-xs text-muted">{t(statusKey(promotion))} · {promotion.duration_days} {t('admin.days')}</p>
                                </div>
                                {promotion.is_active ? (
                                    <Button variant="danger" className="min-h-9 px-3 py-1.5" disabled={busy} onClick={() => end(promotion.id)}>
                                        {t('admin.promotion_stop')}
                                    </Button>
                                ) : null}
                            </div>
                            <CampaignPeriod campaign={promotion} />
                        </article>
                    ))}
                </div>
            ) : (
                <p className="mt-4 rounded-xl border border-dashed border-line bg-white px-5 py-8 text-sm text-muted">{t('admin.no_promotions')}</p>
            )}
        </div>
    );
}
