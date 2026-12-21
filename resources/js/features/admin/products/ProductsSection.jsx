import { useState } from 'react';
import { Pencil, RefreshCw, Search } from 'lucide-react';
import { getAdminCategories, getAdminProducts, syncAdminCatalog, updateAdminProduct } from '../../../api/admin.js';
import { getBrands } from '../../../api/catalog.js';
import { errorBody } from '../../../api/http.js';
import { useAsync } from '../../../hooks/useAsync.js';
import { useFlash } from '../../../hooks/useFlash.js';
import { formatMoney } from '../../../lib/money.js';
import { useI18n } from '../../../lib/i18n.js';
import Badge from '../../../ui/Badge.jsx';
import Button from '../../../ui/Button.jsx';
import ErrorState from '../../../ui/ErrorState.jsx';
import Pagination from '../../../ui/Pagination.jsx';
import { SkeletonList } from '../../../ui/Skeleton.jsx';
import StockBadge from '../../catalog/components/StockBadge.jsx';
import AdminPageHeader from '../components/AdminPageHeader.jsx';
import Flash from '../components/Flash.jsx';
import ProductEditor from './ProductEditor.jsx';

const PER_PAGE = 25;
const INITIAL_FILTERS = { q: '', status: 'all', featured: false, category_id: '', brand: '', sort: 'newest' };
const COLUMNS = ['admin.product_name', 'admin.sku', 'catalog.brands', 'stock.in', 'catalog.price', 'admin.status', 'admin.actions'];
const asList = (rows) => (Array.isArray(rows) ? rows : []);

/** Admin list row fields that a product update can change. */
function listFields(detail) {
    const { id, product_code, name_ka, brand, category_id, price, in_stock, stock_level, in_feed, is_hidden, is_featured, image } = detail;
    return { id, product_code, name_ka, brand, category_id, price, in_stock, stock_level, in_feed, is_hidden, is_featured, image };
}

