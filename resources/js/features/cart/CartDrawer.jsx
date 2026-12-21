import { Link } from 'react-router-dom';
import { useI18n } from '../../lib/i18n.js';
import Button from '../../ui/Button.jsx';
import EmptyState from '../../ui/EmptyState.jsx';
import { useCart } from './CartContext.jsx';
import CartLines from './components/CartLines.jsx';
import OrderSummary from './components/OrderSummary.jsx';
import Drawer from '../../ui/Drawer.jsx';

export default function CartDrawer() {
    const t = useI18n();
    const { items, drawerOpen, closeDrawer } = useCart();

    return (
        <Drawer
            open={drawerOpen}
            onClose={closeDrawer}
            title={t('cart.title')}
            bodyClassName="px-5"
            footer={items.length ? (
                <>
                    <OrderSummary compact />
                    <Button as={Link} to="/checkout" onClick={closeDrawer} className="w-full">{t('cart.proceed')}</Button>
                </>
            ) : null}
        >
            {items.length
                ? <CartLines onNavigate={closeDrawer} />
                : <div className="pt-8"><EmptyState title={t('cart.empty')} body={t('cart.continue')} /></div>}
        </Drawer>
    );
}
