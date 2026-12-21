import { useEffect } from 'react';

/** Ask the browser to confirm closing or reloading the tab while `dirty` is true. */
export function useUnsavedChangesWarning(dirty) {
    useEffect(() => {
        if (!dirty) return undefined;
        const onBeforeUnload = (event) => {
            event.preventDefault();
            event.returnValue = '';
        };
        window.addEventListener('beforeunload', onBeforeUnload);
        return () => window.removeEventListener('beforeunload', onBeforeUnload);
    }, [dirty]);
}
