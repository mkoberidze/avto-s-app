import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { errorStatus, isAbort } from '../../api/http.js';
import { getPromoCode } from '../../api/promoCodes.js';
import { useI18n } from '../../lib/i18n.js';
import { FieldError } from '../../ui/Alert.jsx';
import { useCart } from '../cart/CartContext.jsx';
import NotFoundPage from '../storefront/pages/NotFoundPage.jsx';
import { isPromoCodeFormat } from './promoStorage.js';

/**
 * `/:promoCode` catch-all. A slug that is a valid, active promo code applies
 * it (and records the link visit) and goes home; anything else is a 404.
 * The visit is only recorded after the code is confirmed to exist.
 */
export default function PromoCodeLanding() {
    const t = useI18n();
    const { promoCode = '' } = useParams();
    const navigate = useNavigate();
    const { applyPromoCode } = useCart();
    const validFormat = isPromoCodeFormat(promoCode);
    const [status, setStatus] = useState(validFormat ? 'checking' : 'missing');

    useEffect(() => {
        if (!validFormat) {
            setStatus('missing');
            return undefined;
        }
        setStatus('checking');
        const controller = new AbortController();
        getPromoCode(promoCode, { signal: controller.signal })
            .then(() => {
                if (controller.signal.aborted) return undefined;
                return applyPromoCode(promoCode, { viaLink: true }).then(() => {
                    if (!controller.signal.aborted) navigate('/', { replace: true });
                });
            })
            .catch((error) => {
                if (controller.signal.aborted || isAbort(error)) return;
                setStatus(errorStatus(error) === 404 ? 'missing' : 'error');
            });
        return () => controller.abort();
    }, [applyPromoCode, navigate, promoCode, validFormat]);

    if (status === 'missing') return <NotFoundPage body={t('notfound.promo_body')} />;

    return (
        <div className="container-shell grid min-h-[30rem] place-items-center py-12">
            {status === 'error'
                ? <FieldError>{t('cart.promo_error')}</FieldError>
                : <p role="status" className="text-sm font-semibold text-muted">{t('cart.promo_checking')}</p>}
        </div>
    );
}
