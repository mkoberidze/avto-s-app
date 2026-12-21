import { Link } from 'react-router-dom';
import { Check } from 'lucide-react';
import { useI18n } from '../../../lib/i18n.js';
import Button from '../../../ui/Button.jsx';
import Price from '../../../ui/Price.jsx';

export default function OrderConfirmation({ order }) {
    const t = useI18n();
    return (
        <div className="container-shell grid min-h-[38rem] place-items-center py-12">
            <div role="status" className="max-w-lg text-center">
                <span className="mx-auto grid size-16 place-items-center rounded-full bg-emerald-50 text-emerald-600">
                    <Check size={30} aria-hidden="true" />
                </span>
                <h1 className="mt-6 text-3xl font-black text-navy">{t('checkout.confirmation_title')}</h1>
                <p className="mt-3 text-lg font-bold text-navy">{t('checkout.order_number')}: {order.number}</p>
                <p className="mt-2 text-muted"><Price value={order.total} /></p>
                <p className="mt-4 leading-7 text-muted">{t('checkout.confirmation_text')}</p>
                <p className="mt-3 text-xs text-muted">{t('cart.display_note')}</p>
                <Button as={Link} to="/" className="mt-7">{t('checkout.back_home')}</Button>
            </div>
        </div>
    );
}
