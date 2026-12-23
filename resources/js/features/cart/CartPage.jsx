import { Link } from 'react-router-dom';
import { ChevronRight } from 'lucide-react';
import { useI18n } from '../../lib/i18n.js';
import Button from '../../ui/Button.jsx';
import EmptyState from '../../ui/EmptyState.jsx';
import PromoCodeForm from '../promo/PromoCodeForm.jsx';
import { useCart } from './CartContext.jsx';
import CartLines from './components/CartLines.jsx';
import OrderSummary from './components/OrderSummary.jsx';
import { usePageTitle } from '../../hooks/usePageTitle.js';

export default function CartPage() {
    const t = useI18n();
    usePageTitle(t('nav.cart'), { indexable: false });
    const { items } = useCart();

    return (
        <div className="container-shell py-10">
            <nav aria-label={t('nav.home')} className="mb-8 flex items-center gap-2 text-sm text-muted">
                <Link to="/">{t('nav.home')}</Link>
                <ChevronRight size={14} aria-hidden="true" />
                <span aria-current="page" className="text-navy">{t('cart.title')}</span>
            </nav>
            <h1 className="section-title mb-8">{t('cart.title')}</h1>
            <PromoCodeForm className="mb-8" />
            {items.length ? (
                <div className="grid gap-8 lg:grid-cols-[1fr_22rem]">
                    <div className="rounded-xl border border-line bg-white px-5">
                        <CartLines />
                    </div>
                    <aside className="h-fit rounded-xl bg-surface p-6">
                        <h2 className="mb-4 text-lg font-bold text-navy">{t('cart.total')}</h2>
                        <OrderSummary showDelivery />
                        <Button as={Link} to="/checkout" className="w-full">{t('cart.proceed')}</Button>
                    </aside>
                </div>
            ) : (
                <EmptyState
                    title={t('cart.empty')}
                    action={<Button as={Link} to="/products" variant="ghost">{t('cart.continue')}</Button>}
                />
            )}
        </div>
    );
}
