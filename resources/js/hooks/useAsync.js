import { useCallback, useEffect, useRef, useState } from 'react';
import { isAbort } from '../api/http.js';

/**
 * Run an async loader and track { data, error, loading }.
 *
 *   const products = useAsync(({ signal }) => getProducts(query, { signal }), [query]);
 *
 * - Runs when `deps` change (ESLint checks them like useEffect deps).
 * - The latest request wins: a new run aborts the previous one, and the result
 *   of an outdated or aborted request is ignored.
 * - `data` resets to `initialData` when a new run starts, so stale results
 *   (e.g. the previous product's related items) are never shown.
 * - `reload()` runs it again, `setData()` patches the data in place.
 * - `enabled: false` skips running (e.g. until the user is signed in).
 * - `keepPreviousData: true` keeps showing the old data while a reload runs.
 */
export function useAsync(loader, deps, { enabled = true, initialData = null, keepPreviousData = false } = {}) {
    const [state, setState] = useState({ data: initialData, error: null, loading: enabled });
    const controllerRef = useRef(null);
    const initialRef = useRef(initialData);
    const keepRef = useRef(keepPreviousData);

    // The loader is re-created only when the caller's deps change.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    const load = useCallback(loader, deps);

    const run = useCallback(() => {
        controllerRef.current?.abort();
        const controller = new AbortController();
        controllerRef.current = controller;
        setState((current) => ({ data: keepRef.current ? current.data : initialRef.current, error: null, loading: true }));

        return Promise.resolve()
            .then(() => load({ signal: controller.signal }))
            .then(
                (data) => {
                    if (controllerRef.current !== controller) return undefined;
                    setState({ data, error: null, loading: false });
                    return data;
                },
                (error) => {
                    if (controllerRef.current !== controller || isAbort(error)) return undefined;
                    setState({ data: initialRef.current, error, loading: false });
                    return undefined;
                }
            );
    }, [load]);

    useEffect(() => {
        if (!enabled) {
            setState((current) => (current.loading ? { ...current, loading: false } : current));
            return undefined;
        }
        run();
        return () => {
            controllerRef.current?.abort();
            controllerRef.current = null;
        };
    }, [run, enabled]);

    const setData = useCallback((update) => {
        setState((current) => ({
            ...current,
            data: typeof update === 'function' ? update(current.data) : update,
        }));
    }, []);

    return { ...state, reload: run, setData };
}
