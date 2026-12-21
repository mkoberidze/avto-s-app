import { useEffect, useId, useRef } from 'react';
import { X } from 'lucide-react';
import { useI18n } from '../lib/i18n.js';

const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

/**
 * Accessible side panel (modal dialog):
 * - aria-modal dialog labelled by its title
 * - Escape and the backdrop call `onClose`
 * - focus moves into the panel on open, stays inside (Tab wraps) and returns
 *   to the element that opened it on close
 * - `inert` while closed, so hidden content cannot be focused
 */
export default function Drawer({ open, onClose, title, side = 'right', width = 'w-full max-w-md', header = true, children, footer = null, bodyClassName = 'p-5' }) {
    const t = useI18n();
    const titleId = useId();
    const panelRef = useRef(null);
    const onCloseRef = useRef(onClose);
    onCloseRef.current = onClose;

    useEffect(() => {
        if (!open) return undefined;
        const previouslyFocused = document.activeElement;
        const panel = panelRef.current;
        const first = panel?.querySelector(FOCUSABLE);
        (first || panel)?.focus();

        const onKeyDown = (event) => {
            if (event.key === 'Escape') {
                event.stopPropagation();
                onCloseRef.current();
                return;
            }
            if (event.key !== 'Tab' || !panel) return;
            const items = [...panel.querySelectorAll(FOCUSABLE)];
            if (!items.length) return;
            const firstItem = items[0];
            const lastItem = items[items.length - 1];
            if (event.shiftKey && document.activeElement === firstItem) {
                event.preventDefault();
                lastItem.focus();
            } else if (!event.shiftKey && document.activeElement === lastItem) {
                event.preventDefault();
                firstItem.focus();
            }
        };
        document.addEventListener('keydown', onKeyDown);
        const overflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        return () => {
            document.removeEventListener('keydown', onKeyDown);
            document.body.style.overflow = overflow;
            if (previouslyFocused instanceof HTMLElement) previouslyFocused.focus();
        };
    }, [open]);

    const position = side === 'left' ? 'left-0' : 'right-0';
    const hidden = side === 'left' ? '-translate-x-full' : 'translate-x-full';

    return (
        <>
            {open ? <div aria-hidden="true" onClick={onClose} className="fixed inset-0 z-50 bg-navy/45" /> : null}
            <aside
                ref={panelRef}
                role="dialog"
                aria-modal="true"
                aria-labelledby={titleId}
                aria-hidden={open ? undefined : true}
                inert={open ? undefined : ''}
                tabIndex={-1}
                className={`fixed top-0 z-50 flex h-full ${width} flex-col bg-white shadow-2xl outline-none transition-[transform,visibility] duration-300 ${position} ${open ? 'translate-x-0' : `${hidden} invisible`}`}
            >
                {header ? (
                    <div className="flex items-center justify-between border-b border-line px-5 py-4">
                        <h2 id={titleId} className="text-xl font-bold text-navy">{title}</h2>
                        <button type="button" onClick={onClose} aria-label={t('common.close')} className="grid size-10 place-items-center rounded-lg hover:bg-surface">
                            <X size={20} />
                        </button>
                    </div>
                ) : <h2 id={titleId} className="sr-only">{title}</h2>}
                <div className={`flex-1 overflow-y-auto ${bodyClassName}`}>{children}</div>
                {footer ? <div className="border-t border-line p-5">{footer}</div> : null}
            </aside>
        </>
    );
}
