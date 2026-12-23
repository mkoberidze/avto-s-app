import { createContext, useContext, useMemo } from 'react';
import { getCategories, getSettings } from '../../api/catalog.js';
import { useAsync } from '../../hooks/useAsync.js';
import { useI18n } from '../../lib/i18n.js';

const StorefrontDataContext = createContext(null);
const NO_SETTINGS = { logo_url: '' };
const NO_CATEGORIES = [];

/** Public settings and the category tree, loaded once for the whole storefront. */
export function StorefrontDataProvider({ children }) {
    const t = useI18n();
    const settings = useAsync(({ signal }) => getSettings({ signal }), [], { initialData: NO_SETTINGS });
    const categories = useAsync(
        ({ signal }) => getCategories({ signal }).then((rows) => (Array.isArray(rows) ? rows : [])),
        [],
        { initialData: NO_CATEGORIES }
    );

    const value = useMemo(() => {
        const data = settings.data || NO_SETTINGS;
        return {
            settings: data,
            categories: categories.data || NO_CATEGORIES,
            // False until the category list has loaded (or failed), so pages can tell "unknown" from "not yet loaded".
            categoriesLoaded: !categories.loading,
            contact: {
                phone: data.phone || t('contact.phone'),
                email: data.contact_email || t('contact.email'),
                address: data.address || t('contact.address'),
            },
        };
    }, [settings.data, categories.data, categories.loading, t]);

    return <StorefrontDataContext.Provider value={value}>{children}</StorefrontDataContext.Provider>;
}

export function useStorefrontData() {
    const ctx = useContext(StorefrontDataContext);
    if (!ctx) throw new Error('useStorefrontData must be used within StorefrontDataProvider');
    return ctx;
}
