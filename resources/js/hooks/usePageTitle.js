import { useEffect } from 'react';
import { useLocation } from 'react-router-dom';
import { seoDefaults } from '../lib/seoData.js';

const SITE = 'SENTRA';

function setMeta(attribute, name, content) {
    let tag = document.head.querySelector(`meta[${attribute}="${name}"]`);
    if (!content) {
        tag?.remove();
        return;
    }
    if (!tag) {
        tag = document.createElement('meta');
        tag.setAttribute(attribute, name);
        document.head.appendChild(tag);
    }
    tag.setAttribute('content', content);
}

function setCanonical(href) {
    let link = document.head.querySelector('link[rel="canonical"]');
    if (!link) {
        link = document.createElement('link');
        link.rel = 'canonical';
        document.head.appendChild(link);
    }
    link.href = href;
    document.head.querySelectorAll('link[rel="alternate"][hreflang]').forEach((alt) => { alt.href = href; });
}

function setJsonLd(items) {
    document.head.querySelectorAll('script[data-seo-page]').forEach((script) => script.remove());
    items.forEach((item) => {
        const script = document.createElement('script');
        script.type = 'application/ld+json';
        script.dataset.seoPage = '';
        script.textContent = JSON.stringify(item);
        document.head.appendChild(script);
    });
}

/**
 * Keeps the page head (title, description, Open Graph, Twitter, canonical,
 * JSON-LD) in step with the page after in-app navigation.
 *
 * On the first page load the server-rendered head (App\Services\Seo) is kept
 * as it is: crawlers and link previews always load pages fresh, so that is
 * the one they read. `title` null/undefined means "still loading": the head
 * is left alone until the page knows what it shows.
 */
export function usePageMeta({ title, description, image, type = 'website', jsonLd = [], indexable = true }) {
    const { key, pathname } = useLocation();
    const jsonLdKey = JSON.stringify(jsonLd);

    useEffect(() => {
        if (key === 'default' || title == null) return;
        const defaults = seoDefaults();
        const fullTitle = title ? `${title} | ${SITE}` : SITE;
        const text = description || defaults.description;
        const picture = image || defaults.image;
        const url = `${window.location.origin}${pathname}`;

        document.title = fullTitle;
        setMeta('name', 'description', text);
        setMeta('property', 'og:title', fullTitle);
        setMeta('property', 'og:description', text);
        setMeta('property', 'og:type', type);
        setMeta('property', 'og:url', url);
        setMeta('property', 'og:image', picture);
        setMeta('name', 'twitter:title', fullTitle);
        setMeta('name', 'twitter:description', text);
        setMeta('name', 'twitter:image', picture);
        setMeta('name', 'twitter:card', picture ? 'summary_large_image' : 'summary');
        setMeta('name', 'robots', indexable ? 'index, follow, max-image-preview:large' : 'noindex, follow');
        setCanonical(url);
        setJsonLd(JSON.parse(jsonLdKey));
    }, [key, pathname, title, description, image, type, jsonLdKey, indexable]);
}

/** usePageMeta for pages that only have a title; `indexable: false` for private pages. */
export function usePageTitle(title, { indexable = true } = {}) {
    usePageMeta({ title, indexable });
}
