import { Building2 } from 'lucide-react';
import { useI18n } from '../../../lib/i18n.js';
import { usePageTitle } from '../../../hooks/usePageTitle.js';

const STATS = [
    ['15+', 'about.stat_warranty'],
    ['100+', 'about.stat_projects'],
    ['24/7', 'about.stat_support'],
    ['8', 'about.stat_categories'],
];

export default function AboutPage() {
    const t = useI18n();
    usePageTitle(t('nav.about'));
    return (
        <>
            <section className="bg-navy">
                <div className="container-shell py-20 text-white sm:py-28">
                    <p className="section-kicker text-white/60">{t('nav.about')}</p>
                    <h1 className="max-w-3xl text-4xl font-black leading-tight sm:text-5xl">{t('about.hero_title')}</h1>
                    <p className="mt-6 max-w-2xl text-lg leading-8 text-white/70">{t('about.hero_text')}</p>
                </div>
            </section>
            <section className="container-shell grid gap-10 py-16 lg:grid-cols-2 lg:py-24">
                <div>
                    <span className="grid size-14 place-items-center rounded-xl bg-accent/10 text-accent"><Building2 aria-hidden="true" /></span>
                    <p className="mt-6 text-lg leading-8 text-muted">{t('about.body')}</p>
                </div>
                <dl className="grid grid-cols-2 gap-4">
                    {STATS.map(([value, key]) => (
                        <div key={key} className="flex flex-col-reverse rounded-xl border border-line bg-surface p-6">
                            <dt className="mt-2 text-sm text-muted">{t(key)}</dt>
                            <dd className="text-3xl font-black text-navy">{value}</dd>
                        </div>
                    ))}
                </dl>
            </section>
        </>
    );
}
