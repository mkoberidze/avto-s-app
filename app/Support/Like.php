<?php

namespace App\Support;

/**
 * Builds LIKE patterns whose wildcards in user input are matched literally.
 * Use with `LIKE ? ESCAPE '!'` (works on MySQL and SQLite).
 */
class Like
{
    public static function contains(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }
}
