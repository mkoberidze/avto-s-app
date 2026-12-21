import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { getCurrentUser, requestOtp as requestOtpApi, revokeToken, updateCurrentUser, verifyOtp as verifyOtpApi } from '../../api/auth.js';
import { errorStatus } from '../../api/http.js';
import { clearToken, endSession, getToken, onSessionExpired, setToken } from '../../lib/session.js';

const AuthContext = createContext(null);

function withRoles(user) {
    if (!user) return null;
    return { ...user, hasRole: (role) => user.role === role };
}

export function AuthProvider({ children }) {
    const [user, setUser] = useState(null);
    const [loading, setLoading] = useState(() => Boolean(getToken()));

    // Restore the session from the stored token.
    useEffect(() => {
        if (!getToken()) return undefined;
        const controller = new AbortController();
        getCurrentUser({ signal: controller.signal })
            .then((payload) => setUser(withRoles(payload)))
            .catch((error) => {
                if (controller.signal.aborted) return;
                if (errorStatus(error) === 401) clearToken();
                setUser(null);
            })
            .finally(() => {
                if (!controller.signal.aborted) setLoading(false);
            });
        return () => controller.abort();
    }, []);

    // Any API call answered with 401 ends the local session (see api/http.js).
    useEffect(() => onSessionExpired(() => setUser(null)), []);

    // Signing out in another tab removes the token; follow it here.
    useEffect(() => {
        const onStorage = (event) => {
            if ((event.key === null || event.key === 'auth_token') && !getToken()) setUser(null);
        };
        window.addEventListener('storage', onStorage);
        return () => window.removeEventListener('storage', onStorage);
    }, []);

    const requestOtp = useCallback(async (phone) => {
        if (!phone || phone.length < 6) throw new Error('Enter a valid phone number');
        await requestOtpApi(phone);
        return true;
    }, []);

    const verifyOtp = useCallback(async (phone, code) => {
        const { token, user: payload } = (await verifyOtpApi(phone, code)) || {};
        if (!token || !payload) throw new Error('missing_token');
        setToken(token);
        setUser(withRoles(payload));
        return payload;
    }, []);

    const updateProfile = useCallback(async (name) => {
        const payload = await updateCurrentUser({ name });
        setUser(withRoles(payload));
        return payload;
    }, []);

    /**
     * Sign out locally right away (token, user, cart and promo) and revoke the
     * token on the server in the background. Server errors are ignored.
     */
    const signOut = useCallback(() => {
        const token = getToken();
        setUser(null);
        endSession();
        if (!token) return Promise.resolve();
        return revokeToken(token).catch(() => {});
    }, []);

    const value = useMemo(() => ({
        isAuthenticated: Boolean(user),
        isAdmin: user?.role === 'admin',
        user,
        loading,
        requestOtp,
        verifyOtp,
        updateProfile,
        signOut,
    }), [user, loading, requestOtp, verifyOtp, updateProfile, signOut]);

    return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
    const ctx = useContext(AuthContext);
    if (!ctx) throw new Error('useAuth must be used within an AuthProvider');
    return ctx;
}
