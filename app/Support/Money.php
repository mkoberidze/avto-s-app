<?php

namespace App\Support;

/**
 * Money is stored as DECIMAL(…, 2) and calculated in integer cents (tetri).
 */
class Money
{
    public static function toCents(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    /**
     * Decimal string for storage, e.g. 12345 => "123.45".
     */
    public static function fromCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /**
     * JSON number with two decimals at most.
     */
    public static function toFloat(mixed $amount): float
    {
        return round((float) $amount, 2);
    }

    public static function centsToFloat(int $cents): float
    {
        return round($cents / 100, 2);
    }
}
