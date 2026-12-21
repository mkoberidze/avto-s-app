import axios from 'axios';
import { expireSession, getToken } from '../lib/session.js';

/**
 * The one HTTP client for the SPA. Every request goes through it, so the base
 * URL, timeout, bearer token and 401 handling live in one place.
 *
 * Per-request options:
 * - `skipAuthRedirect: true` turns off the 401 handling (session probe, logout).
 */
const http = axios.create({
    baseURL: '/api',
    timeout: 20_000,
    headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
    // Arrays are sent as key[]=a&key[]=b, the format Laravel expects.
    paramsSerializer: { serialize: serializeParams },
});

// OTP endpoints answer 401-like errors for wrong codes; they must not end the session.
const NO_REDIRECT_PATHS = [/^\/?auth\/otp\//];

http.interceptors.request.use((config) => {
    const token = getToken();
    if (token && !config.headers.Authorization) {
        config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
});

http.interceptors.response.use(
    (response) => response,
    (error) => {
        const config = error?.config || {};
        if (
            error?.response?.status === 401
            && !config.skipAuthRedirect
            && !NO_REDIRECT_PATHS.some((pattern) => pattern.test(config.url || ''))
        ) {
            expireSession();
        }
        return Promise.reject(error);
    }
);

export function serializeParams(params = {}) {
    const search = new URLSearchParams();
    Object.entries(params).forEach(([key, value]) => {
        if (Array.isArray(value)) {
            value.forEach((item) => search.append(`${key}[]`, item));
        } else if (value !== undefined && value !== null && value !== '') {
            search.append(key, String(value));
        }
    });
    return search.toString();
}

/** Response body of a request. `options` is passed to axios (e.g. `{ signal }`). */
export const getJson = (url, params, options = {}) => http.get(url, { ...options, params }).then((res) => res.data);
export const postJson = (url, body, options = {}) => http.post(url, body, options).then((res) => res.data);
export const putJson = (url, body, options = {}) => http.put(url, body, options).then((res) => res.data);
export const patchJson = (url, body, options = {}) => http.patch(url, body, options).then((res) => res.data);

/** HTTP status of a failed request, or undefined for network errors. */
export function errorStatus(error) {
    return error?.response?.status;
}

/** Body of a failed request's response. */
export function errorBody(error) {
    return error?.response?.data || {};
}

/** True when a request was aborted (AbortController or unmount). */
export function isAbort(error) {
    return axios.isCancel(error) || error?.name === 'AbortError' || error?.name === 'CanceledError';
}

export default http;
