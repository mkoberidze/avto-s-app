import { useEffect, useState } from 'react';
import { X } from 'lucide-react';
import { useI18n } from '../../../lib/i18n.js';
import ProductImage from './ProductImage.jsx';

/** Main image, thumbnails and a full-screen zoom (closes on click or Escape). */
export default function ProductGallery({ images, name }) {
    const t = useI18n();
    const [active, setActive] = useState(0);
    const [zoom, setZoom] = useState(false);
    const current = images[active];

    useEffect(() => {
        if (!zoom) return undefined;
        const onKeyDown = (event) => { if (event.key === 'Escape') setZoom(false); };
        document.addEventListener('keydown', onKeyDown);
        return () => document.removeEventListener('keydown', onKeyDown);
    }, [zoom]);

    return (
        <div>
            <button type="button" aria-label={t('product.zoom')} disabled={!current} onClick={() => setZoom(true)} className="group block aspect-square w-full overflow-hidden rounded-xl border border-line bg-surface">
                <ProductImage src={current} alt={active ? `${name} — ფოტო ${active + 1}` : name} priority className="h-full w-full object-cover transition duration-500 group-hover:scale-105" />
            </button>
            {images.length > 1 ? (
                <div className="mt-3 flex gap-3 overflow-x-auto">
                    {images.map((src, i) => (
                        <button
                            key={`${src}-${i}`}
                            type="button"
                            aria-label={`${name} ${i + 1}`}
                            aria-pressed={i === active}
                            onClick={() => setActive(i)}
                            className={`size-20 shrink-0 overflow-hidden rounded-lg border-2 bg-surface ${i === active ? 'border-accent' : 'border-transparent'}`}
                        >
                            <img src={src} alt={`${name} — ფოტო ${i + 1}`} loading="lazy" decoding="async" width="80" height="80" className="h-full w-full object-cover" />
                        </button>
                    ))}
                </div>
            ) : null}
            {zoom && current ? (
                <div role="dialog" aria-modal="true" aria-label={name} className="fixed inset-0 z-[70] grid place-items-center bg-navy/90 p-5">
                    <button type="button" onClick={() => setZoom(false)} aria-label={t('common.close')} className="absolute inset-0 cursor-zoom-out" />
                    <img src={current} alt={name} className="relative max-h-full max-w-full rounded-xl object-contain" />
                    <button type="button" autoFocus onClick={() => setZoom(false)} aria-label={t('common.close')} className="absolute right-5 top-5 grid size-11 place-items-center rounded-full bg-white text-navy">
                        <X size={20} />
                    </button>
                </div>
            ) : null}
        </div>
    );
}
