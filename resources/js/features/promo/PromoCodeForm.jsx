import { useEffect, useState } from 'react';
import { errorStatus } from '../../api/http.js';
import { useI18n } from '../../lib/i18n.js';
import { FieldError } from '../../ui/Alert.jsx';
import Button from '../../ui/Button.jsx';
import Countdown from '../../ui/Countdown.jsx';
import { useCart } from '../cart/CartContext.jsx';

/** Enter, replace or remove the promo code (cart page and checkout). */
export default function PromoCodeForm({ className = '', onChange }) {
    const t = useI18n();
    const { promo, promoActive, promoExpiresAt, applyPromoCode, removePromoCode } = useCart();
    const [code, setCode] = useState(promo?.code || '');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');

    // Show the code that is actually applied (e.g. after another tab changed it).
    const appliedCode = promo?.code || '';
    useEffect(() => { setCode(appliedCode); }, [appliedCode]);

    async function submit(event) {
        event.preventDefault();
        setBusy(true);
        setError('');
        setNotice('');
        try {
            const result = await applyPromoCode(code);
            setNotice(t(result.replaced ? 'cart.promo_replaced' : 'cart.promo_applied'));
            onChange?.();
        } catch (err) {
            setError(errorStatus(err) === 404 ? t('cart.promo_invalid') : t('cart.promo_error'));
        } finally {
            setBusy(false);
        }
    }

    function remove() {
        removePromoCode();
        setCode('');
        setNotice('');
        setError('');
        onChange?.();
    }

    return (
        <form onSubmit={submit} className={`max-w-xl rounded-xl border border-line bg-surface p-4 ${className}`}>
            <label className="form-label" htmlFor="promo-code">{t('cart.promo_label')}</label>
            <div className="mt-2 flex gap-2">
                <input
                    id="promo-code"
                    value={code}
                    onChange={(event) => setCode(event.target.value)}
                    className="form-input mt-0 min-w-0 bg-white"
                    maxLength={32}
                    autoComplete="off"
                />
                <Button type="submit" className="shrink-0 px-3" disabled={busy || !code.trim()}>
                    {busy ? t('cart.promo_applying') : t('cart.promo_apply')}
                </Button>
            </div>
            {promoActive ? (
                <div className="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm text-emerald-700">
                    <span className="font-semibold">{promo.code} · −{promo.discount_percent}%</span>
                    <button type="button" onClick={remove} className="font-semibold underline">{t('cart.promo_remove')}</button>
                    <Countdown endsAt={promoExpiresAt} />
                </div>
            ) : null}
            {notice ? <p role="status" className="mt-3 text-sm font-semibold text-emerald-700">{notice}</p> : null}
            <FieldError className="mt-3">{error}</FieldError>
        </form>
    );
}
