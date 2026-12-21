import { formatMoney } from '../lib/money.js';

const SIZES = { normal: 'text-lg', large: 'text-3xl', small: 'text-sm' };

/** A plain money amount (totals, order lines). Product prices use catalog/ProductPrice. */
export default function Price({ value, size = 'normal', className = '' }) {
    return <span className={`font-bold tracking-tight text-navy ${SIZES[size] || SIZES.normal} ${className}`}>{formatMoney(value)}</span>;
}
