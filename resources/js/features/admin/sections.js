import { lazy } from 'react';
import { BarChart3, Boxes, ClipboardList, FolderTree, Inbox, Percent, Settings, Tag } from 'lucide-react';

// Each admin section is its own chunk, loaded when it is first opened.
export const ADMIN_SECTIONS = [
    { id: 'dashboard', icon: BarChart3, label: 'admin.dashboard', Component: lazy(() => import('./dashboard/DashboardSection.jsx')) },
    { id: 'orders', icon: ClipboardList, label: 'admin.orders', Component: lazy(() => import('./orders/OrdersSection.jsx')) },
    { id: 'messages', icon: Inbox, label: 'admin.messages', Component: lazy(() => import('./messages/MessagesSection.jsx')) },
    { id: 'products', icon: Boxes, label: 'admin.products', Component: lazy(() => import('./products/ProductsSection.jsx')) },
    { id: 'categories', icon: FolderTree, label: 'admin.categories', Component: lazy(() => import('./categories/CategoriesSection.jsx')) },
    { id: 'promotions', icon: Percent, label: 'admin.promotions', Component: lazy(() => import('./promotions/PromotionsSection.jsx')) },
    { id: 'promo-codes', icon: Tag, label: 'admin.promo_codes', Component: lazy(() => import('./promo-codes/PromoCodesSection.jsx')) },
    { id: 'settings', icon: Settings, label: 'admin.settings', Component: lazy(() => import('./settings/SettingsSection.jsx')) },
];

export function findAdminSection(id) {
    return ADMIN_SECTIONS.find((section) => section.id === id) || null;
}
