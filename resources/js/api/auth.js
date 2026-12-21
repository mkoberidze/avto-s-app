import { getJson, patchJson, postJson } from './http.js';

export const requestOtp = (phone) => postJson('/auth/otp/request', { phone });
export const verifyOtp = (phone, otp) => postJson('/auth/otp/verify', { phone, otp });

/** Current user. A 401 here only means "not signed in", so it does not trigger the redirect. */
export const getCurrentUser = (options = {}) => getJson('/user', undefined, { ...options, skipAuthRedirect: true })
    .then((data) => data?.user || data);

export const updateCurrentUser = (payload) => patchJson('/user', payload).then((data) => data?.user || data);

/** Revoke a token on the server. The token is passed explicitly because it is already cleared locally. */
export const revokeToken = (token) => postJson('/auth/logout', null, {
    headers: { Authorization: `Bearer ${token}` },
    skipAuthRedirect: true,
});
