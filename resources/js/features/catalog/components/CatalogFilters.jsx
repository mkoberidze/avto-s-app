import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useI18n } from '../../../lib/i18n.js';
import Button from '../../../ui/Button.jsx';
import Switch from '../../../ui/Switch.jsx';
import CategoryTree from './CategoryTree.jsx';
import { categoryPath } from '../paths.js';

const BRANDS_COLLAPSED = 12;

/**
 * Catalog filters. `filters` comes from the URL; `onChange(patch)` writes a
 * patch back to the URL (see CatalogPage).
 */
export default function CatalogFilters({ categories, categoryId, brands, filters, onChange, showSearch = true }) {
    const t = useI18n();
    const navigate = useNavigate();
    const [showAllBrands, setShowAllBrands] = useState(false);
    const [min, setMin] = useState(filters.minPrice);
    const [max, setMax] = useState(filters.maxPrice);
    const [query, setQuery] = useState(filters.q);
    const visibleBrands = showAllBrands ? brands : brands.slice(0, BRANDS_COLLAPSED);

    useEffect(() => { setMin(filters.minPrice); setMax(filters.maxPrice); }, [filters.minPrice, filters.maxPrice]);
    useEffect(() => { setQuery(filters.q); }, [filters.q]);

    function toggleBrand(name) {
        const selected = filters.brands;
        onChange({ brand: selected.includes(name) ? selected.filter((b) => b !== name) : [...selected, name] });
    }

    return (
        <div className="space-y-7">
            {showSearch ? (
                <form role="search" onSubmit={(e) => { e.preventDefault(); onChange({ q: query.trim() }); }}>
                    <label className="filter-title block" htmlFor="catalog-q">{t('nav.search')}</label>
                    <input id="catalog-q" value={query} onChange={(e) => setQuery(e.target.value)} className="filter-input" />
                </form>
            ) : null}

            <div>
                <h3 className="filter-title">{t('catalog.categories')}</h3>
                <CategoryTree
                    key={categories.length}
                    categories={categories}
                    activeId={categoryId}
                    onSelect={(id) => {
                        const selected = id ? categories.find((c) => String(c.id) === String(id)) : null;
                        navigate(selected ? categoryPath(selected) : (id ? `/products/category/${id}` : '/products'));
                    }}
                />
            </div>

            {brands.length ? (
            <fieldset>
                <legend className="filter-title">{t('catalog.brands')}</legend>
                <div className="space-y-2.5">
                    {visibleBrands.map((brand) => (
                        <label key={brand.name} className="flex cursor-pointer items-center gap-3 text-sm text-muted">
                            <input
                                type="checkbox"
                                className="size-4 accent-accent"
                                checked={filters.brands.includes(brand.name)}
                                onChange={() => toggleBrand(brand.name)}
                            />
                            <span className="min-w-0 break-words">{brand.name}</span>
                            <span className="ml-auto text-xs text-muted">{brand.count}</span>
                        </label>
                    ))}
                </div>
                {brands.length > BRANDS_COLLAPSED ? (
                    <button type="button" className="mt-2 text-xs font-bold text-accent" onClick={() => setShowAllBrands((v) => !v)}>
                        {showAllBrands ? t('catalog.show_less') : t('catalog.show_more')}
                    </button>
                ) : null}
            </fieldset>
            ) : null}

            <form onSubmit={(e) => { e.preventDefault(); onChange({ min_price: min, max_price: max }); }}>
                <h3 className="filter-title">{t('catalog.price')}</h3>
                <div className="flex gap-2">
                    <input aria-label={t('catalog.min')} value={min} onChange={(e) => setMin(e.target.value)} inputMode="numeric" className="filter-input" placeholder={t('catalog.min')} />
                    <input aria-label={t('catalog.max')} value={max} onChange={(e) => setMax(e.target.value)} inputMode="numeric" className="filter-input" placeholder={t('catalog.max')} />
                </div>
                <Button type="submit" variant="ghost" className="mt-3 w-full">{t('catalog.apply')}</Button>
            </form>

            <div className="flex items-center justify-between gap-4 text-sm font-semibold text-navy">
                <span>{t('catalog.in_stock')}</span>
                <Switch checked={filters.inStock} label={t('catalog.in_stock')} onChange={(on) => onChange({ in_stock: on ? '1' : '' })} />
            </div>
        </div>
    );
}
