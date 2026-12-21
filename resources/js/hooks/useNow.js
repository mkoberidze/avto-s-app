import { useCallback, useEffect, useState } from 'react';

/**
 * Current time that re-renders only the calling component every `intervalMs`.
 * Pass `enabled = false` to stop ticking (e.g. no countdown to show).
 */
export function useNow(intervalMs = 1000, enabled = true) {
    const [now, setNow] = useState(() => Date.now());
    useEffect(() => {
        if (!enabled) return undefined;
        setNow(Date.now());
        const id = window.setInterval(() => setNow(Date.now()), intervalMs);
        return () => window.clearInterval(id);
    }, [intervalMs, enabled]);
    return now;
}

// setTimeout cannot wait longer than ~24.8 days.
const MAX_DELAY = 2 ** 31 - 1;

/**
 * Current time that changes only when the next of `deadlines` (ms timestamps)
 * passes. Lets a component react to an expiry without ticking every second.
 */
export function useDeadlineNow(deadlines) {
    const [now, setNow] = useState(() => Date.now());
    const next = deadlines.filter((value) => Number.isFinite(value) && value > now).reduce((a, b) => Math.min(a, b), Infinity);

    useEffect(() => {
        if (!Number.isFinite(next)) return undefined;
        const delay = Math.min(MAX_DELAY, Math.max(0, next - Date.now()) + 50);
        const id = window.setTimeout(() => setNow(Date.now()), delay);
        return () => window.clearTimeout(id);
    }, [next]);

    const refreshNow = useCallback(() => setNow(Date.now()), []);
    return { now, refreshNow };
}
