import { useEffect, useMemo, useState } from 'react';
import { Link, useLocation, useNavigate, useParams } from 'react-router-dom';
import { ChevronRight, ShoppingCart } from 'lucide-react';
import { getProduct, getProducts } from '../../api/catalog.js';
import { errorStatus } from '../../api/http.js';
import { useAsync } from '../../hooks/useAsync.js';
import { usePageMeta } from '../../hooks/usePageTitle.js';
import { useI18n } from '../../lib/i18n.js';
import { ignoredBrands } from '../../lib/seoData.js';
import Button from '../../ui/Button.jsx';
import EmptyState from '../../ui/EmptyState.jsx';
import QuantityStepper from '../../ui/QuantityStepper.jsx';
import Skeleton from '../../ui/Skeleton.jsx';
import { useCart } from '../cart/CartContext.jsx';
import { clampQuantity } from '../cart/cartStorage.js';
import NotFoundPage from '../storefront/pages/NotFoundPage.jsx';
import { useStorefrontData } from '../storefront/StorefrontDataContext.jsx';
import { categoryChain } from './categories.js';
import { brandPath, brandSlug, categoryPath, idFromParam, productPath } from './paths.js';
import ProductCard from './components/ProductCard.jsx';
import ProductGallery from './components/ProductGallery.jsx';
import ProductPrice from './components/ProductPrice.jsx';
import ProductSkeleton from './components/ProductSkeleton.jsx';
import StockBadge from './components/StockBadge.jsx';
import { displayName, isPurchasable } from './product.js';

const RELATED_COUNT = 4;
const TABS = [['description', 'product.description'], ['specifications', 'product.specs']];

function ProductPageSkeleton() {
    return (
        <div className="container-shell py-12">
            <div className="grid gap-8 md:grid-cols-2">
                <ProductSkeleton />
                <div className="space-y-5 pt-10">
                    <Skeleton className="h-7" />
                    <Skeleton className="h-7 w-2/3" />
                    <Skeleton className="h-20" />
                </div>
            </div>
        </div>
    );
}

function addButtonLabel(product, t) {
    if (isPurchasable(product)) return t('product.add_to_cart');
    return product.in_stock ? t('product.price_on_request') : t('product.out_of_stock');
}

/** Head tags and Product JSON-LD, the same fields the server renders (App\Services\Seo). */
/** The brand when the product name does not already say it (as in the server title). */
function brandSuffix(name, brand) {
    if (!brand || !brandSlug(brand, ignoredBrands())) return '';
    return name.toLowerCase().includes(brand.toLowerCase()) ? '' : brand;
}

function productMeta(product) {
    if (!product) return { title: null };
    const url = `${window.location.origin}${productPath(product)}`;
    const name = displayName(product.name);
    const brand = brandSuffix(name, product.brand);
    const price = product.price_on_request ? null : Number(product.price).toFixed(2);
    const priceText = price ? `ფასი ${price} ₾` : 'ფასი მოთხოვნით';
    const line = `${name}${brand ? `, ${brand}` : ''}. კოდი ${product.product_code}. ${priceText}, ${product.in_stock ? 'მარაგშია.' : 'არ არის მარაგში.'}`;
    const text = `${line} ${product.short_description || 'შეკვეთა SENTRA-ზე, მიწოდება საქართველოში.'}`.replace(/\s+/g, ' ').trim();
    const description = text.length > 160 ? `${text.slice(0, 159)}…` : text;
    const schema = {
        '@context': 'https://schema.org',
        '@type': 'Product',
        name,
        url,
        sku: product.product_code || undefined,
        image: product.images || [],
        description: product.short_description || undefined,
        brand: product.brand && brandSlug(product.brand, ignoredBrands()) ? { '@type': 'Brand', name: product.brand } : undefined,
        offers: price ? {
            '@type': 'Offer',
            url,
            priceCurrency: 'GEL',
            price,
            availability: product.in_stock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            itemCondition: 'https://schema.org/NewCondition',
        } : undefined,
    };
    return { title: brand ? `${name} | ${brand}` : name, description, image: product.images?.[0], type: 'product', jsonLd: [schema] };
}

export default function ProductPage() {
    const t = useI18n();
    // The param is "123" or "123-slug"; the id is the key.
    const id = idFromParam(useParams().id);
    if (!id) return <NotFoundPage title={t('product.not_found')} actionTo="/products" actionLabel={t('product.back_catalog')} secondaryTo={null} />;
    // A new product id remounts the details, so quantity and tab start fresh.
    return <ProductDetails key={id} id={id} />;
}

