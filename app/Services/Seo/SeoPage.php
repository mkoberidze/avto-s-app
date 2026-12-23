<?php

namespace App\Services\Seo;

/**
 * What the SPA shell renders for one URL: head tags, JSON-LD, HTTP status and
 * the crawlable HTML snapshot (a Blade partial under seo/snapshots).
 */
final class SeoPage
{
    /**
     * @param  list<array<string, mixed>>  $jsonLd
     * @param  array<string, mixed>  $snapshotData
     */
    public function __construct(
        public readonly string $title,
        public readonly string $description = '',
        public readonly ?string $canonical = null,
        public readonly ?string $image = null,
        public readonly int $status = 200,
        public readonly bool $indexable = true,
        public readonly array $jsonLd = [],
        public readonly ?string $snapshot = null,
        public readonly array $snapshotData = [],
        public readonly string $ogType = 'website',
        public readonly ?string $redirectTo = null,
    ) {}

    public static function redirect(string $path): self
    {
        return new self(title: '', status: 301, indexable: false, redirectTo: $path);
    }
}
