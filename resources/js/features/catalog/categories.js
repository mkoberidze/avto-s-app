// Helpers over the flat category list from GET /api/categories.

export function categoryRoots(categories) {
    return categories.filter((c) => c.parent_id == null);
}

/** Top-level categories shown in the navigation, in their configured order. */
export function navCategoryRoots(categories) {
    return categories
        .filter((c) => c.parent_id == null && c.nav_order != null)
        .sort((a, b) => Number(a.nav_order) - Number(b.nav_order));
}

export function childrenOf(categories, parentId) {
    return categories.filter((c) => String(c.parent_id) === String(parentId));
}

/** The category and its ancestors, root first (for breadcrumbs). */
export function categoryChain(categories, id) {
    const byId = new Map(categories.map((c) => [String(c.id), c]));
    const chain = [];
    const seen = new Set();
    let current = byId.get(String(id));
    while (current && !seen.has(current.id)) {
        seen.add(current.id);
        chain.unshift(current);
        current = current.parent_id ? byId.get(String(current.parent_id)) : null;
    }
    return chain;
}

/** Nesting depth of each category (0 for roots). */
export function categoryDepth(categories, category) {
    const byId = new Map(categories.map((c) => [String(c.id), c]));
    const seen = new Set();
    let depth = 0;
    let current = category;
    while (current?.parent_id && !seen.has(String(current.id))) {
        seen.add(String(current.id));
        current = byId.get(String(current.parent_id));
        depth += 1;
    }
    return depth;
}
