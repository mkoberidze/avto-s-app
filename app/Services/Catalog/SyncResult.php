<?php

namespace App\Services\Catalog;

/**
 * Outcome of a catalog sync run plus the human-readable lines it produced
 * (printed by the artisan command, returned by the admin endpoint).
 */
final class SyncResult
{
    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    public const ALREADY_RUNNING = 'already_running';

    /**
     * @param  list<array{level: string, text: string}>  $lines  level: info|warn|error
     */
    public function __construct(
        public readonly string $status,
        public readonly array $lines,
    ) {}

    public function succeeded(): bool
    {
        return $this->status === self::SUCCEEDED;
    }

    public function alreadyRunning(): bool
    {
        return $this->status === self::ALREADY_RUNNING;
    }

    public function output(): string
    {
        return trim(implode("\n", array_column($this->lines, 'text')));
    }
}