export default function ProductsSection() {
    const t = useI18n();
    const [filters, setFilters] = useState(INITIAL_FILTERS);
    const [draftQ, setDraftQ] = useState('');
    const [page, setPage] = useState(1);
    const [syncing, setSyncing] = useState(false);
    const [editingId, setEditingId] = useState(null);
    const { message, flash } = useFlash();

    const categories = useAsync(({ signal }) => getAdminCategories({ signal }).then(asList), [], { initialData: [] });
    const brands = useAsync(({ signal }) => getBrands({ signal }).then(asList), [], { initialData: [] });
    const list = useAsync(({ signal }) => {
        const params = { page, per_page: PER_PAGE, sort: filters.sort, status: filters.status };
        if (filters.q) params.q = filters.q;
        if (filters.featured) params.featured = 1;
        if (filters.category_id) params.category_id = filters.category_id;
        if (filters.brand) params.brand = filters.brand;
        return getAdminProducts(params, { signal });
    }, [filters, page]);

    const items = list.data?.products || [];
    const total = list.data?.total || 0;
    const pages = Math.max(1, Math.ceil(total / PER_PAGE));

    function setFilter(key, value) {
        setFilters((current) => ({ ...current, [key]: value }));
        setPage(1);
    }

    function patchRow(id, patch) {
        list.setData((current) => current && ({
            ...current,
            products: current.products.map((row) => (row.id === id ? { ...row, ...patch } : row)),
        }));
    }

    /** Optimistic flag toggle; rolled back when the request fails. */
    async function toggle(product, field) {
        const nextValue = !product[field];
        patchRow(product.id, { [field]: nextValue });
        try {
            patchRow(product.id, listFields(await updateAdminProduct(product.id, { [field]: nextValue })));
        } catch {
            patchRow(product.id, { [field]: product[field] });
            flash(t('admin.failed'));
        }
    }

    async function syncCatalog() {
        if (!window.confirm(t('admin.sync_confirm'))) return;
        setSyncing(true);
        try {
            const result = await syncAdminCatalog();
            flash(`${t('admin.sync_complete')}\n${result.output}`, 'info');
            categories.reload();
            brands.reload();
            list.reload();
        } catch (error) {
            const output = errorBody(error).output;
            flash(output ? `${t('admin.sync_failed')}\n${output}` : t('admin.sync_failed'));
        } finally {
            setSyncing(false);
        }
    }

    const selectClass = 'h-11 rounded-lg border border-line bg-white px-3 text-sm';

    return (
        <div>
            <Flash message={message} />
            <AdminPageHeader
                kicker={t('admin.inventory')}
                title={t('admin.products')}
                text={t('admin.inventory_text')}
                actions={(
                    <Button onClick={syncCatalog} disabled={syncing}>
                        <RefreshCw size={16} aria-hidden="true" className={syncing ? 'animate-spin' : ''} />
                        {syncing ? t('admin.syncing') : t('admin.sync_now')}
                    </Button>
                )}
            />
            <div className="mt-7 overflow-hidden rounded-2xl border border-line bg-white">
                <form
                    role="search"
                    onSubmit={(e) => { e.preventDefault(); setFilter('q', draftQ.trim()); }}
                    className="flex flex-wrap items-center gap-3 border-b border-line p-4"
                >
                    <label className="relative min-w-0 flex-1 sm:max-w-sm">
                        <span className="sr-only">{t('admin.search')}</span>
                        <Search className="absolute left-3 top-3 text-muted" size={17} aria-hidden="true" />
                        <input value={draftQ} onChange={(e) => setDraftQ(e.target.value)} placeholder={t('admin.search')} className="h-11 w-full rounded-lg border border-line bg-surface pl-10 pr-3 text-sm outline-none focus:border-accent" />
                    </label>
                    <select aria-label={t('admin.status')} value={filters.status} onChange={(e) => setFilter('status', e.target.value)} className={`${selectClass} font-semibold text-navy`}>
                        <option value="all">{t('admin.status_all')}</option>
                        <option value="visible">{t('admin.visible')}</option>
                        <option value="hidden">{t('admin.hidden')}</option>
                        <option value="gone">{t('admin.gone')}</option>
                    </select>
                    <select aria-label={t('catalog.categories')} value={filters.category_id} onChange={(e) => setFilter('category_id', e.target.value)} className={`${selectClass} max-w-48`}>
                        <option value="">{t('catalog.categories')}</option>
                        {categories.data.map((cat) => <option key={cat.id} value={cat.id}>{cat.name_ka}</option>)}
                    </select>
                    <select aria-label={t('catalog.brands')} value={filters.brand} onChange={(e) => setFilter('brand', e.target.value)} className={`${selectClass} max-w-40`}>
                        <option value="">{t('catalog.brands')}</option>
                        {brands.data.map((row) => <option key={row.name} value={row.name}>{row.name}</option>)}
                    </select>
                    <label className="flex items-center gap-2 text-sm font-semibold text-navy">
                        <input type="checkbox" checked={filters.featured} onChange={(e) => setFilter('featured', e.target.checked)} className="size-4 accent-accent" />
                        {t('admin.featured')}
                    </label>
                    <select aria-label={t('catalog.sort')} value={filters.sort} onChange={(e) => setFilter('sort', e.target.value)} className={selectClass}>
                        {['newest', 'name', 'priceAsc', 'priceDesc'].map((sort) => <option key={sort} value={sort}>{t(`catalog.sort.${sort}`)}</option>)}
                    </select>
                    <span className="ml-auto text-sm text-muted">{t('admin.products_count', { n: total })}</span>
                </form>
                {list.error ? (
                    <ErrorState onRetry={list.reload} />
                ) : list.loading ? (
                    <div className="p-5"><SkeletonList count={6} /></div>
                ) : items.length === 0 ? (
                    <p className="p-10 text-center text-sm text-muted">{t('admin.empty')}</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-4xl text-left text-sm">
                            <thead className="bg-surface text-xs uppercase tracking-wider text-muted">
                                <tr>
                                    {COLUMNS.map((key, i) => (
                                        <th key={key} scope="col" className={`px-5 py-3 font-semibold ${i === COLUMNS.length - 1 ? 'text-right' : ''}`}>{t(key)}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {items.map((product) => (
                                    <tr key={product.id} className="hover:bg-surface/60">
                                        <td className="px-5 py-4">
                                            <div className="flex items-center gap-3">
                                                {product.image ? <img src={product.image} alt="" className="size-12 rounded-lg bg-surface object-cover" /> : <span className="size-12 rounded-lg bg-surface" />}
                                                <p className="line-clamp-2 max-w-sm font-bold text-navy">{product.name_ka}</p>
                                            </div>
                                        </td>
                                        <td className="px-5 py-4 font-semibold text-muted">{product.product_code}</td>
                                        <td className="px-5 py-4 text-muted">{product.brand}</td>
                                        <td className="px-5 py-4"><StockBadge product={product} /></td>
                                        <td className="whitespace-nowrap px-5 py-4 font-bold">{formatMoney(product.price)}</td>
                                        <td className="px-5 py-4">
                                            <div className="flex flex-wrap gap-1">
                                                {product.is_hidden ? <Badge className="bg-slate-100 text-slate-700">{t('admin.hidden')}</Badge> : null}
                                                {!product.in_feed ? <Badge className="bg-red-50 text-red-700">{t('admin.gone')}</Badge> : null}
                                                {product.is_featured ? <Badge className="bg-amber-50 text-amber-700">{t('admin.featured')}</Badge> : null}
                                            </div>
                                        </td>
                                        <td className="px-5 py-4">
                                            <div className="flex justify-end gap-1">
                                                <button type="button" onClick={() => toggle(product, 'is_hidden')} className="rounded-lg px-2 py-1 text-xs font-bold text-muted hover:bg-surface">{product.is_hidden ? t('admin.show') : t('admin.hide')}</button>
                                                <button type="button" onClick={() => toggle(product, 'is_featured')} className="rounded-lg px-2 py-1 text-xs font-bold text-muted hover:bg-surface">{product.is_featured ? t('admin.unfeature') : t('admin.feature')}</button>
                                                <button type="button" onClick={() => setEditingId(product.id)} aria-label={`${t('admin.edit')}: ${product.name_ka}`} className="grid size-9 place-items-center rounded-lg text-muted hover:bg-blue-50 hover:text-blue-700"><Pencil size={16} /></button>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {!list.loading ? <Pagination page={page} pages={pages} onChange={setPage} /> : null}
            </div>
            {editingId ? (
                <ProductEditor
                    id={editingId}
                    onClose={() => setEditingId(null)}
                    onSaved={() => { setEditingId(null); list.reload(); }}
                    onFail={() => flash(t('admin.failed'))}
                />
            ) : null}
        </div>
    );
}
