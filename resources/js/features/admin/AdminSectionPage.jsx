import { useParams } from 'react-router-dom';
import { useI18n } from '../../lib/i18n.js';
import NotFoundPage from '../storefront/pages/NotFoundPage.jsx';
import { findAdminSection } from './sections.js';

export default function AdminSectionPage() {
    const t = useI18n();
    const { section } = useParams();
    const match = findAdminSection(section);
    if (!match) {
        return <NotFoundPage actionTo="/admin/dashboard" actionLabel={t('admin.dashboard')} secondaryTo={null} />;
    }
    const { Component } = match;
    return <Component />;
}
