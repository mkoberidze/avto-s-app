// Data the server renders into the page for the SPA (#seo-data, see
// welcome.blade.php), so the page shows the same SEO copy as the server snapshot.

let cache = null;

function data() {
    if (cache) return cache;
    try {
        cache = JSON.parse(document.getElementById('seo-data')?.textContent || '{}') || {};
    } catch {
        cache = {};
    }
    return cache;
}

/** Site-wide description and image, for pages without their own. */
export function seoDefaults() {
    return { description: data().default_description || '', image: data().default_image || null };
}

/** Intro paragraph of a category (config/seo.php topics), or ''. */
export function categoryIntro(categoryId) {
    return data().category_intros?.[String(categoryId)] || '';
}

/** Feed brand values that are not a brand ("NO_Name"): no brand page (config/seo.php ignored_brands). */
export function ignoredBrands() {
    return (data().ignored_brands || []).map((name) => String(name).toLowerCase());
}
