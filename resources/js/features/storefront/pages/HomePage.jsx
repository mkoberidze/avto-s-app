import { useMemo } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, Headphones, PackageCheck, ShieldCheck, Wrench } from 'lucide-react';
import { getProducts } from '../../../api/catalog.js';
import { useAsync } from '../../../hooks/useAsync.js';
import { useI18n } from '../../../lib/i18n.js';
import { navCategoryRoots } from '../../catalog/categories.js';
import ProductCard from '../../catalog/components/ProductCard.jsx';
import { categoryPath } from '../../catalog/paths.js';
import { ProductGridSkeleton } from '../../catalog/components/ProductSkeleton.jsx';
import { useStorefrontData } from '../StorefrontDataContext.jsx';
import { usePageTitle } from '../../../hooks/usePageTitle.js';

// Home tiles: matched to the navigation categories by their (feed) name.
const CATEGORY_TILES = [
    { match: 'ვიდეო მეთვალყურეობა', image: 'cctv.jpg', text: 'home.tile.cctv' },
    { match: 'სახანძრო სისტემები', image: 'fire.jpg', text: 'home.tile.fire' },
    { match: 'დაშვების სისტემები', image: 'access.jpg', text: 'home.tile.access' },
    { match: 'დაცვითი სიგნალიზაცია', image: 'alarm.jpg', text: 'home.tile.alarm' },
    { match: 'AJAX', image: 'ajax.jpg', text: 'home.tile.ajax' },
    { match: 'EZVIZ - ჭკვიანი სახლი', image: 'ezviz.jpg', text: 'home.tile.ezviz' },
    { match: 'ქსელური მოწყობილობები', image: 'network.jpg', text: 'home.tile.network' },
    { match: 'კაბელები', image: 'cables.jpg', text: 'home.tile.cables' },
];

const SERVICES = [
    [Wrench, 'home.installation', 'home.installation_text'],
    [ShieldCheck, 'home.warranty', 'home.warranty_text'],
    [Headphones, 'home.support', 'home.support_text'],
    [PackageCheck, 'home.delivery', 'home.delivery_text'],
];

const FEATURED_COUNT = 8;

/** Featured products, or the newest in-stock ones when nothing is featured. */
async function loadFeatured({ signal }) {
    const featured = await getProducts({ featured: 1, per_page: FEATURED_COUNT }, { signal });
    if (featured.total > 0) return featured.products || [];
    const newest = await getProducts({ sort: 'newest', in_stock: true, per_page: FEATURED_COUNT }, { signal });
    return newest.products || [];
}

export default function HomePage() {
    const t = useI18n();
    usePageTitle('');
    const { categories } = useStorefrontData();
    const featured = useAsync(loadFeatured, [], { initialData: [] });

    const tiles = useMemo(() => {
        const roots = navCategoryRoots(categories);
        return CATEGORY_TILES
            .map((tile) => ({ ...tile, category: roots.find((root) => root.name === tile.match) }))
            .filter((tile) => tile.category);
    }, [categories]);

    return (
        <>
            <section className="container-shell section-space">
                <div className="mb-8">
                    <p className="section-kicker">{t('home.categories')}</p>
                    <h2 className="section-title">{t('home.categories_text')}</h2>
                </div>
                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    {tiles.map(({ category, image, text }, index) => (
                        <Link
                            key={category.id}
                            to={categoryPath(category)}
                            className="group relative isolate flex min-h-[340px] min-w-0 flex-col justify-between overflow-hidden rounded-xl bg-navy p-6 text-white shadow-sm transition-shadow duration-300 hover:shadow-card focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-4"
                        >
                            <img src={`/images/categories/${image}`} alt="" className="absolute inset-0 -z-20 h-full w-full object-cover object-[65%_center] transition-transform duration-700 group-hover:scale-105 motion-reduce:transform-none" />
                            <div className="absolute inset-0 -z-10 bg-gradient-to-t from-[#061725] via-[#061725]/75 to-[#061725]/10" />
                            <span aria-hidden="true" className="w-fit rounded-md border border-white/30 bg-navy/70 px-3 py-1.5 text-sm font-semibold tracking-widest">{String(index + 1).padStart(2, '0')}</span>
                            <div className="mt-20">
                                <div className="mb-4 h-1 w-10 rounded-full bg-accent transition-all group-hover:w-16" />
                                <h3 className="text-xl font-bold leading-snug">{category.name}</h3>
                                <p className="mt-3 text-sm leading-6 text-slate-200">{t(text)}</p>
                                <span aria-hidden="true" className="mt-5 flex h-11 w-11 items-center justify-center rounded-full border border-white/40 bg-navy/60 transition-colors group-hover:border-accent group-hover:bg-accent-dark">
                                    <ArrowRight className="h-5 w-5 shrink-0 transition-transform group-hover:translate-x-0.5" />
                                </span>
                            </div>
                        </Link>
                    ))}
                </div>
            </section>

            <section className="bg-surface">
                <div className="container-shell section-space">
                    <div className="mb-8 flex items-end justify-between gap-4">
                        <h2 className="section-title">{t('home.featured')}</h2>
                        <Link to="/products" className="shrink-0 text-sm font-bold text-accent hover:text-accent-dark">{t('home.view_all')}</Link>
                    </div>
                    <div className="grid auto-cols-[78%] grid-flow-col gap-4 overflow-x-auto pb-3 sm:auto-cols-[45%] lg:grid-flow-row lg:grid-cols-4 lg:overflow-visible">
                        {featured.loading
                            ? <ProductGridSkeleton count={FEATURED_COUNT} />
                            : (featured.data || []).map((product) => <ProductCard key={product.id} product={product} />)}
                    </div>
                </div>
            </section>

            <section className="container-shell py-10">
                <div className="grid divide-y divide-line rounded-xl border border-line bg-white sm:grid-cols-2 sm:divide-x sm:divide-y-0 lg:grid-cols-4">
                    {SERVICES.map(([Icon, title, text]) => (
                        <div key={title} className="flex gap-4 p-6">
                            <span className="grid size-11 shrink-0 place-items-center rounded-lg bg-accent/10 text-accent"><Icon size={21} aria-hidden="true" /></span>
                            <div>
                                <h3 className="text-sm font-bold text-navy">{t(title)}</h3>
                                <p className="mt-1 text-xs leading-5 text-muted">{t(text)}</p>
                            </div>
                        </div>
                    ))}
                </div>
            </section>
        </>
    );
}
