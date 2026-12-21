import { getJson } from './http.js';

export const getSettings = (options) => getJson('/settings', undefined, options)
    .then((data) => ({ ...data, logo_url: data?.logo_url || '' }));

export const getCategories = (options) => getJson('/categories', undefined, options);
export const getBrands = (options) => getJson('/brands', undefined, options);
export const getProducts = (params = {}, options) => getJson('/products', params, options);
export const getProduct = (id, options) => getJson(`/products/${encodeURIComponent(id)}`, undefined, options);

/** Several products in ONE request (`ids[]=..`), same item shape as the product list. */
export function getProductsByIds(ids, options) {
    const unique = [...new Set(ids.map(String))];
    if (!unique.length) return Promise.resolve([]);
    return getProducts({ ids: unique, per_page: unique.length }, options).then((data) => data?.products || []);
}
