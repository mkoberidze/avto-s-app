import React from 'react';
import { describe, expect, it } from 'vitest';
import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { App, t } from './support/modules.js';
import { server } from './support/server.js';
import { cartLine, products, promoPayload, user as userFixture } from './support/fixtures.js';

// The whole <App/> is rendered, so these tests only depend on routes, visible
// text and network calls, not on where components live.
//
// App builds its router at import time, so navigation between tests goes
// through history + popstate.
function goTo(path) {
    act(() => {
        window.history.pushState(null, '', path);
        window.dispatchEvent(new PopStateEvent('popstate'));
    });
}

function signedIn() {
    localStorage.setItem('auth_token', 'tok-1');
    server.use(http.get('/api/user', () => HttpResponse.json({ status: 'ok', user: userFixture })));
}

function withCart(lines) {
    localStorage.setItem('sentra_cart', JSON.stringify(lines));
}

/** Records each POST /api/orders as a plain object built from its multipart body. */
function orderEndpoint(...responses) {
    const calls = [];
    server.use(http.post('/api/orders', async ({ request }) => {
        const form = await request.formData();
        calls.push(Object.fromEntries(form.entries()));
        const next = responses[Math.min(calls.length - 1, responses.length - 1)];
        return HttpResponse.json(next.body, { status: next.status });
    }));
    return calls;
}

async function openCheckout() {
    goTo('/checkout');
    render(<App />);
    return screen.findByRole('heading', { name: t('checkout.title') });
}

async function fillAndSubmit(user) {
    await user.type(screen.getByLabelText(t('checkout.address')), 'Tbilisi, Rustaveli 1');
    await user.click(screen.getByRole('button', { name: t('checkout.place') }));
}

const created = (overrides = {}) => ({
    status: 201,
    body: {
        id: 12, number: 'SO-00012', status: 'new', total: 290, promo_code: null,
        promo_discount: 0, item_count: 2, created_at: '2026-03-10T12:00:00.000000Z', ...overrides,
    },
});