function ProductDetails({ id }) {
    const t = useI18n();
    const { addItem } = useCart();
    const { categories } = useStorefrontData();
    const [qty, setQty] = useState(1);
    const [tab, setTab] = useState('description');

    const productRequest = useAsync(({ signal }) => getProduct(id, { signal }), [id]);
    const product = productRequest.data;
    const categoryId = product?.category_id;
    const related = useAsync(
        ({ signal }) => (categoryId
            ? getProducts({ category_id: categoryId, per_page: RELATED_COUNT + 1, sort: 'newest' }, { signal })
                .then((list) => (list.products || []).filter((item) => String(item.id) !== String(id)).slice(0, RELATED_COUNT))
            : []),
        [categoryId, id],
        { initialData: [] }
    );

    const crumbs = useMemo(() => (product ? categoryChain(categories, product.category_id) : []), [categories, product]);

    usePageMeta(productMeta(product));

    // Old or mistyped slugs move to the canonical URL (the server answers 301 for them).
    const navigate = useNavigate();
    const { pathname, search } = useLocation();
    const canonical = product ? productPath(product) : null;
    useEffect(() => {
        if (canonical && pathname !== canonical) navigate(`${canonical}${search}`, { replace: true });
    }, [canonical, pathname, search, navigate]);

    if (productRequest.error) {
        if (errorStatus(productRequest.error) === 404) {
            return <NotFoundPage title={t('product.not_found')} actionTo="/products" actionLabel={t('product.back_catalog')} secondaryTo={null} />;
        }
        return (
            <div className="container-shell py-16">
                <EmptyState title={t('catalog.error')} action={<Button onClick={productRequest.reload}>{t('catalog.retry')}</Button>} />
            </div>
        );
    }

    if (productRequest.loading || !product) return <ProductPageSkeleton />;

    const images = product.images || [];
    const name = displayName(product.name);
    const productBrandSlug = brandSlug(product.brand, ignoredBrands());
    const category = crumbs[crumbs.length - 1];
    const features = product.features && typeof product.features === 'object' ? Object.entries(product.features) : [];
    const purchasable = isPurchasable(product);

    return (
        <div className="container-shell py-7 sm:py-10">
            <nav aria-label={t('nav.catalog')} className="mb-7 flex items-center gap-2 text-xs text-muted">
                <Link to="/">{t('nav.home')}</Link>
                <ChevronRight size={13} aria-hidden="true" />
                <Link to="/products">{t('nav.catalog')}</Link>
                {crumbs.map((crumb) => (
                    <span key={crumb.id} className="flex min-w-0 items-center gap-2">
                        <ChevronRight size={13} aria-hidden="true" />
                        <Link to={categoryPath(crumb)} className="max-w-[10rem] truncate">{crumb.name}</Link>
                    </span>
                ))}
                <ChevronRight size={13} aria-hidden="true" />
                <span aria-current="page" className="truncate text-navy">{name}</span>
            </nav>
            <div className="grid gap-8 lg:grid-cols-2 lg:gap-14">
                <ProductGallery images={images} name={name} />
                <div className="py-2">
                    {productBrandSlug ? (
                        <Link to={brandPath(productBrandSlug)} className="text-xs font-bold uppercase tracking-wider text-accent hover:underline">{product.brand}</Link>
                    ) : product.brand ? <span className="text-xs font-bold uppercase tracking-wider text-accent">{product.brand}</span> : null}
                    <h1 className="mt-3 break-words text-3xl font-black leading-tight text-navy sm:text-4xl">{name}</h1>
                    <div className="mt-4 flex flex-wrap items-center gap-4 text-sm text-muted">
                        <span>{t('product.code')}: <strong className="text-navy">{product.product_code}</strong></span>
                        {category ? <Link to={categoryPath(category)} className="hover:text-accent">{category.name}</Link> : null}
                        <StockBadge product={product} />
                    </div>
                    <div className="my-7 border-y border-line py-6">
                        <ProductPrice product={product} size="large" />
                    </div>
                    <p className="mb-3 block text-sm font-bold text-navy">{t('product.qty')}</p>
                    <div className="flex flex-wrap gap-3">
                        <QuantityStepper value={qty} onChange={(value) => setQty(clampQuantity(value))} disabled={!purchasable} />
                        <Button disabled={!purchasable} onClick={() => addItem(product, qty)} className="flex-1 sm:flex-none">
                            <ShoppingCart size={18} aria-hidden="true" />
                            {addButtonLabel(product, t)}
                        </Button>
                    </div>
                </div>
            </div>
            <section className="mt-14">
                <div role="tablist" className="flex overflow-x-auto border-b border-line">
                    {TABS.map(([key, label]) => (
                        <button
                            key={key}
                            type="button"
                            role="tab"
                            aria-selected={tab === key}
                            onClick={() => setTab(key)}
                            className={`shrink-0 border-b-2 px-5 py-4 text-sm font-bold transition ${tab === key ? 'border-accent text-accent' : 'border-transparent text-muted hover:text-navy'}`}
                        >
                            {t(label)}
                        </button>
                    ))}
                </div>
                <div role="tabpanel" className="min-h-48 py-8">
                    {tab === 'description' ? (
                        product.description
                            // The description HTML is purified on the server.
                            // eslint-disable-next-line react/no-danger
                            ? <div className="product-html max-w-3xl leading-8 text-muted" dangerouslySetInnerHTML={{ __html: product.description }} />
                            : <p className="max-w-3xl leading-8 text-muted">—</p>
                    ) : (
                        <dl className="max-w-3xl overflow-hidden rounded-xl border border-line">
                            {features.length ? features.map(([key, value], i) => (
                                <div key={key} className={`grid grid-cols-2 gap-4 px-5 py-4 text-sm ${i % 2 ? 'bg-surface' : 'bg-white'}`}>
                                    <dt className="text-muted">{key}</dt>
                                    <dd className="break-words font-bold text-navy">{String(value)}</dd>
                                </div>
                            )) : <p className="px-5 py-4 text-sm text-muted">—</p>}
                        </dl>
                    )}
                </div>
            </section>
            {related.data?.length ? (
                <section className="mt-10">
                    <h2 className="section-title mb-7">{t('product.related')}</h2>
                    <div className="grid auto-cols-[75%] grid-flow-col gap-4 overflow-x-auto pb-3 sm:auto-cols-[42%] lg:grid-flow-row lg:grid-cols-4 lg:overflow-visible">
                        {related.data.map((item) => <ProductCard key={item.id} product={item} />)}
                    </div>
                </section>
            ) : null}
        </div>
    );
}
