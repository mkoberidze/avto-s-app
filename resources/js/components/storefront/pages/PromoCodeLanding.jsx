import React, { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { useCart } from '../../../contexts/CartContext.jsx';
import { useI18n } from '../../../contexts/i18n.js';
import NotFoundPage from './NotFoundPage.jsx';

export default function PromoCodeLanding() {
    const t = useI18n();
    const { promoCode } = useParams();
    const navigate = useNavigate();
    const { applyPromoCode } = useCart();
    const [error, setError] = useState(false);
    const [checked, setChecked] = useState(false);

    useEffect(() => {
        let cancelled = false;
        applyPromoCode(promoCode, { viaLink: true })
            .then(() => {
                if (!cancelled) navigate('/', { replace: true });
            })
            .catch((requestError) => {
                if (!cancelled) {
                    if (requestError?.response?.status !== 404) setError(true);
                    setChecked(true);
                }
            });
        return () => { cancelled = true; };
    }, [applyPromoCode, navigate, promoCode]);

    if (error) {
        return (
            <div className="container-shell grid min-h-[30rem] place-items-center py-12">
                <p role="alert" className="text-sm font-semibold text-red-600">{t('cart.promo_error')}</p>
            </div>
        );
    }

    if (!checked) {
        return (
            <div className="container-shell grid min-h-[30rem] place-items-center py-12">
                <p role="status" className="text-sm font-semibold text-muted">{t('cart.promo_checking')}</p>
            </div>
        );
    }

    return (
        <NotFoundPage />
    );
}
