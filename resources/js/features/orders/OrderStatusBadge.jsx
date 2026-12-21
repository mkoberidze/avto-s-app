import { useI18n } from '../../lib/i18n.js';
import { orderStatusClass, orderStatusLabelKey } from '../../lib/orderStatus.js';
import Badge from '../../ui/Badge.jsx';

export default function OrderStatusBadge({ status, className = '' }) {
    const t = useI18n();
    return <Badge className={`${orderStatusClass(status)} ${className}`}>{t(orderStatusLabelKey(status))}</Badge>;
}
