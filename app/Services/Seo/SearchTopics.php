<?php

namespace App\Services\Seo;

use App\Models\Category;

/**
 * The search topics of config/seo.php: which words describe a category, and
 * which categories a search query is about.
 */
class SearchTopics
{
    /** @var array<int, int|null>|null category id => parent id */
    private ?array $parents = null;

    /**
     * The topic of a category or its nearest ancestor that has one.
     *
     * @return array{label: string, terms: list<string>, intro: string, categories: list<int>}|null
     */
    public function forCategory(?int $categoryId): ?array
    {
        $byCategory = $this->topicsByCategory();
        $seen = [];
        while ($categoryId !== null && ! isset($seen[$categoryId])) {
            if (isset($byCategory[$categoryId])) {
                return $byCategory[$categoryId];
            }
            $seen[$categoryId] = true;
            $categoryId = $this->parents()[$categoryId] ?? null;
        }

        return null;
    }

    /**
     * Category ids (descendants included) whose topic matches the query, e.g.
     * "shlagbaumi", "smart lock" or "კამერა".
     *
     * @return list<int>
     */
    public function categoryIdsFor(string $query): array
    {
        $query = $this->normalize($query);
        if (mb_strlen($query) < 3) {
            return [];
        }

        $ids = [];
        foreach ((array) config('seo.topics', []) as $topic) {
            if (! $this->matches($query, $topic['terms'] ?? [])) {
                continue;
            }
            foreach ($topic['categories'] ?? [] as $categoryId) {
                array_push($ids, ...Category::descendantIds((int) $categoryId));
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Category id => intro text, for the categories a topic names (not their
     * descendants, so the same paragraph is not repeated on every
     * subcategory page). The SPA shows the same intro as the server snapshot.
     *
     * @return array<int, string>
     */
    public function introsByCategory(): array
    {
        $intros = [];
        foreach ($this->topicsByCategory() as $categoryId => $topic) {
            if (($topic['intro'] ?? '') !== '') {
                $intros[$categoryId] = $topic['intro'];
            }
        }

        return $intros;
    }

    /**
     * The intro of a category a topic names itself, or ''.
     */
    public function introFor(int $categoryId): string
    {
        return (string) ($this->topicsByCategory()[$categoryId]['intro'] ?? '');
    }

    /**
     * @param  list<string>  $terms
     */
    private function matches(string $query, array $terms): bool
    {
        foreach ($terms as $term) {
            $term = $this->normalize($term);
            // "ip camera hikvision" contains "camera"; "shlagb" starts "shlagbaumi".
            if (str_contains($query, $term) || (mb_strlen($query) >= 4 && str_starts_with($term, $query))) {
                return true;
            }
        }

        return false;
    }

    private function normalize(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', mb_strtolower($text, 'UTF-8')) ?? '');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function topicsByCategory(): array
    {
        $byCategory = [];
        foreach ((array) config('seo.topics', []) as $topic) {
            foreach ($topic['categories'] ?? [] as $categoryId) {
                $byCategory[(int) $categoryId] = $topic;
            }
        }

        return $byCategory;
    }

    /**
     * @return array<int, int|null>
     */
    private function parents(): array
    {
        return $this->parents ??= Category::query()->pluck('parent_id', 'id')
            ->map(fn ($parentId) => $parentId === null ? null : (int) $parentId)
            ->all();
    }
}
