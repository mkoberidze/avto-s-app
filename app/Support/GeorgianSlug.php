<?php

namespace App\Support;

/**
 * URL slugs for Georgian text: national romanization, then lowercase ASCII
 * words joined by "-". The SPA has the same function (features/catalog/paths.js);
 * tests/fixtures/slug-cases.json keeps the two in step.
 */
class GeorgianSlug
{
    private const MAX_LENGTH = 80;

    private const LETTERS = [
        'ა' => 'a', 'ბ' => 'b', 'გ' => 'g', 'დ' => 'd', 'ე' => 'e', 'ვ' => 'v', 'ზ' => 'z',
        'თ' => 't', 'ი' => 'i', 'კ' => 'k', 'ლ' => 'l', 'მ' => 'm', 'ნ' => 'n', 'ო' => 'o',
        'პ' => 'p', 'ჟ' => 'zh', 'რ' => 'r', 'ს' => 's', 'ტ' => 't', 'უ' => 'u', 'ფ' => 'p',
        'ქ' => 'k', 'ღ' => 'gh', 'ყ' => 'q', 'შ' => 'sh', 'ჩ' => 'ch', 'ც' => 'ts', 'ძ' => 'dz',
        'წ' => 'ts', 'ჭ' => 'ch', 'ხ' => 'kh', 'ჯ' => 'j', 'ჰ' => 'h',
    ];

    public static function make(?string $text): string
    {
        $latin = strtr(mb_strtolower((string) $text, 'UTF-8'), self::LETTERS);
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', $latin) ?? '', '-');

        return rtrim(substr($slug, 0, self::MAX_LENGTH), '-');
    }
}
