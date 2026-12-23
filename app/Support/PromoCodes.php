<?php

namespace App\Support;

class PromoCodes
{
    /**
     * Top-level SPA paths. A promo code with one of these names would shadow
     * the route, because `/:promoCode` is the storefront's catch-all.
     */
    private const RESERVED_CODES = [
        'about',
        'account',
        'admin',
        'api',
        'brands',
        'build',
        'cart',
        'checkout',
        'contact',
        'favicon.ico',
        'forms',
        'images',
        'login',
        'products',
        'robots.txt',
        'services',
        'storage',
        'up',
    ];

    public static function isReserved(string $code): bool
    {
        return in_array(strtolower(trim($code)), self::RESERVED_CODES, true);
    }
}
