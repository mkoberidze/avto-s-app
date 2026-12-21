import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * A short-lived message (toast). `flash(text, tone)` shows it and hides it after
 * `durationMs`; the timer is cleared on unmount and when a new message comes in.
 */
export function useFlash(durationMs = 4000) {
    const [message, setMessage] = useState(null);
    const timer = useRef(null);

    const clear = useCallback(() => {
        window.clearTimeout(timer.current);
        setMessage(null);
    }, []);

    const flash = useCallback((text, tone = 'error') => {
        window.clearTimeout(timer.current);
        setMessage({ text, tone });
        if (durationMs > 0) timer.current = window.setTimeout(() => setMessage(null), durationMs);
    }, [durationMs]);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    return { message, flash, clear };
}
