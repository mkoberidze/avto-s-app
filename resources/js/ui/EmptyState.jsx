import { ShoppingCart } from 'lucide-react';

export default function EmptyState({ title, body, action }) {
    return (
        <div className="rounded-xl border border-dashed border-line bg-surface px-6 py-14 text-center">
            <ShoppingCart className="mx-auto mb-4 text-slate-300" size={36} aria-hidden="true" />
            <h3 className="text-lg font-bold text-navy">{title}</h3>
            {body ? <p className="mt-2 text-sm text-muted">{body}</p> : null}
            {action ? <div className="mt-6">{action}</div> : null}
        </div>
    );
}
