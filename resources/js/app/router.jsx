import { lazy, Suspense } from 'react';
import { createBrowserRouter, Navigate } from 'react-router-dom';
import RequireAuth from '../features/auth/RequireAuth.jsx';
import LoginPage from '../features/auth/LoginPage.jsx';
import CartPage from '../features/cart/CartPage.jsx';
import BrandsPage from '../features/catalog/BrandsPage.jsx';
import CatalogPage from '../features/catalog/CatalogPage.jsx';
import ProductPage from '../features/catalog/ProductPage.jsx';
import PromoCodeLanding from '../features/promo/PromoCodeLanding.jsx';
import AboutPage from '../features/storefront/pages/AboutPage.jsx';
import ContactPage from '../features/storefront/pages/ContactPage.jsx';
import HomePage from '../features/storefront/pages/HomePage.jsx';
import NotFoundPage from '../features/storefront/pages/NotFoundPage.jsx';
import StorefrontLayout from '../features/storefront/StorefrontLayout.jsx';
import RouteError from '../ui/RouteError.jsx';
import { SkeletonList } from '../ui/Skeleton.jsx';

// Loaded on demand: customers never download the admin panel, and the
// signed-in pages load only when opened.
const AccountPage = lazy(() => import('../features/account/AccountPage.jsx'));
const CheckoutPage = lazy(() => import('../features/checkout/CheckoutPage.jsx'));
const AdminLayout = lazy(() => import('../features/admin/AdminLayout.jsx'));
const AdminSectionPage = lazy(() => import('../features/admin/AdminSectionPage.jsx'));
const OrderDetailSection = lazy(() => import('../features/admin/orders/OrderDetailSection.jsx'));

const pageFallback = <div className="container-shell py-12"><SkeletonList count={3} className="h-24 rounded-xl" /></div>;
const signedIn = (page) => <RequireAuth fallback={pageFallback}>{page}</RequireAuth>;

/**
 * Every client route. Keep in sync with PromoCodes::RESERVED_CODES on the
 * server: `/:promoCode` catches any other single-segment path.
 */
export const routes = [
    { path: '/forms', element: <Navigate to="/" replace /> },
    { path: '/forms/*', element: <Navigate to="/" replace /> },
    { path: '/services', element: <Navigate to="/" replace /> },
    {
        path: '/admin',
        errorElement: <RouteError />,
        element: (
            <Suspense fallback={<div className="min-h-screen bg-surface" />}>
                <AdminLayout />
            </Suspense>
        ),
        children: [
            { index: true, element: <Navigate to="dashboard" replace /> },
            { path: 'orders/:id', element: <OrderDetailSection /> },
            { path: ':section', element: <AdminSectionPage /> },
            { path: '*', element: <NotFoundPage actionTo="/admin/dashboard" secondaryTo={null} /> },
        ],
    },
    {
        element: <StorefrontLayout />,
        errorElement: <RouteError />,
        children: [
            { path: '/', element: <HomePage /> },
            { path: '/products', element: <CatalogPage /> },
            { path: '/products/category/:id', element: <CatalogPage /> },
            { path: '/products/:id', element: <ProductPage /> },
            { path: '/brands', element: <BrandsPage /> },
            { path: '/brands/:brand', element: <CatalogPage /> },
            { path: '/cart', element: <CartPage /> },
            { path: '/checkout', element: signedIn(<CheckoutPage />) },
            { path: '/login', element: <LoginPage /> },
            { path: '/account', element: signedIn(<AccountPage />) },
            { path: '/about', element: <AboutPage /> },
            { path: '/contact', element: <ContactPage /> },
            { path: '/:promoCode', element: <PromoCodeLanding /> },
            { path: '*', element: <NotFoundPage /> },
        ],
    },
];

export function createAppRouter() {
    return createBrowserRouter(routes);
}
