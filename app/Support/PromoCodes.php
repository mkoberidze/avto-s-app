<?php

namespace App\Support;

use App\Models\PromoCode;

class PromoCodes
{
    private const RESERVED_CODES = [
        'about',
        'account',
        'admin',
        'api',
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

    public static function active(string $code): ?PromoCode
    {
        return PromoCode::query()
            ->where('code', strtoupper(trim($code)))
            ->where('is_active', true)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            ->first();
    }

    public static function isReserved(string $code): bool
    {
        return in_array(strtolower(trim($code)), self::RESERVED_CODES, true);
    }
}
