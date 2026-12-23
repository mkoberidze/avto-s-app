import { useEffect } from 'react';
import { useRouteError } from 'react-router-dom';
import { useI18n } from '../lib/i18n.js';
import Button from './Button.jsx';

const CHUNK_ERROR = /Failed to fetch dynamically imported module|Importing a module script failed|error loading dynamically imported module|Unable to preload CSS/i;

/** A chunk from the previous deploy no longer exists: the page needs a reload, not an error. */
export function isChunkLoadError(error) {
    return CHUNK_ERROR.test(String(error?.message || error || ''));
}

/**
 * Shown when a route throws while rendering or loading (the router's
 * errorElement), instead of a blank page.
 */
export default function RouteError() {
    const t = useI18n();
    const error = useRouteError();
    const chunkError = isChunkLoadError(error);

    useEffect(() => {
        if (!chunkError) console.error(error);
    }, [chunkError, error]);

    return (
        <div role="alert" className="grid min-h-[60vh] place-items-center px-6 py-12 text-center">
            <div className="max-w-md">
                <h1 className="text-2xl font-black text-navy">{t(chunkError ? 'error.updated_title' : 'error.title')}</h1>
                <p className="mt-3 text-sm leading-6 text-muted">{t(chunkError ? 'error.updated_body' : 'error.body')}</p>
                <div className="mt-6 flex flex-wrap justify-center gap-3">
                    <Button onClick={() => window.location.reload()}>{t('error.reload')}</Button>
                    <Button as="a" href="/" variant="ghost">{t('notfound.home')}</Button>
                </div>
            </div>
        </div>
    );
}
