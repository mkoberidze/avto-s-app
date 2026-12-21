const LOCALE = 'ka-GE';

function parse(value) {
    if (!value) return null;
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? null : date;
}

/** Date only, e.g. for order lists. Unparseable values are returned unchanged. */
export function formatDate(value) {
    const date = parse(value);
    return date ? date.toLocaleDateString(LOCALE) : (value || '');
}

/** Date and time, e.g. for admin detail views. */
export function formatDateTime(value) {
    const date = parse(value);
    return date ? date.toLocaleString(LOCALE) : (value || '');
}

/** Milliseconds timestamp or NaN. */
export function timestamp(value) {
    return Date.parse(value || '');
}
