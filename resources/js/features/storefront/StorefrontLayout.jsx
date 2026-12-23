import { Suspense } from 'react';
import { Outlet } from 'react-router-dom';
import ScrollToTop from '../../ui/ScrollToTop.jsx';
import { SkeletonList } from '../../ui/Skeleton.jsx';
import CartDrawer from '../cart/CartDrawer.jsx';
import PromoCodeBanner from '../promo/PromoCodeBanner.jsx';
import Footer from './Footer.jsx';
import Header from './Header.jsx';
import { StorefrontDataProvider } from './StorefrontDataContext.jsx';

export default function StorefrontLayout() {
    return (
        <StorefrontDataProvider>
            <div className="storefront-root min-h-screen bg-white text-ink">
                <ScrollToTop />
                <Header />
                <PromoCodeBanner />
                <main>
                    <Suspense fallback={<div className="container-shell py-12"><SkeletonList count={3} className="h-24 rounded-xl" /></div>}>
                        <Outlet />
                    </Suspense>
                </main>
                <Footer />
                <CartDrawer />
            </div>
        </StorefrontDataProvider>
    );
}
