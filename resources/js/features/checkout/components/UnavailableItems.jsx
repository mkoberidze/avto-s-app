import { useI18n } from '../../../lib/i18n.js';

/** Lines the server refused (422 items_unavailable), each with a remove button. */
export default function UnavailableItems({ rows, items, onRemove }) {
    const t = useI18n();
    if (!rows.length) return null;
    return (
        <ul className="space-y-2 rounded-lg bg-red-50 p-4 text-sm sm:col-span-2">
            {rows.map((row) => {
                const line = items.find((item) => item.id === String(row.product_id));
                return (
                    <li key={row.product_id} className="flex items-center justify-between gap-3">
                        <span>{line?.snapshot?.name || row.product_id}: {t(`checkout.reason.${row.reason}`)}</span>
                        {line ? (
                            <button type="button" className="font-semibold text-accent" onClick={() => onRemove(line.id)}>
                                {t('checkout.remove_unavailable')}
                            </button>
                        ) : null}
                    </li>
                );
            })}
        </ul>
    );
}
