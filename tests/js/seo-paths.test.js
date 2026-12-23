import { describe, expect, it } from 'vitest';
import cases from '../fixtures/slug-cases.json';
import { categoryPath, idFromParam, productPath, slugify } from '../../resources/js/features/catalog/paths.js';

describe('slugify must match the server GeorgianSlug', () => {
    // Same cases as tests/Unit/GeorgianSlugTest::test_shared_fixture_cases_match
    it.each(cases)('$text', ({ text, slug }) => {
        expect(slugify(text)).toBe(slug);
    });
});

describe('catalog paths', () => {
    it('builds /products/{id}-{slug} and /products/category/{id}-{slug}', () => {
        expect(productPath({ id: '101', name: 'IP camera A' })).toBe('/products/101-ip-camera-a');
        expect(categoryPath({ id: '69', name: 'შლაგბაუმები' })).toBe('/products/category/69-shlagbaumebi');
        expect(productPath({ id: 5, name: '—' })).toBe('/products/5');
    });

    it('reads the id from a route param', () => {
        expect(idFromParam('101-ip-camera-a')).toBe('101');
        expect(idFromParam('101')).toBe('101');
        expect(idFromParam('abc')).toBeNull();
        expect(idFromParam('101abc')).toBeNull();
        expect(idFromParam(undefined)).toBeNull();
    });
});
