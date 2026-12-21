<?php

namespace App\Http\Requests\Concerns;

/**
 * page / per_page query parameters. Out-of-range values are clamped
 * (page >= 1, 1 <= per_page <= maxPerPage), not rejected.
 */
trait Paginates
{
    /**
     * @return array<string, list<string>>
     */
    protected function paginationRules(): array
    {
        return [
            'page' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer'],
        ];
    }

    public function page(): int
    {
        return max(1, (int) $this->query('page', 1));
    }

    public function perPage(int $default = 25, int $max = 100): int
    {
        return min($max, max(1, (int) $this->query('per_page', $default)));
    }
}
