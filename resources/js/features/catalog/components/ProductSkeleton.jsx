import Skeleton from '../../../ui/Skeleton.jsx';

export default function ProductSkeleton() {
    return (
        <div className="overflow-hidden rounded-xl border border-line bg-white" aria-hidden="true">
            <Skeleton className="aspect-square rounded-none" />
            <div className="space-y-3 p-4">
                <Skeleton className="h-3 w-1/3" />
                <Skeleton className="h-5" />
                <Skeleton className="h-5 w-2/3" />
                <Skeleton className="h-10" />
            </div>
        </div>
    );
}

export function ProductGridSkeleton({ count }) {
    return Array.from({ length: count }, (_, i) => <ProductSkeleton key={i} />);
}
