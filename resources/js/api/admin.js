import { getJson, patchJson, postJson, putJson } from './http.js';
import { downloadFile } from './files.js';

// Every admin endpoint sits under /api/admin and needs an admin token.
// The last `options` argument is passed to axios (e.g. `{ signal }`).

function upload(url, field, file) {
    const data = new FormData();
    data.append(field, file);
    return postJson(url, data);
}

// Dashboard
export const getAdminDashboard = (options) => getJson('/admin/dashboard', undefined, options);

// Catalog
export const getAdminProducts = (params = {}, options) => getJson('/admin/products', params, options);
export const getAdminProduct = (id, options) => getJson(`/admin/products/${id}`, undefined, options);
export const updateAdminProduct = (id, payload) => putJson(`/admin/products/${id}`, payload);
export const syncAdminCatalog = () => postJson('/admin/catalog/sync', null, { timeout: 0 });
export const getAdminCategories = (options) => getJson('/admin/categories', undefined, options);
export const updateAdminCategory = (id, payload) => putJson(`/admin/categories/${id}`, payload);

// Settings
export const getAdminSettings = (options) => getJson('/admin/settings', undefined, options);
export const saveAdminSettings = (payload) => postJson('/admin/settings', payload);
export const uploadLogo = (file) => upload('/admin/settings/upload-logo', 'logo', file);
export const uploadFavicon = (file) => upload('/admin/settings/upload-favicon', 'favicon', file);

// Orders
export const getAdminOrders = (params = {}, options) => getJson('/admin/orders', params, options);
export const getAdminOrder = (id, options) => getJson(`/admin/orders/${id}`, undefined, options);
export const updateAdminOrder = (id, payload) => patchJson(`/admin/orders/${id}`, payload);
export const downloadAdminAttachment = (url, fallbackName) => downloadFile(url, fallbackName);

// Contact messages
export const getAdminMessages = (params = {}, options) => getJson('/admin/messages', params, options);
export const updateAdminMessage = (id, payload) => patchJson(`/admin/messages/${id}`, payload);

// Brand promotions
export const getAdminPromotions = (options) => getJson('/admin/promotions', undefined, options);
export const saveAdminPromotion = (payload) => postJson('/admin/promotions', payload);
export const endAdminPromotion = (id) => patchJson(`/admin/promotions/${id}/end`);

// Promo codes
export const getAdminPromoCodes = (options) => getJson('/admin/promo-codes', undefined, options);
export const saveAdminPromoCode = (payload) => postJson('/admin/promo-codes', payload);
export const endAdminPromoCode = (id) => patchJson(`/admin/promo-codes/${id}/end`);
