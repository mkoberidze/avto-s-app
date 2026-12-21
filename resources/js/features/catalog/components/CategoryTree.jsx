import { useMemo, useState } from 'react';
import { ChevronDown, ChevronRight } from 'lucide-react';
import { useI18n } from '../../../lib/i18n.js';
import { categoryChain, categoryRoots, childrenOf, navCategoryRoots } from '../categories.js';

function TreeNode({ node, categories, activeId, expanded, onToggle, onSelect }) {
    const t = useI18n();
    const kids = childrenOf(categories, node.id);
    const isOpen = expanded.has(String(node.id));
    const active = String(activeId) === String(node.id);

    return (
        <li>
            <div className="flex items-center gap-1">
                {kids.length ? (
                    <button
                        type="button"
                        className="grid h-6 w-6 shrink-0 place-items-center text-muted"
                        aria-label={`${isOpen ? t('catalog.collapse') : t('catalog.expand')}: ${node.name}`}
                        aria-expanded={isOpen}
                        onClick={() => onToggle(String(node.id))}
                    >
                        {isOpen ? <ChevronDown className="h-3.5 w-3.5" /> : <ChevronRight className="h-3.5 w-3.5" />}
                    </button>
                ) : <span className="w-6 shrink-0" />}
                <button
                    type="button"
                    aria-current={active ? 'true' : undefined}
                    className={`${active ? 'filter-link-active' : 'filter-link'} min-w-0 flex-1 break-words text-left`}
                    onClick={() => onSelect(node.id)}
                >
                    {node.name}
                </button>
            </div>
            {isOpen && kids.length ? (
                <ul className="ml-4 mt-1 space-y-1">
                    {kids.map((child) => (
                        <TreeNode key={child.id} node={child} categories={categories} activeId={activeId} expanded={expanded} onToggle={onToggle} onSelect={onSelect} />
                    ))}
                </ul>
            ) : null}
        </li>
    );
}

/** Collapsible category tree; the active category and its ancestors start expanded. */
export default function CategoryTree({ categories, activeId, onSelect }) {
    const t = useI18n();
    const roots = useMemo(() => {
        const nav = navCategoryRoots(categories);
        return nav.length ? nav : categoryRoots(categories);
    }, [categories]);
    const [expanded, setExpanded] = useState(() => new Set(categoryChain(categories, activeId).map((c) => String(c.id))));

    function toggle(id) {
        setExpanded((current) => {
            const next = new Set(current);
            if (next.has(id)) next.delete(id);
            else next.add(id);
            return next;
        });
    }

    return (
        <div className="space-y-2">
            <button type="button" className={`${activeId ? 'filter-link' : 'filter-link-active'} w-full text-left`} onClick={() => onSelect(null)}>
                {t('catalog.all')}
            </button>
            <ul className="space-y-2">
                {roots.map((root) => (
                    <TreeNode key={root.id} node={root} categories={categories} activeId={activeId} expanded={expanded} onToggle={toggle} onSelect={onSelect} />
                ))}
            </ul>
        </div>
    );
}
