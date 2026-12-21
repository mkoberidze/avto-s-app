import { useEffect } from 'react';

/** Adds <meta name="robots" content="noindex"> while the component is mounted (e.g. 404 pages). */
export function useNoIndex() {
    useEffect(() => {
        const meta = document.createElement('meta');
        meta.name = 'robots';
        meta.content = 'noindex';
        document.head.appendChild(meta);
        return () => meta.remove();
    }, []);
}
