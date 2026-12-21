import { useI18n } from '../../../lib/i18n.js';
import Badge from '../../../ui/Badge.jsx';
import { stockLevel } from '../product.js';

const STYLES = {
    out: 'bg-red-50 text-red-700',
    low: 'bg-amber-50 text-amber-700',
    in: 'bg-emerald-50 text-emerald-700',
};

export default function StockBadge({ product }) {
    const t = useI18n();
    const level = stockLevel(product);
    return <Badge className={STYLES[level]}>{t(`stock.${level}`)}</Badge>;
}
