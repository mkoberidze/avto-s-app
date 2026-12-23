import { describe, expect, it } from 'vitest';
import { brandPath, brandSlug } from '../../resources/js/features/catalog/paths.js';
import { displayName } from '../../resources/js/features/catalog/product.js';

describe('SEO helpers (mirror App\\Services\\Seo)', () => {
    it('cleans comma-joined feed names', () => {
        expect(displayName('კამერა,IP,Hikvision,DS-2CD2043G2-I,6mm,')).toBe('კამერა, IP, Hikvision, DS-2CD2043G2-I, 6mm');
        expect(displayName('  IP camera A ')).toBe('IP camera A');
        expect(displayName(null)).toBe('');
    });

    it('gives brand page slugs, none for ignored brands', () => {
        expect(brandSlug('Hikvision')).toBe('hikvision');
        expect(brandSlug('Yli Electronics')).toBe('yli-electronics');
        expect(brandSlug('NO_Name', ['no_name'])).toBeNull();
        expect(brandSlug('')).toBeNull();
        expect(brandPath('hikvision')).toBe('/brands/hikvision');
    });
});
