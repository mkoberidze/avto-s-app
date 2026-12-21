import { http, HttpResponse } from 'msw';
import { setupServer } from 'msw/node';
import { products } from './fixtures.js';

/**
 * Default API stubs used by every test. Shapes mirror the backend contract
 * tests in tests/Feature/Contract (keep them in sync).
 */
export const defaultHandlers = [
    http.get('/api/settings', () => HttpResponse.json({
        store_name: '', contact_email: '', phone: '', address: '', delivery_note: '', logo_url: '', favicon_url: '',
    })),
    http.get('/api/categories', () => HttpResponse.json([])),
    http.get('/api/brands', () => HttpResponse.json([])),
    http.get('/api/products', () => HttpResponse.json({ products: Object.values(products), total: 2, page: 1, per_page: 24 })),
    http.get('/api/products/:id', ({ params }) => {
        const product = products[params.id];
        return product ? HttpResponse.json(product) : HttpResponse.json({ message: 'Not found' }, { status: 404 });
    }),
    http.get('/api/user', () => HttpResponse.json({ message: 'Unauthenticated.' }, { status: 401 })),
    http.get('/api/orders', () => HttpResponse.json({ orders: [] })),
];

export const server = setupServer(...defaultHandlers);

/** Every request seen by MSW in the current test (cleared after each test). */
server.requests = [];
server.events.on('request:start', ({ request }) => {
    server.requests.push(request.clone());
});
