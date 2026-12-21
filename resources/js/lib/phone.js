export const PHONE_PREFIX = '+995';

export function digitsOnly(value, max) {
    return String(value ?? '').replace(/\D/g, '').slice(0, max);
}

/** A Georgian mobile number without the country code: 9 digits starting with 5. */
export function isValidLocalMobile(localNumber) {
    return /^5\d{8}$/.test(localNumber);
}

export function toInternational(localNumber) {
    return `${PHONE_PREFIX}${localNumber}`;
}
