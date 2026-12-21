// Storage access can throw (private mode, blocked cookies, quota). These
// helpers never throw and return null / false on failure.

function area(kind) {
    try {
        return kind === 'session' ? window.sessionStorage : window.localStorage;
    } catch {
        return null;
    }
}

export function readItem(key, kind = 'local') {
    try {
        return area(kind)?.getItem(key) ?? null;
    } catch {
        return null;
    }
}

export function writeItem(key, value, kind = 'local') {
    try {
        const store = area(kind);
        if (!store) return false;
        if (value == null) store.removeItem(key);
        else if (store.getItem(key) !== value) store.setItem(key, value);
        return true;
    } catch {
        return false;
    }
}

export function readJson(key, kind = 'local') {
    const raw = readItem(key, kind);
    if (raw == null) return null;
    try {
        return JSON.parse(raw);
    } catch {
        return null;
    }
}

export function writeJson(key, value, kind = 'local') {
    return writeItem(key, value == null ? null : JSON.stringify(value), kind);
}
