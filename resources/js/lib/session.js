import { readItem, writeItem } from './storage.js';

// The Sanctum bearer token lives in localStorage.auth_token. This module is the
// only place that reads or writes it, and it lets the auth context, the HTTP
// client and the cart react to session changes without importing each other.

const TOKEN_KEY = 'auth_token';
const listeners = { expired: new Set(), logout: new Set() };

export function getToken() {
    return readItem(TOKEN_KEY);
}

export function setToken(token) {
    writeItem(TOKEN_KEY, token || null);
}

export function clearToken() {
    writeItem(TOKEN_KEY, null);
}

function subscribe(event, listener) {
    listeners[event].add(listener);
    return () => listeners[event].delete(listener);
}

function emit(event, payload) {
    listeners[event].forEach((listener) => listener(payload));
}

/** The server rejected the token (401). */
export const onSessionExpired = (listener) => subscribe('expired', listener);
export const onLogout = (listener) => subscribe('logout', listener);

export function expireSession() {
    clearToken();
    emit('expired');
}

export function endSession() {
    clearToken();
    emit('logout');
}
