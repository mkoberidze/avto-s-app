import { Suspense, useState } from 'react';
import { Link, NavLink, Outlet, useLocation } from 'react-router-dom';
import { ExternalLink, Menu, X } from 'lucide-react';
import { useI18n } from '../../lib/i18n.js';
import ScrollToTop from '../../ui/ScrollToTop.jsx';
import Skeleton from '../../ui/Skeleton.jsx';
import { useAuth } from '../auth/AuthContext.jsx';
import RequireAuth from '../auth/RequireAuth.jsx';
import { ADMIN_SECTIONS, findAdminSection } from './sections.js';

function AdminLoading() {
    return (
        <div className="storefront-root grid min-h-screen place-items-center bg-surface" role="status" aria-busy="true">
            <span className="size-10 animate-pulse rounded-xl bg-navy" />
        </div>
    );
}

function AdminShell() {
    const t = useI18n();
    const { user } = useAuth();
    const location = useLocation();
    const [sidebar, setSidebar] = useState(false);
    const active = findAdminSection(location.pathname.split('/')[2] || 'dashboard');
    const closeSidebar = () => setSidebar(false);

    return (
        <div className="storefront-root min-h-screen bg-surface">
            {sidebar ? <div aria-hidden="true" onClick={closeSidebar} className="fixed inset-0 z-40 bg-navy/50 lg:hidden" /> : null}
            <aside id="admin-sidebar" className={`fixed inset-y-0 left-0 z-50 flex w-72 flex-col bg-navy text-white transition-transform lg:translate-x-0 ${sidebar ? 'translate-x-0' : '-translate-x-full'}`}>
                <div className="flex h-20 items-center justify-between border-b border-white/10 px-6">
                    <Link to="/" onClick={closeSidebar} className="flex items-center gap-3" aria-label={t('nav.home')}>
                        <img src="/images/sentra-mark.png" alt="" className="size-10 rounded-xl bg-white object-contain p-0.5" />
                        <span>
                            <strong className="block tracking-widest">{t('nav.brand')}</strong>
                            <span className="text-xs text-white/50">{t('admin.panel')}</span>
                        </span>
                    </Link>
                    <button type="button" onClick={closeSidebar} aria-label={t('common.close')} className="grid size-9 place-items-center rounded-lg hover:bg-white/10 lg:hidden">
                        <X size={19} />
                    </button>
                </div>
                <nav className="flex-1 space-y-1 p-4" aria-label={t('admin.panel')}>
                    {ADMIN_SECTIONS.map(({ id, icon: Icon, label }) => (
                        <NavLink
                            key={id}
                            to={`/admin/${id}`}
                            onClick={closeSidebar}
                            className={({ isActive }) => `flex items-center gap-3 rounded-xl px-4 py-3 text-sm font-semibold transition ${isActive ? 'bg-white text-navy' : 'text-white/65 hover:bg-white/10 hover:text-white'}`}
                        >
                            <Icon size={19} aria-hidden="true" />
                            {t(label)}
                        </NavLink>
                    ))}
                </nav>
                <div className="border-t border-white/10 p-4">
                    <Link to="/" className="flex items-center justify-between rounded-xl px-4 py-3 text-sm font-semibold text-white/65 hover:bg-white/10 hover:text-white">
                        {t('admin.view_store')}
                        <ExternalLink size={16} aria-hidden="true" />
                    </Link>
                </div>
            </aside>
            <div className="lg:pl-72">
                <header className="sticky top-0 z-30 flex h-20 items-center justify-between border-b border-line bg-white/95 px-4 backdrop-blur sm:px-7">
                    <div className="flex items-center gap-3">
                        <button type="button" onClick={() => setSidebar(true)} aria-label={t('admin.menu')} aria-expanded={sidebar} aria-controls="admin-sidebar" className="grid size-10 place-items-center rounded-lg border border-line lg:hidden">
                            <Menu size={20} />
                        </button>
                        <div>
                            <p className="text-xs text-muted">{t('admin.panel')}</p>
                            <p className="font-bold text-navy">{t(active?.label || 'admin.dashboard')}</p>
                        </div>
                    </div>
                    <span aria-hidden="true" className="hidden size-10 place-items-center rounded-full bg-navy text-sm font-bold text-white sm:grid">
                        {(user?.name || user?.phone || 'A').slice(0, 2).toUpperCase()}
                    </span>
                </header>
                <main className="p-4 sm:p-7 xl:p-9">
                    <Suspense fallback={<Skeleton className="h-64 rounded-2xl" />}>
                        <ScrollToTop />
                        <Outlet />
                    </Suspense>
                </main>
            </div>
        </div>
    );
}

/** /admin/* shell. Only admins get in; guests go to login and come back. */
export default function AdminLayout() {
    return (
        <RequireAuth role="admin" fallback={<AdminLoading />}>
            <AdminShell />
        </RequireAuth>
    );
}
