import { useEffect, useState } from 'react';
import { RouterProvider } from 'react-router-dom';
import { AuthProvider } from '../features/auth/AuthContext.jsx';
import { CartProvider } from '../features/cart/CartContext.jsx';
import { loginRedirect } from '../lib/safePath.js';
import { onSessionExpired } from '../lib/session.js';
import { createAppRouter } from './router.jsx';

export default function App() {
    const [router] = useState(createAppRouter);

    // A 401 from the API (expired or revoked token): go to login and come back afterwards.
    useEffect(() => onSessionExpired(() => {
        const { pathname, search } = router.state.location;
        if (pathname === '/login') return;
        router.navigate(loginRedirect(`${pathname}${search}`), { replace: true });
    }), [router]);

    return (
        <AuthProvider>
            <CartProvider>
                <RouterProvider router={router} />
            </CartProvider>
        </AuthProvider>
    );
}
