import { useMemo, useState } from 'react';
import { Link, NavLink, useLocation, useNavigate } from 'react-router-dom';
import { ChevronDown, LayoutDashboard, Menu, Search, ShoppingCart, User, X } from 'lucide-react';
import { useI18n } from '../../lib/i18n.js';
import { loginRedirect } from '../../lib/safePath.js';
import { useAuth } from '../auth/AuthContext.jsx';
import { useCart } from '../cart/CartContext.jsx';
import { childrenOf, navCategoryRoots } from '../catalog/categories.js';
import { categoryPath } from '../catalog/paths.js';
import { useStorefrontData } from './StorefrontDataContext.jsx';

const navLinkClass = ({ isActive }) => (isActive ? 'text-accent' : 'hover:text-accent');

function SearchForm({ id, value, onChange, onSubmit, className, inputClassName, buttonClassName }) {
    const t = useI18n();
    return (
        <form role="search" onSubmit={onSubmit} className={className}>
            <label className="sr-only" htmlFor={id}>{t('nav.search')}</label>
            <input id={id} value={value} onChange={(e) => onChange(e.target.value)} className={inputClassName} placeholder={t('nav.search_placeholder')} />
            <button type="submit" aria-label={t('nav.search')} className={buttonClassName}>
                <Search size={18} />
            </button>
        </form>
    );
}

export default function Header() {
    const t = useI18n();
    const { settings, categories, contact } = useStorefrontData();
    const { isAuthenticated, isAdmin } = useAuth();
    const { count, openDrawer } = useCart();
    const navigate = useNavigate();
    const location = useLocation();
    const [q, setQ] = useState('');
    const [menuOpen, setMenuOpen] = useState(false);
    const roots = useMemo(() => navCategoryRoots(categories), [categories]);
    const closeMenu = () => setMenuOpen(false);

    function search(event) {
        event.preventDefault();
        const term = q.trim();
        navigate(term ? `/products?q=${encodeURIComponent(term)}` : '/products');
        closeMenu();
    }

    const iconLink = 'grid size-10 place-items-center rounded-lg text-navy hover:bg-surface';

    return (
        <header className="sticky top-0 z-40 border-b border-line bg-white/95 backdrop-blur">
            <div className="bg-navy text-white">
                <div className="container-shell flex h-8 items-center justify-between text-xs">
                    <span>{t('home.tagline')}</span>
                    <span className="hidden text-white/65 sm:block">{contact.phone} · {contact.email}</span>
                </div>
            </div>
            <div className="container-shell flex h-18 items-center gap-4">
                <Link to="/" className="flex shrink-0 items-center gap-2.5">
                    <img src={settings.logo_url || '/images/sentra-logo.png'} alt={t('nav.brand')} className="h-14 w-20 object-contain object-left" />
                </Link>
                <SearchForm
                    id="header-search"
                    value={q}
                    onChange={setQ}
                    onSubmit={search}
                    className="mx-auto hidden max-w-xl flex-1 md:flex"
                    inputClassName="h-11 w-full rounded-l-lg border border-r-0 border-line bg-surface px-4 text-sm outline-none focus:border-accent"
                    buttonClassName="grid w-12 place-items-center rounded-r-lg bg-navy text-white"
                />
                <div className="ml-auto flex items-center gap-1 sm:gap-2">
                    <Link
                        to={isAuthenticated ? '/account' : loginRedirect(`${location.pathname}${location.search}`)}
                        aria-label={isAuthenticated ? t('nav.account') : t('nav.sign_in')}
                        className={iconLink}
                    >
                        <User size={20} />
                    </Link>
                    <button type="button" onClick={openDrawer} aria-label={t('nav.cart')} aria-haspopup="dialog" className={`relative ${iconLink}`}>
                        <ShoppingCart size={20} />
                        {count > 0 ? <span className="absolute -right-0.5 -top-0.5 grid size-5 place-items-center rounded-full bg-accent text-[10px] font-bold text-white">{count}</span> : null}
                    </button>
                    {isAdmin ? (
                        <Link to="/admin/dashboard" aria-label={t('nav.admin')} className={iconLink}>
                            <LayoutDashboard size={20} />
                        </Link>
                    ) : null}
                    <button type="button" onClick={() => setMenuOpen((open) => !open)} aria-expanded={menuOpen} aria-controls="mobile-menu" aria-label={t('nav.categories')} className={`${iconLink} lg:hidden`}>
                        {menuOpen ? <X size={22} /> : <Menu size={22} />}
                    </button>
                </div>
            </div>
            <nav className="hidden border-t border-line lg:block" aria-label={t('nav.catalog')}>
                <div className="container-shell flex h-12 items-center gap-8 text-sm font-semibold text-navy">
                    <div className="group relative flex h-full items-center gap-1">
                        <Link to="/products" className="hover:text-accent">{t('nav.catalog')}</Link>
                        <ChevronDown size={15} aria-hidden="true" />
                        <div className="invisible absolute left-0 top-full z-50 w-[min(40rem,70vw)] translate-y-2 rounded-b-xl border border-line bg-white p-3 opacity-0 shadow-card transition group-focus-within:visible group-focus-within:translate-y-0 group-focus-within:opacity-100 group-hover:visible group-hover:translate-y-0 group-hover:opacity-100">
                            <div className="grid gap-1 sm:grid-cols-2">
                                {roots.map((root) => (
                                    <div key={root.id}>
                                        <Link to={categoryPath(root)} className="block rounded-lg px-3 py-2.5 hover:bg-surface hover:text-accent">{root.name}</Link>
                                        {childrenOf(categories, root.id)
                                            .sort((a, b) => (b.product_count || 0) - (a.product_count || 0))
                                            .slice(0, 4)
                                            .map((child) => (
                                                <Link key={child.id} to={categoryPath(child)} className="block truncate rounded-lg px-3 py-1.5 text-sm text-muted hover:bg-surface hover:text-accent">
                                                    {child.name}
                                                </Link>
                                            ))}
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>
                    <NavLink to="/about" className={navLinkClass}>{t('nav.about')}</NavLink>
                    <NavLink to="/contact" className={navLinkClass}>{t('nav.contact')}</NavLink>
                </div>
            </nav>
            {menuOpen ? (
                <div id="mobile-menu" className="border-t border-line bg-white p-4 lg:hidden">
                    <SearchForm
                        id="mobile-search"
                        value={q}
                        onChange={setQ}
                        onSubmit={search}
                        className="mb-4 flex"
                        inputClassName="h-11 min-w-0 flex-1 rounded-l-lg border border-line px-3 text-sm"
                        buttonClassName="grid w-11 place-items-center rounded-r-lg bg-navy text-white"
                    />
                    <nav className="space-y-1" aria-label={t('nav.categories')}>
                        {roots.map((root) => (
                            <Link onClick={closeMenu} key={root.id} to={categoryPath(root)} className="block rounded-lg px-3 py-2 font-semibold text-navy hover:bg-surface">{root.name}</Link>
                        ))}
                        {isAdmin ? <Link onClick={closeMenu} to="/admin/dashboard" className="block rounded-lg px-3 py-2 font-semibold text-navy">{t('nav.admin')}</Link> : null}
                        <Link onClick={closeMenu} to="/about" className="block rounded-lg px-3 py-2 font-semibold text-navy">{t('nav.about')}</Link>
                        <Link onClick={closeMenu} to="/contact" className="block rounded-lg px-3 py-2 font-semibold text-navy">{t('nav.contact')}</Link>
                    </nav>
                </div>
            ) : null}
        </header>
    );
}
