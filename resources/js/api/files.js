import http from './http.js';
import { filenameFromDisposition, saveBlob } from '../lib/download.js';

/**
 * Download a protected file (order attachments) with the bearer token and save it.
 * `url` is the absolute API path returned by the backend (e.g. /api/orders/1/attachment).
 */
export async function downloadFile(url, fallbackName = 'attachment') {
    const response = await http.get(url, { baseURL: '', responseType: 'blob', timeout: 120_000 });
    const name = filenameFromDisposition(response.headers?.['content-disposition'], fallbackName);
    saveBlob(response.data, name);
}
