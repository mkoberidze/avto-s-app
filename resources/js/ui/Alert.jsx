
const TONES = {
    error: 'bg-red-50 text-red-700',
    success: 'bg-emerald-50 text-emerald-800',
    warning: 'bg-amber-50 text-amber-900',
    info: 'bg-slate-100 text-navy',
};

/** A message box. Errors are announced immediately (role="alert"), the rest politely. */
export default function Alert({ tone = 'error', className = '', children }) {
    if (!children) return null;
    return (
        <p role={tone === 'error' ? 'alert' : 'status'} className={`rounded-lg px-4 py-3 text-sm font-semibold ${TONES[tone] || TONES.info} ${className}`}>
            {children}
        </p>
    );
}

/** Inline form error text (no box). */
export function FieldError({ className = '', children }) {
    if (!children) return null;
    return <p role="alert" className={`text-sm font-semibold text-red-600 ${className}`}>{children}</p>;
}
