import { useState } from 'react';
import { ShoppingCart } from 'lucide-react';

/**
 * Product photo with a neutral placeholder when it is missing or fails to load.
 * `priority` is for the page's main image (the LCP element): loaded at once,
 * not lazily.
 */
export default function ProductImage({ src, alt, className = '', priority = false }) {
    const [failedSrc, setFailedSrc] = useState(null);
    if (!src || failedSrc === src) {
        return (
            <div className={`grid place-items-center bg-surface text-slate-300 ${className}`} aria-hidden="true">
                <ShoppingCart size={36} />
            </div>
        );
    }
    return (
        <img
            src={src}
            alt={alt || ''}
            loading={priority ? 'eager' : 'lazy'}
            // React 18 has no fetchPriority prop; the lowercase attribute reaches the DOM as is.
            {...(priority ? { fetchpriority: 'high' } : {})}
            decoding="async"
            className={className}
            onError={() => setFailedSrc(src)}
        />
    );
}
