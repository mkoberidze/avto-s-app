import React, { useEffect, useState } from 'react';
import { endAdminPromoCode, getAdminPromoCodes, saveAdminPromoCode } from '../../api/admin.js';
import { useI18n } from '../../contexts/i18n.js';
import { Button, formatPrice, PromotionCountdown } from '../storefront/ui.jsx';

export default function PromoCodesSection() {
    const t = useI18n();
    const [promoCodes, setPromoCodes] = useState([]);
    const [brands, setBrands] = useState([]);
    const [durations, setDurations] = useState([1, 3, 7, 8, 14, 30]);
    const [code, setCode] = useState('');
    const [discount, setDiscount] = useState('10');
    const [duration, setDuration] = useState('8');
    const [appliesTo, setAppliesTo] = useState('all');
    const [selectedBrands, setSelectedBrands] = useState([]);
    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [visitTrackingNote, setVisitTrackingNote] = useState('');

    async function load() {
        setLoading(true);
        setError('');
        try {
            const data = await getAdminPromoCodes();
            setPromoCodes(data.promo_codes || []);
            setBrands(data.brands || []);
            setDurations(data.durations || [1, 3, 7, 8, 14, 30]);
            setVisitTrackingNote(data.visit_tracking_note || '');
        } catch {
            setError(t('admin.promo_codes_load_error'));
        } finally {
            setLoading(false);
        }
    }

    useEffect(() => { load(); }, []);

    async function save(event) {
        event.preventDefault();
        setBusy(true);
        setError('');
        setNotice('');
        try {
            await saveAdminPromoCode({
                code: code.trim(),
                discount_percent: Number(discount),
                duration_days: Number(duration),
                applies_to: appliesTo,
                brands: appliesTo === 'brands' ? selectedBrands : [],
            });
            setCode('');
            setSelectedBrands([]);
            setAppliesTo('all');
            setNotice(t('admin.promo_code_created'));
            await load();
        } catch (err) {
            setError(err?.response?.status === 422 ? t('admin.promo_code_invalid') : t('admin.promo_code_save_error'));
        } finally {
            setBusy(false);
        }
    }

    async function end(id) {
        setBusy(true);
        setError('');
        setNotice('');
        try {
            await endAdminPromoCode(id);
            setNotice(t('admin.promo_code_ended'));
            await load();
        } catch {
            setError(t('admin.promo_code_save_error'));
        } finally {
            setBusy(false);
        }
    }

    if (loading) {
        return <div className="h-64 animate-pulse rounded-2xl bg-white" />;
    }

    return (
        <div>
            <p className="section-kicker">{t('admin.promo_codes')}</p>
            <h1 className="section-title">{t('admin.promo_codes_title')}</h1>
            <p className="mt-2 text-sm text-muted">{t('admin.promo_codes_text')}</p>
            {error ? <p role="alert" className="mt-5 rounded-lg bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">{error}</p> : null}
            {notice ? <p role="status" className="mt-5 rounded-lg bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{notice}</p> : null}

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
                <label className="form-label">
                    {t('admin.promotion_discount')}
                    <div className="relative">
                        <input required type="number" min="1" max="90" value={discount} onChange={(event) => setDiscount(event.target.value)} className="form-input pr-10" />
                        <span className="absolute right-4 top-3 text-muted">%</span>
                    </div>
                </label>
                <label className="form-label">
                    {t('admin.promotion_duration')}
                    <select value={duration} onChange={(event) => setDuration(event.target.value)} className="form-input">
                        {durations.map((days) => <option key={days} value={days}>{days} {t('admin.days')}</option>)}
                    </select>
                </label>
                <fieldset className="sm:col-span-2 lg:col-span-4">
                    <legend className="form-label">{t('admin.promo_applies_to')}</legend>
                    <div className="mt-2 flex flex-wrap gap-4">
                        <label className="flex items-center gap-2 text-sm text-navy">
                            <input type="radio" name="promo-applies-to" value="all" checked={appliesTo === 'all'} onChange={() => setAppliesTo('all')} />
                            {t('admin.promo_all_products')}
                        </label>
                        <label className="flex items-center gap-2 text-sm text-navy">
                            <input type="radio" name="promo-applies-to" value="brands" checked={appliesTo === 'brands'} onChange={() => setAppliesTo('brands')} />
                            {t('admin.promo_specific_brands')}
                        </label>
                    </div>
                    {appliesTo === 'brands' ? (
                        brands.length ? (
                            <div className="mt-3 grid max-h-48 gap-2 overflow-y-auto rounded-lg border border-line p-3 sm:grid-cols-2 lg:grid-cols-3">
                                {brands.map((brand) => (
                                    <label key={brand} className="flex items-center gap-2 text-sm text-navy">
                                        <input
                                            type="checkbox"
                                            checked={selectedBrands.includes(brand)}
                                            onChange={(event) => setSelectedBrands((current) => event.target.checked
                                                ? [...current, brand]
                                                : current.filter((value) => value !== brand))}
                                        />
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
            {visitTrackingNote ? <p className="mt-2 text-xs text-muted">{t('admin.promo_code_visit_history_note')}</p> : null}
            {promoCodes.length ? (
                <div className="mt-4 grid gap-4 lg:grid-cols-2">
                    {promoCodes.map((promoCode) => {
                        const status = promoCode.is_active
                            ? 'admin.promotion_active'
                            : promoCode.ended_manually ? 'admin.promotion_ended' : 'admin.promotion_expired';
                        const url = `${window.location.origin}/${promoCode.code.toLowerCase()}`;
                        return (
                            <article key={promoCode.id} className="rounded-xl border border-line bg-white p-5">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <h3 className="font-bold text-navy">{promoCode.code} · {promoCode.discount_percent}%</h3>
                                        <p className="mt-1 text-xs text-muted">{t(status)} · {promoCode.duration_days} {t('admin.days')}</p>
                                        <p className="mt-1 text-xs text-muted">
                                            {promoCode.applies_to === 'brands'
                                                ? `${t('admin.promo_specific_brands')}: ${promoCode.brands.join(', ')}`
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
                                {promoCode.is_active ? (
                                    <p className="mt-3 text-sm font-semibold text-accent">
                                        {t('admin.promotion_ends')} <PromotionCountdown endsAt={promoCode.ends_at} />
                                    </p>
                                ) : null}
                                <p className="mt-2 text-xs text-muted">
                                    {t('admin.promotion_start_time')}: {new Date(promoCode.starts_at).toLocaleString('ka-GE')}
                                </p>
                                <p className="mt-1 text-xs text-muted">
                                    {t('admin.promotion_end_time')}: {new Date(promoCode.ends_at).toLocaleString('ka-GE')}
                                </p>
                                <details className="mt-4 border-t border-line pt-3">
                                    <summary className="cursor-pointer text-sm font-semibold text-navy">
                                        {t('admin.promo_code_statistics')}
                                    </summary>
                                    <dl className="mt-3 grid grid-cols-2 gap-x-4 gap-y-3 text-xs">
                                        <div><dt className="text-muted">{t('admin.promo_link_visits')}</dt><dd className="mt-1 font-bold">{promoCode.statistics?.link_visits ?? 0}</dd></div>
                                        <div><dt className="text-muted">{t('admin.promo_orders_placed')}</dt><dd className="mt-1 font-bold">{promoCode.statistics?.orders_placed ?? 0}</dd></div>
                                        <div><dt className="text-muted">{t('admin.promo_orders_completed')}</dt><dd className="mt-1 font-bold">{promoCode.statistics?.orders_completed ?? 0}</dd></div>
                                        <div><dt className="text-muted">{t('admin.promo_link_conversions')}</dt><dd className="mt-1 font-bold">{promoCode.statistics?.link_conversions ?? 0} ({Number(promoCode.statistics?.link_conversion_rate || 0).toFixed(2)}%)</dd></div>
                                        <div><dt className="text-muted">{t('admin.promo_revenue_before')}</dt><dd className="mt-1 font-bold">{formatPrice(promoCode.statistics?.revenue_before_discount || 0)}</dd></div>
                                        <div><dt className="text-muted">{t('admin.promo_discount_total')}</dt><dd className="mt-1 font-bold">{formatPrice(promoCode.statistics?.promo_discounts_given || 0)}</dd></div>
                                        <div><dt className="text-muted">{t('admin.promo_net_revenue')}</dt><dd className="mt-1 font-bold">{formatPrice(promoCode.statistics?.net_revenue || 0)}</dd></div>
                                        <div><dt className="text-muted">{t('admin.promo_average_order')}</dt><dd className="mt-1 font-bold">{formatPrice(promoCode.statistics?.average_completed_order_value || 0)}</dd></div>
                                    </dl>
                                </details>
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
