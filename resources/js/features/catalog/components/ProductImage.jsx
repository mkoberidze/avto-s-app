import { useState } from 'react';
import { ShoppingCart } from 'lucide-react';

/** Product photo with a neutral placeholder when it is missing or fails to load. */
export default function ProductImage({ src, alt, className = '' }) {
    const [failedSrc, setFailedSrc] = useState(null);
    if (!src || failedSrc === src) {
        return (
            <div className={`grid place-items-center bg-surface text-slate-300 ${className}`} aria-hidden="true">
                <ShoppingCart size={36} />
            </div>
        );
    }
    return <img src={src} alt={alt || ''} loading="lazy" decoding="async" className={className} onError={() => setFailedSrc(src)} />;
}
