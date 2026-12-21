import { Navigate, useLocation } from 'react-router-dom';
import { loginRedirect } from '../../lib/safePath.js';
import { useAuth } from './AuthContext.jsx';

/**
 * Renders `children` only for a signed-in user (optionally with `role`).
 * Guests go to the login page and come back afterwards; users without the
 * role go home. `fallback` is shown while the session is being restored.
 */
export default function RequireAuth({ role, fallback = null, children }) {
    const { isAuthenticated, loading, user } = useAuth();
    const location = useLocation();

    if (loading) return fallback;
    if (!isAuthenticated) return <Navigate to={loginRedirect(`${location.pathname}${location.search}`)} replace />;
    if (role && user?.role !== role) return <Navigate to="/" replace />;
    return children;
}
