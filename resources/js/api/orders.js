import { getJson, postJson } from './http.js';
import { downloadFile } from './files.js';

export const getMyOrders = (options) => getJson('/orders', undefined, options).then((data) => data?.orders || []);
export const getMyOrder = (id, options) => getJson(`/orders/${encodeURIComponent(id)}`, undefined, options);

/** Place an order request. `body` is a FormData (it may carry an attachment). */
export const placeOrder = (body) => postJson('/orders', body, { timeout: 120_000 });

export const downloadOrderAttachment = (url, fallbackName) => downloadFile(url, fallbackName);
