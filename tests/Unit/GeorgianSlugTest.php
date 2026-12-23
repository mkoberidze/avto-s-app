<?php

namespace Tests\Unit;

use App\Support\GeorgianSlug;
use PHPUnit\Framework\TestCase;

class GeorgianSlugTest extends TestCase
{
    /** Same cases as tests/js/seo-paths.test.js: server and SPA must build identical URLs. */
    public function test_shared_fixture_cases_match(): void
    {
        $path = dirname(__DIR__).'/fixtures/slug-cases.json';
        $cases = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        $this->assertNotEmpty($cases);
        foreach ($cases as $case) {
            $this->assertSame($case['slug'], GeorgianSlug::make($case['text']), $case['text']);
        }
    }
}
