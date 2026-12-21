import React from 'react';
import { describe, expect, it } from 'vitest';
import { act, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { CartProvider, useCart } from './support/modules.js';
import { server } from './support/server.js';
import { cartLine, products, promoPayload } from './support/fixtures.js';

// A tiny consumer that exposes the cart through the DOM.
function CartProbe() {
    const cart = useCart();
    return (
        <div>
            <output data-testid="count">{cart.count}</output>
            <output data-testid="subtotal">{cart.subtotal.toFixed(2)}</output>
            <output data-testid="discount">{cart.promoDiscount.toFixed(2)}</output>
            <output data-testid="total">{cart.total.toFixed(2)}</output>
            <output data-testid="lines">{cart.items.map((i) => `${i.id}x${i.quantity}`).join(',')}</output>
            <output data-testid="promo">{cart.promo?.code || ''}</output>
            <button onClick={() => cart.addItem(products[101])}>add101</button>
            <button onClick={() => cart.addItem(products[108], 2)}>add108x2</button>
            <button onClick={() => cart.addItem({ ...products[101], id: '999', in_stock: false })}>addOutOfStock</button>
            <button onClick={() => cart.addItem({ ...products[101], id: '998', price: 0, price_on_request: true })}>addOnRequest</button>
            <button onClick={() => cart.setQuantity('101', 500)}>qty500</button>
            <button onClick={() => cart.setQuantity('101', 0)}>qty0</button>
            <button onClick={() => cart.removeItem('101')}>remove101</button>
            <button onClick={() => cart.applyPromoCode(' save10 ').catch(() => {})}>applyPromo</button>
            <button onClick={() => cart.clear()}>clear</button>
        </div>
    );
}

function renderCart() {
    return render(<CartProvider><CartProbe /></CartProvider>);
}

const text = (id) => screen.getByTestId(id).textContent;
const storedCart = () => JSON.parse(localStorage.getItem('sentra_cart') || '[]');

describe('CartContext', () => {
    it('adds, merges, clamps, and removes items and keeps totals in cents', async () => {
        const user = userEvent.setup();
        renderCart();

        await user.click(screen.getByText('add101'));
        await user.click(screen.getByText('add101'));
        await user.click(screen.getByText('add108x2'));
        expect(text('lines')).toBe('101x2,108x2');
        expect(text('count')).toBe('4');
        expect(text('subtotal')).toBe('380.00');

        await user.click(screen.getByText('qty500'));
        expect(text('lines')).toBe('101x99,108x2');
        await user.click(screen.getByText('qty0'));
        expect(text('lines')).toBe('101x1,108x2');

        await user.click(screen.getByText('remove101'));
        expect(text('lines')).toBe('108x2');
        expect(text('total')).toBe('180.00');
    });

    it('refuses out-of-stock and price-on-request products', async () => {
        const user = userEvent.setup();
        renderCart();

        await user.click(screen.getByText('addOutOfStock'));
        await user.click(screen.getByText('addOnRequest'));
        expect(text('count')).toBe('0');
    });

    it('persists to localStorage.sentra_cart and restores on mount', async () => {
        const user = userEvent.setup();
        const { unmount } = renderCart();
        await user.click(screen.getByText('add108x2'));

        await waitFor(() => expect(storedCart()).toEqual([cartLine(products[108], 2)]));
        unmount();

        renderCart();
        await waitFor(() => expect(text('lines')).toBe('108x2'));
        expect(text('subtotal')).toBe('180.00');
    });

    it('restores a cart and refreshes prices from the API', async () => {
        localStorage.setItem('sentra_cart', JSON.stringify([cartLine({ ...products[101], price: 50 }, 2)]));
        renderCart();

        // Snapshot said 50.00, the API now says 100.00.
        await waitFor(() => expect(text('subtotal')).toBe('200.00'));
    });

    it('ignores corrupted storage', async () => {
        localStorage.setItem('sentra_cart', '{not json');
        renderCart();
        await waitFor(() => expect(text('count')).toBe('0'));
    });

    it('applies a promo code via the API and computes discount and total', async () => {
        const seen = [];
        server.use(http.get('/api/promo-codes/:code', ({ params }) => {
            seen.push(params.code);
            return HttpResponse.json(promoPayload());
        }));
        const user = userEvent.setup();
        renderCart();
        await user.click(screen.getByText('add101'));
        await user.click(screen.getByText('add108x2'));

        await user.click(screen.getByText('applyPromo'));

        await waitFor(() => expect(text('promo')).toBe('SAVE10'));
        expect(seen).toEqual(['save10']); // trimmed, case left to the server
        expect(text('subtotal')).toBe('280.00');
        expect(text('discount')).toBe('28.00');
        expect(text('total')).toBe('252.00');
        expect(JSON.parse(localStorage.getItem('sentra_promo_code')).code).toBe('SAVE10');
    });

    it('clear() empties the cart and the stored promo', async () => {
        server.use(http.get('/api/promo-codes/:code', () => HttpResponse.json(promoPayload())));
        const user = userEvent.setup();
        renderCart();
        await user.click(screen.getByText('add101'));
        await user.click(screen.getByText('applyPromo'));
        await waitFor(() => expect(text('promo')).toBe('SAVE10'));

        await act(async () => { await user.click(screen.getByText('clear')); });

        expect(text('count')).toBe('0');
        expect(text('promo')).toBe('');
        expect(localStorage.getItem('sentra_promo_code')).toBeNull();
        await waitFor(() => expect(storedCart()).toEqual([]));
    });
});
