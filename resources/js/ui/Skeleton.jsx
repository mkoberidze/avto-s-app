
/** Grey pulsing placeholder; size it with `className`. */
export default function Skeleton({ className = '' }) {
    return <div aria-hidden="true" className={`animate-pulse rounded bg-slate-100 ${className}`} />;
}

export function SkeletonList({ count = 3, className = 'h-14 rounded-lg' }) {
    return (
        <div className="space-y-3" role="status" aria-busy="true">
            {Array.from({ length: count }, (_, i) => <Skeleton key={i} className={className} />)}
        </div>
    );
}
