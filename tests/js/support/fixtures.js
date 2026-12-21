// Product payloads in the exact shape of GET /api/products/{id}.
export const products = {
    101: {
        id: '101',
        product_code: 'CAM-101',
        category_id: '36',
        name: 'IP camera A',
        short_description: 'Short',
        price: 100,
        price_on_request: false,
        in_stock: true,
        stock_level: '**',
        brand: 'Hikvision',
        images: ['https://shop.neotech.ge/images/101-a.png'],
        description: '<p>Full</p>',
        features: { 'ბრენდი': 'Hikvision' },
    },
    108: {
        id: '108',
        product_code: 'AJAX-108',
        category_id: '155',
        name: 'Ajax hub',
        short_description: 'Short',
        price: 90,
        price_on_request: false,
        in_stock: true,
        stock_level: '***',
        brand: 'AJAX',
        images: ['https://shop.neotech.ge/images/108-a.png'],
        description: '<p>Full</p>',
        features: { 'ბრენდი': 'AJAX' },
    },
};

export const user = { id: 7, phone: '+995555000002', name: 'Nika', role: 'user' };

export function futureIso(ms = 7 * 24 * 3600 * 1000) {
    return new Date(Date.now() + ms).toISOString();
}

export function promoPayload(overrides = {}) {
    return {
        id: 1,
        code: 'SAVE10',
        discount_percent: 10,
        duration_days: 7,
        applies_to: 'all',
        brands: [],
        starts_at: new Date().toISOString(),
        ends_at: futureIso(),
        ended_manually: false,
        is_active: true,
        ...overrides,
    };
}

/** A cart line as persisted in localStorage.sentra_cart. */
export function cartLine(product, quantity = 1) {
    return {
        id: String(product.id),
        quantity,
        snapshot: {
            name: product.name,
            price: product.price,
            original_price: product.original_price || product.price,
            discount_percent: product.discount_percent || 0,
            promotion_ends_at: product.promotion_ends_at || null,
            image: product.images?.[0] || '',
            product_code: product.product_code,
            brand: product.brand,
        },
    };
}
