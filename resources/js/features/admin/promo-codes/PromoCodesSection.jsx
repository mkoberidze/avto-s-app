import { useState } from 'react';
import { endAdminPromoCode, getAdminPromoCodes, saveAdminPromoCode } from '../../../api/admin.js';
import { errorStatus } from '../../../api/http.js';
import { useAsync } from '../../../hooks/useAsync.js';
import { useI18n } from '../../../lib/i18n.js';
import Alert from '../../../ui/Alert.jsx';
import Button from '../../../ui/Button.jsx';
import Skeleton from '../../../ui/Skeleton.jsx';
import AdminPageHeader from '../components/AdminPageHeader.jsx';
import { DEFAULT_DURATIONS, DiscountInput, DurationSelect } from '../components/CampaignFields.jsx';
import CampaignPeriod from '../components/CampaignPeriod.jsx';
import PromoCodeStats from './PromoCodeStats.jsx';

function statusKey(promoCode) {
    if (promoCode.is_active) return 'admin.promotion_active';
    return promoCode.ended_manually ? 'admin.promotion_ended' : 'admin.promotion_expired';
}

export default function PromoCodesSection() {
    const t = useI18n();
    const [code, setCode] = useState('');
    const [discount, setDiscount] = useState('10');
    const [duration, setDuration] = useState('8');
    const [appliesTo, setAppliesTo] = useState('all');
    const [selectedBrands, setSelectedBrands] = useState([]);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const { data, loading, error: loadError, reload } = useAsync(({ signal }) => getAdminPromoCodes({ signal }), [], { keepPreviousData: true });

    const promoCodes = data?.promo_codes || [];
    const brands = data?.brands || [];
    const durations = data?.durations || DEFAULT_DURATIONS;

    async function run(action, successKey, errorMessage) {
        setBusy(true);
        setError('');
        setNotice('');
        try {
            await action();
            setNotice(t(successKey));
            reload();
            return true;
        } catch (err) {
            setError(errorMessage(err));
            return false;
        } finally {
            setBusy(false);
        }
    }

    async function save(event) {
        event.preventDefault();
        const created = await run(
            () => saveAdminPromoCode({
                code: code.trim(),
                discount_percent: Number(discount),
                duration_days: Number(duration),
                applies_to: appliesTo,
                brands: appliesTo === 'brands' ? selectedBrands : [],
            }),
            'admin.promo_code_created',
            (err) => (errorStatus(err) === 422 ? t('admin.promo_code_invalid') : t('admin.promo_code_save_error'))
        );
        if (created) {
            setCode('');
            setSelectedBrands([]);
            setAppliesTo('all');
        }
    }

    function end(id) {
        run(() => endAdminPromoCode(id), 'admin.promo_code_ended', () => t('admin.promo_code_save_error'));
    }

    function toggleBrand(brand, checked) {
        setSelectedBrands((current) => (checked ? [...current, brand] : current.filter((value) => value !== brand)));
    }

    if (loading && !data) return <Skeleton className="h-64 rounded-2xl bg-white" />;

    return (
        <div>
            <AdminPageHeader kicker={t('admin.promo_codes')} title={t('admin.promo_codes_title')} text={t('admin.promo_codes_text')} />
            <Alert className="mt-5">{error || (loadError ? t('admin.promo_codes_load_error') : '')}</Alert>
            <Alert tone="success" className="mt-5">{notice}</Alert>

            <form onSubmit={save} className="mt-7 grid gap-4 rounded-2xl border border-line bg-white p-5 sm:grid-cols-2 lg:grid-cols-4">
                <label className="form-label">
                    {t('admin.promo_code')}
                    <input
                        required
                        value={code}
                        onChange={(event) => setCode(event.target.value)}
                        className="form-input uppercase"
                        minLength={3}
                        maxLength={32}
                        pattern="[A-Za-z0-9_-]+"
                        autoComplete="off"
                    />
                </label>
                <DiscountInput value={discount} onChange={setDiscount} />
                <DurationSelect value={duration} onChange={setDuration} durations={durations} />
                <fieldset className="sm:col-span-2 lg:col-span-4">
                    <legend className="form-label">{t('admin.promo_applies_to')}</legend>
                    <div className="mt-2 flex flex-wrap gap-4">
                        {[['all', 'admin.promo_all_products'], ['brands', 'admin.promo_specific_brands']].map(([value, label]) => (
                            <label key={value} className="flex items-center gap-2 text-sm text-navy">
                                <input type="radio" name="promo-applies-to" value={value} checked={appliesTo === value} onChange={() => setAppliesTo(value)} />
                                {t(label)}
                            </label>
                        ))}
                    </div>
                    {appliesTo === 'brands' ? (
                        brands.length ? (
                            <div className="mt-3 grid max-h-48 gap-2 overflow-y-auto rounded-lg border border-line p-3 sm:grid-cols-2 lg:grid-cols-3">
                                {brands.map((brand) => (
                                    <label key={brand} className="flex items-center gap-2 text-sm text-navy">
                                        <input type="checkbox" checked={selectedBrands.includes(brand)} onChange={(event) => toggleBrand(brand, event.target.checked)} />
                                        {brand}
                                    </label>
                                ))}
                            </div>
                        ) : <p className="mt-2 text-sm text-muted">{t('admin.promo_brands_unavailable')}</p>
                    ) : null}
                </fieldset>
                <div className="flex items-end">
                    <Button type="submit" className="w-full" disabled={busy || code.trim().length < 3 || (appliesTo === 'brands' && selectedBrands.length === 0)}>
                        {busy ? t('admin.promo_code_saving') : t('admin.promo_code_create')}
                    </Button>
                </div>
            </form>

            <h2 className="mt-9 text-lg font-bold text-navy">{t('admin.promo_code_list')}</h2>
            {data?.visit_tracking_note ? <p className="mt-2 text-xs text-muted">{t('admin.promo_code_visit_history_note')}</p> : null}
            {promoCodes.length ? (
                <div className="mt-4 grid gap-4 lg:grid-cols-2">
                    {promoCodes.map((promoCode) => {
                        const url = `${window.location.origin}/${promoCode.code.toLowerCase()}`;
                        return (
                            <article key={promoCode.id} className="rounded-xl border border-line bg-white p-5">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <h3 className="font-bold text-navy">{promoCode.code} · {promoCode.discount_percent}%</h3>
                                        <p className="mt-1 text-xs text-muted">{t(statusKey(promoCode))} · {promoCode.duration_days} {t('admin.days')}</p>
                                        <p className="mt-1 text-xs text-muted">
                                            {promoCode.applies_to === 'brands'
                                                ? `${t('admin.promo_specific_brands')}: ${(promoCode.brands || []).join(', ')}`
                                                : t('admin.promo_all_products')}
                                        </p>
                                    </div>
                                    {promoCode.is_active ? (
                                        <Button variant="danger" className="min-h-9 px-3 py-1.5" disabled={busy} onClick={() => end(promoCode.id)}>
                                            {t('admin.promotion_stop')}
                                        </Button>
                                    ) : null}
                                </div>
                                <a href={url} className="mt-3 inline-block break-all text-sm font-semibold text-accent underline" target="_blank" rel="noreferrer">{url}</a>
                                <CampaignPeriod campaign={promoCode} />
                                <PromoCodeStats statistics={promoCode.statistics} />
                            </article>
                        );
                    })}
                </div>
            ) : (
                <p className="mt-4 rounded-xl border border-dashed border-line bg-white px-5 py-8 text-sm text-muted">{t('admin.no_promo_codes')}</p>
            )}
        </div>
    );
}
