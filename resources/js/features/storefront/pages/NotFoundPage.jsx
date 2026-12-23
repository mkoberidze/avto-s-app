import { Link } from 'react-router-dom';
import { useNoIndex } from '../../../hooks/useNoIndex.js';
import { useI18n } from '../../../lib/i18n.js';
import Button from '../../../ui/Button.jsx';
import { usePageTitle } from '../../../hooks/usePageTitle.js';

/**
 * "Page not found" (404). Used for unknown routes, missing products/orders and
 * promo links that do not exist. Search engines are told not to index it.
 */
export default function NotFoundPage({ title, body, actionTo = '/', actionLabel, secondaryTo = '/products', secondaryLabel }) {
    const t = useI18n();
    usePageTitle(title || t('notfound.title'), { indexable: false });
    useNoIndex();
    return (
        <div className="container-shell grid min-h-[30rem] place-items-center py-12 text-center">
            <div className="max-w-lg">
                <p aria-hidden="true" className="text-7xl font-black text-navy/10">404</p>
                <h1 className="mt-3 text-2xl font-black text-navy">{title || t('notfound.title')}</h1>
                <p className="mt-3 text-sm leading-6 text-muted">{body || t('notfound.body')}</p>
                <div className="mt-6 flex flex-wrap justify-center gap-3">
                    <Button as={Link} to={actionTo}>{actionLabel || t('notfound.home')}</Button>
                    {secondaryTo ? (
                        <Button as={Link} to={secondaryTo} variant="ghost">{secondaryLabel || t('notfound.catalog')}</Button>
                    ) : null}
                </div>
            </div>
        </div>
    );
}
