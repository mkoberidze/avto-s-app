import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, Headphones, PackageCheck, ShieldCheck, Wrench } from 'lucide-react';
import { getProducts } from '../../../api/catalog.js';
import { useI18n } from '../../../contexts/i18n.js';
import { navCategoryRoots, useStorefrontData } from '../StorefrontData.jsx';
import { ProductCard, ProductSkeleton } from '../ui.jsx';

const categoryCards = [
    { name: 'ვიდეო მეთვალყურეობა', image: 'cctv.jpg', description: 'IP კამერები, ჩამწერები და ქსელური მოწყობილობები' },
    { name: 'სახანძრო სისტემები', image: 'fire.jpg', description: 'პანელები, დეტექტორები და შეტყობინების მოწყობილობები' },
    { name: 'დაშვების სისტემები', image: 'access.jpg', description: 'კონტროლერები, წამკითხველები და გასასვლელი ღილაკები' },
    { name: 'დაცვითი სიგნალიზაცია', image: 'alarm.jpg', description: 'მოძრაობის სენსორები, პანელები და სირენები' },
    { name: 'AJAX', image: 'ajax.jpg', description: 'უსადენო უსაფრთხოების სისტემები და აქსესუარები' },
    { name: 'EZVIZ - ჭკვიანი სახლი', image: 'ezviz.jpg', description: 'ჭკვიანი კამერები და სახლის დისტანციური მართვა' },
    { name: 'ქსელური მოწყობილობები', image: 'network.jpg', description: 'კომუტატორები, მარშრუტიზატორები და PoE მოწყობილობები' },
    { name: 'კაბელები', image: 'cables.jpg', description: 'ქსელური და უსაფრთხოების სისტემების კაბელები' },
];

export default function HomePage() {
    const t = useI18n();
    const { categories } = useStorefrontData();
    const [featured, setFeatured] = useState([]);
    const [loading, setLoading] = useState(true);
    const tiles = navCategoryRoots(categories);

    useEffect(() => {
        let cancelled = false;
        setLoading(true);
        getProducts({ featured: 1, per_page: 8 })
            .then((data) => {
                if (cancelled) return data;
                if (data.total > 0) return data;
                return getProducts({ sort: 'newest', in_stock: true, per_page: 8 });
            })
            .then((data) => {
                if (!cancelled) setFeatured(data.products || []);
            })
            .catch(() => {
                if (!cancelled) setFeatured([]);
            })
            .finally(() => {
                if (!cancelled) setLoading(false);
            });
        return () => { cancelled = true; };
    }, []);

    return (
        <>
            <section className="container-shell pt-6 sm:pt-8">
                <Link
                    to="/products?brand=AJAX&brand=EZVIZ"
                    aria-label="Black Friday: 15% off AJAX and EZVIZ"
                    className="block overflow-hidden rounded-xl border border-line transition hover:shadow-card focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-accent"
                >
                    <img
                        src="/images/black-friday-banner.jpg"
                        alt="Black Friday: 15% ფასდაკლება AJAX და EZVIZ პროდუქტებზე"
                        className="block h-auto w-full"
                    />
                </Link>
            </section>

            <section className="container-shell section-space">
                <div className="mb-8 flex items-end justify-between gap-4">
                    <div>
                        <p className="section-kicker">{t('home.categories')}</p>
                        <h2 className="section-title">{t('home.categories_text')}</h2>
                    </div>
                </div>
                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    {categoryCards.map((card, index) => {
                        const category = tiles.find((item) => item.name === card.name);
                        if (!category) return null;

                        return (
                            <Link
                                key={category.id}
                                to={`/products/category/${category.id}`}
                                className="group relative isolate flex min-h-[340px] min-w-0 flex-col justify-between overflow-hidden rounded-xl bg-navy p-6 text-white shadow-sm transition-shadow duration-300 hover:shadow-card focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-4"
                            >
                                <img src={`/images/categories/${card.image}`} alt="" className="absolute inset-0 -z-20 h-full w-full object-cover object-[65%_center] transition-transform duration-700 group-hover:scale-105 motion-reduce:transform-none" />
                                <div className="absolute inset-0 -z-10 bg-gradient-to-t from-[#061725] via-[#061725]/75 to-[#061725]/10" />
                                <span className="w-fit rounded-md border border-white/30 bg-navy/70 px-3 py-1.5 text-sm font-semibold tracking-widest">{String(index + 1).padStart(2, '0')}</span>
                                <div className="mt-20">
                                    <div className="mb-4 h-1 w-10 rounded-full bg-accent transition-all group-hover:w-16" />
                                    <h3 className="text-xl font-bold leading-snug">{card.name}</h3>
                                    <p className="mt-3 text-sm leading-6 text-slate-200">{card.description}</p>
                                    <span className="mt-5 flex h-11 w-11 items-center justify-center rounded-full border border-white/40 bg-navy/60 transition-colors group-hover:border-accent group-hover:bg-accent-dark">
                                        <ArrowRight className="h-5 w-5 shrink-0 transition-transform group-hover:translate-x-0.5" />
                                    </span>
                                </div>
                            </Link>
                        );
                    })}
                </div>
            </section>

            <section className="bg-surface">
                <div className="container-shell section-space">
                    <div className="mb-8 flex items-end justify-between gap-4">
                        <div>
                            <p className="section-kicker">{t('home.featured')}</p>
                            <h2 className="section-title">{t('home.featured')}</h2>
                        </div>
                        <Link to="/products" className="shrink-0 text-sm font-bold text-accent hover:text-accent-dark">{t('home.view_all')}</Link>
                    </div>
                    <div className="grid auto-cols-[78%] grid-flow-col gap-4 overflow-x-auto pb-3 sm:auto-cols-[45%] lg:grid-flow-row lg:grid-cols-4 lg:overflow-visible">
                        {loading
                            ? Array.from({ length: 8 }, (_, i) => <ProductSkeleton key={i} />)
                            : featured.map((product) => <ProductCard key={product.id} product={product} />)}
                    </div>
                </div>
            </section>

            <section className="container-shell py-10">
                <div className="grid divide-y divide-line rounded-xl border border-line bg-white sm:grid-cols-2 sm:divide-x sm:divide-y-0 lg:grid-cols-4">
                    {[
                        [Wrench, 'home.installation', 'home.installation_text'],
                        [ShieldCheck, 'home.warranty', 'home.warranty_text'],
                        [Headphones, 'home.support', 'home.support_text'],
                        [PackageCheck, 'home.delivery', 'home.delivery_text'],
                    ].map(([Icon, title, text]) => (
                        <div key={title} className="flex gap-4 p-6">
                            <span className="grid size-11 shrink-0 place-items-center rounded-lg bg-accent/10 text-accent"><Icon size={21} /></span>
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
