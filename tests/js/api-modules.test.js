import { describe, expect, it, vi } from 'vitest';
import axios from 'axios';
import { http, HttpResponse } from 'msw';
import { adminApi, catalogApi } from './support/modules.js';
import { server } from './support/server.js';

/** Catch-all that records method + path + query + body and echoes a marker. */
function recordAll() {
    const calls = [];
    const handler = async ({ request }) => {
        const url = new URL(request.url);
        let body = null;
        const type = request.headers.get('content-type') || '';
        if (type.includes('application/json')) body = await request.json();
        else if (type.includes('multipart/form-data')) {
            const form = await request.formData();
            body = Object.fromEntries([...form.entries()].map(([k, v]) => [k, typeof v === 'string' ? v : `file:${v.name}`]));
        }
        calls.push({ method: request.method, path: url.pathname, query: url.search, body });
        return HttpResponse.json({ ok: true, path: url.pathname });
    };
    server.use(
        http.get('/api/*', handler),
        http.post('/api/*', handler),
        http.put('/api/*', handler),
        http.patch('/api/*', handler),
    );
    return calls;
}

describe('catalog api module', () => {
    it('getProducts serializes arrays as key[] and drops empty values', async () => {
        const calls = recordAll();

        await catalogApi.getProducts({ brand: ['AJAX', 'Dahua'], q: '', category_id: null, page: 2, in_stock: true });

        expect(calls).toEqual([{
            method: 'GET',
            path: '/api/products',
            query: '?brand%5B%5D=AJAX&brand%5B%5D=Dahua&page=2&in_stock=true',
            body: null,
        }]);
    });

    it('get helpers resolve to the response body', async () => {
        const calls = recordAll();

        expect(await catalogApi.getProduct(101)).toEqual({ ok: true, path: '/api/products/101' });
        expect(await catalogApi.getCategories()).toEqual({ ok: true, path: '/api/categories' });
        expect(await catalogApi.getBrands()).toEqual({ ok: true, path: '/api/brands' });
        expect(calls.map((c) => c.path)).toEqual(['/api/products/101', '/api/categories', '/api/brands']);
    });

    it('getSettings always provides a logo_url string', async () => {
        server.use(http.get('/api/settings', () => HttpResponse.json({ store_name: 'SENTRA' })));

        expect(await catalogApi.getSettings()).toEqual({ store_name: 'SENTRA', logo_url: '' });
    });

    it('rejects with the axios error on 404', async () => {
        await expect(catalogApi.getProduct(424242)).rejects.toMatchObject({ response: { status: 404 } });
    });
});

describe('admin api module hits the documented endpoints', () => {
    const cases = [
        ['getAdminProducts', [{ page: 2 }], 'GET', '/api/admin/products', '?page=2', null],
        ['syncAdminCatalog', [], 'POST', '/api/admin/catalog/sync', '', null],
        ['getAdminProduct', [5], 'GET', '/api/admin/products/5', '', null],
        ['updateAdminProduct', [5, { is_hidden: true }], 'PUT', '/api/admin/products/5', '', { is_hidden: true }],
        ['getAdminCategories', [], 'GET', '/api/admin/categories', '', null],
        ['updateAdminCategory', [3, { nav_order: 1 }], 'PUT', '/api/admin/categories/3', '', { nav_order: 1 }],
        ['getAdminSettings', [], 'GET', '/api/admin/settings', '', null],
        ['saveAdminSettings', [{ store_name: 'S' }], 'POST', '/api/admin/settings', '', { store_name: 'S' }],
        ['getAdminDashboard', [], 'GET', '/api/admin/dashboard', '', null],
        ['getAdminOrders', [{ status: 'new' }], 'GET', '/api/admin/orders', '?status=new', null],
        ['getAdminOrder', [9], 'GET', '/api/admin/orders/9', '', null],
        ['updateAdminOrder', [9, { status: 'completed' }], 'PATCH', '/api/admin/orders/9', '', { status: 'completed' }],
        ['getAdminMessages', [{ handled: 0 }], 'GET', '/api/admin/messages', '?handled=0', null],
        ['updateAdminMessage', [4, { handled: true }], 'PATCH', '/api/admin/messages/4', '', { handled: true }],
        ['getAdminPromotions', [], 'GET', '/api/admin/promotions', '', null],
        ['saveAdminPromotion', [{ brand: 'AJAX' }], 'POST', '/api/admin/promotions', '', { brand: 'AJAX' }],
        ['endAdminPromotion', [2], 'PATCH', '/api/admin/promotions/2/end', '', null],
        ['getAdminPromoCodes', [], 'GET', '/api/admin/promo-codes', '', null],
        ['saveAdminPromoCode', [{ code: 'X' }], 'POST', '/api/admin/promo-codes', '', { code: 'X' }],
        ['endAdminPromoCode', [2], 'PATCH', '/api/admin/promo-codes/2/end', '', null],
    ];

    it.each(cases)('%s', async (fn, args, method, path, query, body) => {
        const calls = recordAll();

        const result = await adminApi[fn](...args);

        expect(result).toEqual({ ok: true, path });
        expect(calls).toHaveLength(1);
        expect(calls[0]).toMatchObject({ method, path, query });
        if (body) expect(calls[0].body).toEqual(body);
    });

    // jsdom File objects inside FormData crash MSW's XHR interceptor, so for
    // uploads we assert on the outgoing axios call instead of the network.
    it('uploadLogo and uploadFavicon POST multipart FormData with the right field name', async () => {
        const post = vi.spyOn(axios, 'post').mockResolvedValue({ data: { logo_url: 'u' } });
        const logo = new File(['png'], 'logo.png', { type: 'image/png' });
        const favicon = new File(['ico'], 'favicon.ico', { type: 'image/x-icon' });

        expect(await adminApi.uploadLogo(logo)).toEqual({ logo_url: 'u' });
        await adminApi.uploadFavicon(favicon);

        expect(post.mock.calls.map((c) => c[0])).toEqual([
            '/api/admin/settings/upload-logo',
            '/api/admin/settings/upload-favicon',
        ]);
        expect(post.mock.calls[0][1]).toBeInstanceOf(FormData);
        expect([...post.mock.calls[0][1].keys()]).toEqual(['logo']);
        expect(post.mock.calls[0][1].get('logo').name).toBe('logo.png');
        expect([...post.mock.calls[1][1].keys()]).toEqual(['favicon']);
    });

    it('every exported admin function is covered', () => {
        const covered = new Set([...cases.map((c) => c[0]), 'uploadLogo', 'uploadFavicon']);
        expect(Object.keys(adminApi).filter((name) => !covered.has(name))).toEqual([]);
    });
});
