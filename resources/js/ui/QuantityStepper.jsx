import { Minus, Plus } from 'lucide-react';
import { useI18n } from '../lib/i18n.js';

export const MAX_QUANTITY = 99;

export default function QuantityStepper({ value, onChange, disabled = false }) {
    const t = useI18n();
    return (
        <div className="inline-flex h-11 items-center rounded-lg border border-line bg-white">
            <button
                type="button"
                aria-label={t('cart.qty_decrease')}
                className="grid h-full w-10 place-items-center text-muted hover:text-navy disabled:opacity-40"
                disabled={disabled || value <= 1}
                onClick={() => onChange(value - 1)}
            >
                <Minus size={16} />
            </button>
            <input
                aria-label={t('product.qty')}
                inputMode="numeric"
                className="w-10 min-w-8 bg-transparent text-center text-sm font-semibold outline-none"
                value={value}
                disabled={disabled}
                onChange={(e) => onChange(e.target.value)}
            />
            <button
                type="button"
                aria-label={t('cart.qty_increase')}
                className="grid h-full w-10 place-items-center text-muted hover:text-navy disabled:opacity-40"
                disabled={disabled || value >= MAX_QUANTITY}
                onClick={() => onChange(value + 1)}
            >
                <Plus size={16} />
            </button>
        </div>
    );
}
