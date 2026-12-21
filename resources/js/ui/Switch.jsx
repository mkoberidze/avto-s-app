
/** On/off toggle (role="switch"). */
export default function Switch({ checked, onChange, label, disabled = false }) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            aria-label={label}
            disabled={disabled}
            onClick={() => onChange(!checked)}
            className={`relative h-6 w-11 shrink-0 rounded-full transition disabled:opacity-50 ${checked ? 'bg-accent' : 'bg-slate-200'}`}
        >
            <span className={`absolute top-1 size-4 rounded-full bg-white shadow transition-all ${checked ? 'left-6' : 'left-1'}`} />
        </button>
    );
}
