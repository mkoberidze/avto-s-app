import { BarChart3, Boxes, ClipboardList, FolderTree, Inbox, Percent, Settings, Tag } from 'lucide-react';
import DashboardSection from './DashboardSection.jsx';
import OrdersSection from './OrdersSection.jsx';
import ProductsSection from './ProductsSection.jsx';
import CategoriesSection from './CategoriesSection.jsx';
import MessagesSection from './MessagesSection.jsx';
import SettingsSection from './SettingsSection.jsx';
import PromotionsSection from './PromotionsSection.jsx';
import PromoCodesSection from './PromoCodesSection.jsx';

export const ADMIN_SECTIONS = [
    { id: 'dashboard', icon: BarChart3, label: 'admin.dashboard', Component: DashboardSection },
    { id: 'orders', icon: ClipboardList, label: 'admin.orders', Component: OrdersSection },
    { id: 'messages', icon: Inbox, label: 'admin.messages', Component: MessagesSection },
    { id: 'products', icon: Boxes, label: 'admin.products', Component: ProductsSection },
    { id: 'categories', icon: FolderTree, label: 'admin.categories', Component: CategoriesSection },
    { id: 'promotions', icon: Percent, label: 'admin.promotions', Component: PromotionsSection },
    { id: 'promo-codes', icon: Tag, label: 'admin.promo_codes', Component: PromoCodesSection },
    { id: 'settings', icon: Settings, label: 'admin.settings', Component: SettingsSection },
];

export function findAdminSection(id) {
    return ADMIN_SECTIONS.find((item) => item.id === id) || null;
}
