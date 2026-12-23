import { Link } from 'react-router-dom';
import { getBrands } from '../../api/catalog.js';
import { useAsync } from '../../hooks/useAsync.js';
import { usePageMeta } from '../../hooks/usePageTitle.js';
import { useI18n } from '../../lib/i18n.js';
import { ignoredBrands } from '../../lib/seoData.js';
import Button from '../../ui/Button.jsx';
import EmptyState from '../../ui/EmptyState.jsx';
import { SkeletonList } from '../../ui/Skeleton.jsx';
import { brandPath, brandSlug } from './paths.js';

/** Every brand with a page (/brands), most products first, as on the server. */
export default function BrandsPage() {
    const t = useI18n();
    const brands = useAsync(({ signal }) => getBrands({ signal }).then((rows) => (Array.isArray(rows) ? rows : [])), [], { initialData: [] });
    usePageMeta({ title: t('brands.title'), description: t('brands.lead') });

    // Names with the same slug share one page; counts are added up.
    const ignored = ignoredBrands();
    const bySlug = new Map();
    (brands.data || []).forEach((brand) => {
        const slug = brandSlug(brand.name, ignored);
        if (!slug) return;
        const entry = bySlug.get(slug);
        if (entry) entry.count += Number(brand.count) || 0;
        else bySlug.set(slug, { slug, name: brand.name, count: Number(brand.count) || 0 });
    });
    const list = [...bySlug.values()].sort((a, b) => b.count - a.count || a.name.localeCompare(b.name));

    return (
        <div className="container-shell py-8 sm:py-12">
            <div className="mb-8">
                <p className="section-kicker">{t('nav.catalog')}</p>
                <h1 className="section-title">{t('brands.title')}</h1>
                <p className="mt-3 max-w-2xl text-sm leading-6 text-muted">{t('brands.lead')}</p>
            </div>
            {brands.error ? (
                <EmptyState title={t('catalog.error')} action={<Button onClick={brands.reload}>{t('catalog.retry')}</Button>} />
            ) : brands.loading ? (
                <SkeletonList count={6} className="h-14 rounded-xl" />
            ) : (
                <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    {list.map((brand) => (
                        <li key={brand.slug}>
                            <Link to={brandPath(brand.slug)} className="flex items-center justify-between gap-3 rounded-xl border border-line bg-white px-4 py-4 text-sm font-bold text-navy transition hover:border-accent hover:text-accent">
                                <span className="min-w-0 break-words">{brand.name}</span>
                                <span className="text-xs font-semibold text-muted">{brand.count} {t('brands.products')}</span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
