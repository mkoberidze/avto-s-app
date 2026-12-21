import React, { useState } from 'react';
import { describe, expect, it } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { http, HttpResponse } from 'msw';
import { AuthProvider, useAuth } from './support/modules.js';
import { server } from './support/server.js';
import { user as userFixture } from './support/fixtures.js';

function AuthProbe() {
    const auth = useAuth();
    const [error, setError] = useState('');
    const run = (fn) => () => fn().catch((e) => setError(String(e?.response?.status || e.message)));
    return (
        <div>
            <output data-testid="loading">{String(auth.loading)}</output>
            <output data-testid="authed">{String(auth.isAuthenticated)}</output>
            <output data-testid="name">{auth.user?.name || ''}</output>
            <output data-testid="admin">{String(auth.user?.hasRole?.('admin') ?? false)}</output>
            <output data-testid="error">{error}</output>
            <button onClick={run(() => auth.requestOtp('+995555000002'))}>request</button>
            <button onClick={run(() => auth.requestOtp('123'))}>requestShort</button>
            <button onClick={run(() => auth.verifyOtp('+995555000002', '123456'))}>verify</button>
            <button onClick={run(() => auth.updateProfile('Giorgi'))}>rename</button>
            <button onClick={() => auth.signOut()}>signOut</button>
        </div>
    );
}

const text = (id) => screen.getByTestId(id).textContent;

function renderAuth() {
    return render(<AuthProvider><AuthProbe /></AuthProvider>);
}

function authedUserHandler(payload = userFixture) {
    return http.get('/api/user', ({ request }) => (
        request.headers.get('Authorization') === 'Bearer tok-1'
            ? HttpResponse.json({ status: 'ok', user: payload })
            : HttpResponse.json({ message: 'Unauthenticated.' }, { status: 401 })
    ));
}

describe('AuthContext', () => {
    it('starts signed out when there is no token', async () => {
        renderAuth();
        await waitFor(() => expect(text('loading')).toBe('false'));
        expect(text('authed')).toBe('false');
        expect(server.requests.some((r) => r.url.endsWith('/api/user'))).toBe(false);
    });

    it('restores the session from localStorage.auth_token', async () => {
        localStorage.setItem('auth_token', 'tok-1');
        server.use(authedUserHandler({ ...userFixture, role: 'admin' }));

        renderAuth();

        await waitFor(() => expect(text('authed')).toBe('true'));
        expect(text('name')).toBe('Nika');
        expect(text('admin')).toBe('true');
    });

    it('treats a rejected stored token as signed out', async () => {
        localStorage.setItem('auth_token', 'expired');
        server.use(authedUserHandler());

        renderAuth();

        await waitFor(() => expect(text('loading')).toBe('false'));
        expect(text('authed')).toBe('false');
    });

    it('requests an OTP and validates the phone length client-side', async () => {
        const bodies = [];
        server.use(http.post('/api/auth/otp/request', async ({ request }) => {
            bodies.push(await request.json());
            return HttpResponse.json({ status: 'ok', expires_in: 600 });
        }));
        const user = userEvent.setup();
        renderAuth();

        await user.click(screen.getByText('request'));
        await waitFor(() => expect(bodies).toEqual([{ phone: '+995555000002' }]));

        await user.click(screen.getByText('requestShort'));
        await waitFor(() => expect(text('error')).toBe('Enter a valid phone number'));
        expect(bodies).toHaveLength(1);
    });

    it('signs in with verifyOtp, stores the token and sends it on later requests', async () => {
        server.use(
            http.post('/api/auth/otp/verify', async ({ request }) => {
                expect(await request.json()).toEqual({ phone: '+995555000002', otp: '123456' });
                return HttpResponse.json({ status: 'ok', message: 'Authenticated', token: 'tok-1', user: userFixture });
            }),
            http.patch('/api/user', async ({ request }) => {
                expect(request.headers.get('Authorization')).toBe('Bearer tok-1');
                const { name } = await request.json();
                return HttpResponse.json({ status: 'ok', user: { ...userFixture, name } });
            }),
        );
        const user = userEvent.setup();
        renderAuth();
        await waitFor(() => expect(text('loading')).toBe('false'));

        await user.click(screen.getByText('verify'));

        await waitFor(() => expect(text('authed')).toBe('true'));
        expect(localStorage.getItem('auth_token')).toBe('tok-1');
        expect(text('admin')).toBe('false');

        await user.click(screen.getByText('rename'));
        await waitFor(() => expect(text('name')).toBe('Giorgi'));
    });

    it('surfaces a wrong OTP as a 422 rejection and stays signed out', async () => {
        server.use(http.post('/api/auth/otp/verify', () => HttpResponse.json(
            { status: 'error', message: 'OTP is not valid' }, { status: 422 },
        )));
        const user = userEvent.setup();
        renderAuth();

        await user.click(screen.getByText('verify'));

        await waitFor(() => expect(text('error')).toBe('422'));
        expect(text('authed')).toBe('false');
        expect(localStorage.getItem('auth_token')).toBeNull();
    });

    it('signOut clears the user, the stored token and the axios header', async () => {
        localStorage.setItem('auth_token', 'tok-1');
        server.use(authedUserHandler());
        const user = userEvent.setup();
        renderAuth();
        await waitFor(() => expect(text('authed')).toBe('true'));

        await user.click(screen.getByText('signOut'));

        expect(text('authed')).toBe('false');
        expect(localStorage.getItem('auth_token')).toBeNull();
        expect(axios.defaults.headers.common.Authorization).toBeUndefined();
    });

    /**
     * CURRENT BEHAVIOUR (audit #10): signOut does NOT call POST /api/auth/logout,
     * so the server-side token stays valid for 30 days.
     * When logout revocation lands, flip this to expect exactly one logout call
     * carrying "Authorization: Bearer tok-1".
     */
    it('signOut does not revoke the token on the server (audit #10, will change)', async () => {
        localStorage.setItem('auth_token', 'tok-1');
        const logoutCalls = [];
        server.use(
            authedUserHandler(),
            http.post('/api/auth/logout', ({ request }) => {
                logoutCalls.push(request.headers.get('Authorization'));
                return HttpResponse.json({ status: 'ok', message: 'Logged out successfully' });
            }),
        );
        const user = userEvent.setup();
        renderAuth();
        await waitFor(() => expect(text('authed')).toBe('true'));

        await user.click(screen.getByText('signOut'));
        await new Promise((resolve) => setTimeout(resolve, 50));

        expect(logoutCalls).toEqual([]);
    });
});