describe('Checkout', () => {
    it('redirects guests to the login page', async () => {
        withCart([cartLine(products[101])]);
        goTo('/checkout');
        render(<App />);

        await screen.findByRole('heading', { name: t('login.title') });
        expect(window.location.pathname).toBe('/login');
        expect(new URLSearchParams(window.location.search).get('redirect')).toBe('/checkout');
    });

    it('submits the order with server-checkable fields and shows the confirmation', async () => {
        signedIn();
        withCart([cartLine(products[101], 2), cartLine(products[108], 1)]);
        const calls = orderEndpoint(created());
        const user = userEvent.setup();
        await openCheckout();

        await fillAndSubmit(user);

        await screen.findByRole('heading', { name: t('checkout.confirmation_title') });
        expect(screen.getByText(/SO-00012/)).toBeInTheDocument();
        expect(calls).toHaveLength(1);
        const sent = calls[0];
        expect(sent).toMatchObject({
            customer_name: 'Nika',
            address: 'Tbilisi, Rustaveli 1',
            expected_total: '290.00',
            'items[0][product_id]': '101',
            'items[0][quantity]': '2',
            'items[1][product_id]': '108',
            'items[1][quantity]': '1',
        });
        expect(sent.client_token).toMatch(/^[a-f0-9]{64}$/);
        expect(sent).not.toHaveProperty('promo_code');
        // Cart is emptied after a successful order.
        await waitFor(() => expect(JSON.parse(localStorage.getItem('sentra_cart'))).toEqual([]));
    });

    it('sends the active promo code and the promo-adjusted expected total', async () => {
        signedIn();
        withCart([cartLine(products[101], 2), cartLine(products[108], 1)]);
        server.use(http.get('/api/promo-codes/:code', () => HttpResponse.json(promoPayload())));
        const calls = orderEndpoint(created({ total: 261, promo_code: 'SAVE10', promo_discount: 29 }));
        const user = userEvent.setup();
        await openCheckout();

        await user.type(screen.getByLabelText(t('cart.promo_label')), 'save10');
        await user.click(screen.getByRole('button', { name: t('cart.promo_apply') }));
        await screen.findByText(t('cart.promo_applied'));
        await fillAndSubmit(user);

        await screen.findByRole('heading', { name: t('checkout.confirmation_title') });
        expect(calls[0]).toMatchObject({ promo_code: 'SAVE10', expected_total: '261.00' });
    });

    it('shows an invalid promo code error on 404', async () => {
        signedIn();
        withCart([cartLine(products[101])]);
        server.use(http.get('/api/promo-codes/:code', () => HttpResponse.json({ message: 'promo_code_invalid' }, { status: 404 })));
        const user = userEvent.setup();
        await openCheckout();

        await user.type(screen.getByLabelText(t('cart.promo_label')), 'NOPE');
        await user.click(screen.getByRole('button', { name: t('cart.promo_apply') }));

        expect(await screen.findByRole('alert')).toHaveTextContent(t('cart.promo_invalid'));
    });

    /**
     * CURRENT BEHAVIOUR on 409 order_total_changed (prices_changed):
     * prices are re-fetched, the new total is shown, the submit button is
     * replaced by "confirm updated total", and the next submit sends the new
     * expected_total with the SAME client_token.
     */
    it('handles 409 order_total_changed by refreshing prices and asking for confirmation', async () => {
        signedIn();
        withCart([cartLine(products[101], 2)]);
        const calls = orderEndpoint(
            {
                status: 409,
                body: {
                    message: 'order_total_changed', reason: 'prices_changed', expected_total: 200,
                    current_subtotal: 220, current_promo_discount: 0, current_total: 220,
                    items: [{ product_id: '101', unit_price: 110, quantity: 2 }],
                },
            },
            created({ total: 220, item_count: 1 }),
        );
        const user = userEvent.setup();
        await openCheckout();
        // The price goes up on the server after the page loaded.
        server.use(http.get('/api/products/101', () => HttpResponse.json({ ...products[101], price: 110 })));

        await fillAndSubmit(user);

        await screen.findByText(t('checkout.total_changed_review'));
        expect(screen.getByRole('status')).toHaveTextContent('220.00');
        expect(screen.queryByRole('button', { name: t('checkout.place') })).not.toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: t('checkout.confirm_updated_total') }));
        await user.click(screen.getByRole('button', { name: t('checkout.place') }));

        await screen.findByRole('heading', { name: t('checkout.confirmation_title') });
        expect(calls).toHaveLength(2);
        expect(calls[0].expected_total).toBe('200.00');
        expect(calls[1].expected_total).toBe('220.00');
        expect(calls[1].client_token).toBe(calls[0].client_token);
    });

    it('handles 409 promo_code_invalid by removing the promo and asking for confirmation', async () => {
        signedIn();
        withCart([cartLine(products[101], 1)]);
        server.use(http.get('/api/promo-codes/:code', () => HttpResponse.json(promoPayload())));
        const calls = orderEndpoint({
            status: 409,
            body: {
                message: 'order_total_changed', reason: 'promo_code_invalid', expected_total: 90,
                current_subtotal: 100, current_promo_discount: 0, current_total: 100,
                items: [{ product_id: '101', unit_price: 100, quantity: 1 }],
            },
        });
        const user = userEvent.setup();
        await openCheckout();
        await user.type(screen.getByLabelText(t('cart.promo_label')), 'SAVE10');
        await user.click(screen.getByRole('button', { name: t('cart.promo_apply') }));
        await screen.findByText(t('cart.promo_applied'));

        await fillAndSubmit(user);

        await screen.findByText(t('checkout.promo_expired_review'));
        expect(calls[0]).toMatchObject({ promo_code: 'SAVE10', expected_total: '90.00' });
        expect(localStorage.getItem('sentra_promo_code')).toBeNull();
        expect(screen.getByRole('button', { name: t('checkout.confirm_updated_total') })).toBeInTheDocument();
    });

    it('lists unavailable items from a 422 items_unavailable response', async () => {
        signedIn();
        withCart([cartLine(products[101], 1), cartLine(products[108], 1)]);
        orderEndpoint({
            status: 422,
            body: { message: 'items_unavailable', items: [{ product_id: '108', reason: 'out_of_stock' }] },
        });
        const user = userEvent.setup();
        await openCheckout();

        await fillAndSubmit(user);

        await screen.findByText(t('checkout.unavailable'));
        const list = screen.getByText(new RegExp(t('checkout.reason.out_of_stock'))).closest('li');
        expect(within(list).getByText(/Ajax hub/)).toBeInTheDocument();

        await user.click(within(list).getByRole('button', { name: t('checkout.remove_unavailable') }));
        await waitFor(() => expect(JSON.parse(localStorage.getItem('sentra_cart')).map((l) => l.id)).toEqual(['101']));
    });

    it('shows the generic validation error on other 422 responses', async () => {
        signedIn();
        withCart([cartLine(products[101], 1)]);
        orderEndpoint({ status: 422, body: { message: 'The given data was invalid.', errors: { address: ['x'] } } });
        const user = userEvent.setup();
        await openCheckout();

        await fillAndSubmit(user);

        expect(await screen.findByText(t('checkout.validation'))).toBeInTheDocument();
    });
});
