import { useEffect, useMemo, useRef, useState } from 'react';
import { useLocation, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { Filter, Search, SlidersHorizontal } from 'lucide-react';
import { getBrands, getProducts } from '../../api/catalog.js';
import { isAbort } from '../../api/http.js';
import { useAsync } from '../../hooks/useAsync.js';
import { usePageMeta } from '../../hooks/usePageTitle.js';
import { useI18n } from '../../lib/i18n.js';
import { categoryIntro, ignoredBrands } from '../../lib/seoData.js';
import Button from '../../ui/Button.jsx';
import Drawer from '../../ui/Drawer.jsx';
import EmptyState from '../../ui/EmptyState.jsx';
import NotFoundPage from '../storefront/pages/NotFoundPage.jsx';
import { useStorefrontData } from '../storefront/StorefrontDataContext.jsx';
import CatalogFilters from './components/CatalogFilters.jsx';
import { brandSlug, categoryPath, idFromParam } from './paths.js';
import ProductCard from './components/ProductCard.jsx';
import { ProductGridSkeleton } from './components/ProductSkeleton.jsx';

const PER_PAGE = 24;
const SORTS = ['newest', 'priceAsc', 'priceDesc', 'name'];
/** Search, filter and sort parameters: such a listing is not indexed (as on the server). */
const FILTER_PARAMS = ['q', 'sort', 'brand', 'min_price', 'max_price', 'in_stock'];

/** Filters as stored in the URL query string. */
function filtersFromParams(params) {
    return {
        q: params.get('q') || '',
        sort: params.get('sort') || 'newest',
        minPrice: params.get('min_price') || '',
        maxPrice: params.get('max_price') || '',
        inStock: params.get('in_stock') === '1' || params.get('in_stock') === 'true',
        brands: params.getAll('brand'),
    };
}

/** `fixedBrands`: the brand page's brand names, which replace the brand filter. */
function productQuery(filters, categoryId, page, fixedBrands = []) {
    const query = { page, per_page: PER_PAGE, sort: filters.sort };
    if (categoryId) query.category_id = categoryId;
    if (filters.q) query.q = filters.q;
    if (filters.minPrice) query.min_price = filters.minPrice;
    if (filters.maxPrice) query.max_price = filters.maxPrice;
    if (filters.inStock) query.in_stock = true;
    if (fixedBrands.length) query.brand = fixedBrands;
    else if (filters.brands.length) query.brand = filters.brands;
    return query;
}

export default function CatalogPage() {
    const t = useI18n();
    // The param is "12" or "12-slug"; the id is the key. A brand page
    // (/brands/:brand) is the catalog with its brand fixed.
    const { id: categoryParam, brand: brandParam } = useParams();
    const categoryId = categoryParam === undefined ? undefined : idFromParam(categoryParam);
    const [params, setParams] = useSearchParams();
    const { categories, categoriesLoaded } = useStorefrontData();
    const category = categoryId ? categories.find((c) => String(c.id) === categoryId) : null;
    // Only visible, non-empty categories are listed; anything else is a 404 (as on the server).
    const unknownCategory = categoryParam !== undefined && (!categoryId || (categoriesLoaded && !category));
    const [filtersOpen, setFiltersOpen] = useState(false);
    const [loadingMore, setLoadingMore] = useState(false);
    const [mobileQuery, setMobileQuery] = useState(params.get('q') || '');

    const urlQuery = params.get('q') || '';
    useEffect(() => { setMobileQuery(urlQuery); }, [urlQuery]);

    const queryString = params.toString();
    // eslint-disable-next-line react-hooks/exhaustive-deps -- derived from the query string only
    const filters = useMemo(() => filtersFromParams(params), [queryString]);

    const brands = useAsync(({ signal }) => getBrands({ signal }).then((rows) => (Array.isArray(rows) ? rows : [])), [], { initialData: [] });
    // Feed names with the same slug ("HIKVISION", "Hikvision") share one page, as on the server.
    const brandNames = useMemo(
        () => (brandParam ? (brands.data || []).filter((b) => brandSlug(b.name, ignoredBrands()) === brandParam).map((b) => b.name) : []),
        [brandParam, brands.data]
    );
    const brandKey = brandNames.join('|');
    const brandName = brandNames[0];
    const unknownBrand = brandParam !== undefined && !brands.loading && !brandName;
    const result = useAsync(
        ({ signal }) => getProducts(productQuery(filters, categoryId, 1, brandNames), { signal })
            .then((data) => ({ products: data.products || [], total: data.total || 0, page: 1 })),
        // eslint-disable-next-line react-hooks/exhaustive-deps -- brandNames is keyed by brandKey
        [filters, categoryId, brandKey],
        { enabled: brandParam === undefined || Boolean(brandName) }
    );
    const loadMoreRef = useRef(null);

    // A new result set (or leaving the page) invalidates any "load more" still in flight.
    useEffect(() => {
        setLoadingMore(false);
        return () => loadMoreRef.current?.abort();
    }, [filters, categoryId, brandKey]);

    const products = result.data?.products || [];
    const total = result.data?.total || 0;

    const filtered = FILTER_PARAMS.some((key) => params.getAll(key).some(Boolean));
    const brandIntro = brandName && result.data ? `${brandName} SENTRA-ზე: ${total} პროდუქტი. ფასები ლარში, მიწოდება საქართველოში.` : '';
    usePageMeta({
        title: brandParam !== undefined ? (brandName && result.data ? `${brandName} — პროდუქცია და ფასები` : null)
            : categoryParam === undefined ? t('catalog.title') : category?.name,
        description: brandParam !== undefined ? brandIntro : category ? categoryIntro(category.id) : '',
        image: products[0]?.images?.[0],
        indexable: !filtered,
    });

    // Old or mistyped slugs move to the canonical URL (the server answers 301 for them).
    const navigate = useNavigate();
    const { pathname, search } = useLocation();
    const canonical = category ? categoryPath(category) : null;
    useEffect(() => {
        if (canonical && pathname !== canonical) navigate(`${canonical}${search}`, { replace: true });
    }, [canonical, pathname, search, navigate]);

    function updateFilters(patch) {
        const next = new URLSearchParams(params);
        Object.entries(patch).forEach(([key, value]) => {
            next.delete(key);
            if (Array.isArray(value)) value.filter(Boolean).forEach((v) => next.append(key, v));
            else if (value !== '' && value !== false && value != null) next.set(key, String(value));
        });
        setParams(next, { replace: true });
    }

    async function loadMore() {
        const nextPage = (result.data?.page || 1) + 1;
        loadMoreRef.current?.abort();
        const controller = new AbortController();
        loadMoreRef.current = controller;
        setLoadingMore(true);
        try {
            const data = await getProducts(productQuery(filters, categoryId, nextPage, brandNames), { signal: controller.signal });
            if (controller.signal.aborted) return;
            result.setData((current) => ({
                products: [...(current?.products || []), ...(data.products || [])],
                total: data.total || 0,
                page: nextPage,
            }));
        } catch (error) {
            if (isAbort(error)) return;
            // The button stays so the customer can try again.
        } finally {
            if (loadMoreRef.current === controller) setLoadingMore(false);
        }
    }

    if (unknownCategory || unknownBrand) return <NotFoundPage />;

    // A brand page has no brand filter: its brand is the page.
    const filterProps = { categories, categoryId, brands: brandParam !== undefined ? [] : brands.data || [], filters, onChange: updateFilters };
    const intro = brandParam !== undefined ? brandIntro : category ? categoryIntro(category.id) : '';
    const loading = result.loading || (brandParam !== undefined && brands.loading);

    return (
        <div className="container-shell py-8 sm:py-12">
            <div className="mb-8">
                <p className="section-kicker">{brandParam !== undefined ? t('nav.brands') : t('nav.catalog')}</p>
                <h1 className="section-title">{brandParam !== undefined ? brandName || '' : category?.name || t('catalog.title')}</h1>
                <p className="mt-3 max-w-2xl text-sm leading-6 text-muted">{intro || t('catalog.lead')}</p>
            </div>
            <form role="search" onSubmit={(e) => { e.preventDefault(); updateFilters({ q: mobileQuery.trim() }); }} className="mb-5 flex lg:hidden">
                <input
                    aria-label={t('nav.search')}
                    value={mobileQuery}
                    onChange={(e) => setMobileQuery(e.target.value)}
                    placeholder={t('nav.search_placeholder')}
                    className="h-12 min-w-0 flex-1 rounded-l-lg border border-line px-4 text-sm outline-none"
                />
                <button type="submit" aria-label={t('nav.search')} className="grid w-12 place-items-center rounded-r-lg bg-navy text-white">
                    <Search size={18} />
                </button>
            </form>
            <div className="flex gap-8">
                <aside className="hidden w-60 shrink-0 lg:block">
                    <div className="sticky top-40 rounded-xl border border-line bg-white p-5">
                        <div className="mb-6 flex items-center gap-2 border-b border-line pb-4 font-bold text-navy">
                            <SlidersHorizontal size={18} aria-hidden="true" />
                            {t('catalog.filters')}
                        </div>
                        <CatalogFilters {...filterProps} />
                    </div>
                </aside>
                <div className="min-w-0 flex-1">
                    <div className="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line bg-surface p-3">
                        <div className="flex items-center gap-3">
                            <Button variant="ghost" onClick={() => setFiltersOpen(true)} className="lg:hidden" aria-haspopup="dialog">
                                <Filter size={17} aria-hidden="true" />
                                {t('catalog.filters')}
                            </Button>
                            <span className="text-sm text-muted" aria-live="polite">
                                <strong className="text-navy">{total}</strong> {t('catalog.results')}
                            </span>
                        </div>
                        <label className="flex items-center gap-2 text-sm text-muted">
                            <span className="hidden sm:inline">{t('catalog.sort')}:</span>
                            <select
                                value={filters.sort}
                                onChange={(e) => updateFilters({ sort: e.target.value })}
                                aria-label={t('catalog.sort')}
                                className="h-10 rounded-lg border border-line bg-white px-3 text-sm font-semibold text-navy outline-none"
                            >
                                {SORTS.map((sort) => <option key={sort} value={sort}>{t(`catalog.sort.${sort}`)}</option>)}
                            </select>
                        </label>
                    </div>
                    {result.error ? (
                        <EmptyState title={t('catalog.error')} action={<Button onClick={result.reload}>{t('catalog.retry')}</Button>} />
                    ) : loading ? (
                        <div className="grid grid-cols-2 gap-3 sm:gap-5 xl:grid-cols-3">
                            <ProductGridSkeleton count={6} />
                        </div>
                    ) : products.length ? (
                        <>
                            <div className="grid grid-cols-2 gap-3 sm:gap-5 xl:grid-cols-3">
                                {products.map((product) => <ProductCard key={product.id} product={product} />)}
                            </div>
                            {products.length < total ? (
                                <div className="mt-8 text-center">
                                    <Button variant="ghost" onClick={loadMore} disabled={loadingMore}>{t('catalog.load_more')}</Button>
                                </div>
                            ) : null}
                        </>
                    ) : (
                        <EmptyState title={t('catalog.empty')} />
                    )}
                </div>
            </div>
            <Drawer
                open={filtersOpen}
                onClose={() => setFiltersOpen(false)}
                title={t('catalog.filters')}
                side="left"
                width="w-[88%] max-w-sm"
                bodyClassName="p-6"
                footer={<Button onClick={() => setFiltersOpen(false)} className="w-full">{t('catalog.apply')}</Button>}
            >
                <CatalogFilters {...filterProps} showSearch={false} />
            </Drawer>
        </div>
    );
}
