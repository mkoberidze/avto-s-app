
/** Tab-style filter (e.g. order status). `tabs`: [{ id, label, count? }]. */
export default function FilterTabs({ tabs, value, onChange, label }) {
    return (
        <div role="tablist" aria-label={label} className="flex flex-wrap gap-2 border-b border-line px-4 pt-4">
            {tabs.map((tab) => (
                <button
                    key={tab.id || 'all'}
                    type="button"
                    role="tab"
                    aria-selected={value === tab.id}
                    onClick={() => onChange(tab.id)}
                    className={`mb-[-1px] rounded-t-lg px-3 py-2 text-sm font-semibold ${value === tab.id ? 'border border-b-white border-line bg-white text-navy' : 'text-muted hover:text-navy'}`}
                >
                    {tab.label}{tab.count != null ? <span className="ml-1 text-xs">{tab.count}</span> : null}
                </button>
            ))}
        </div>
    );
}
