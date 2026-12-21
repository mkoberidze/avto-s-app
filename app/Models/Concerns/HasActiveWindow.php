<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * A record that is live while is_active and starts_at <= now < ends_at
 * (brand promotions and promo codes).
 */
trait HasActiveWindow
{
    /**
     * Durations (in days) an admin can pick when starting a promotion or promo code.
     */
    public const DURATIONS = [1, 3, 7, 8, 14, 30];

    public function scopeActive(Builder $query): Builder
    {
        $now = now();

        return $query->where($this->qualifyColumn('is_active'), true)
            ->where($this->qualifyColumn('starts_at'), '<=', $now)
            ->where($this->qualifyColumn('ends_at'), '>', $now);
    }

    public function isCurrentlyActive(): bool
    {
        $now = now();

        return (bool) $this->is_active
            && $this->starts_at->lte($now)
            && $this->ends_at->gt($now);
    }

    /**
     * @return array{starts_at: \Illuminate\Support\Carbon, ends_at: \Illuminate\Support\Carbon, duration_days: int, is_active: bool}
     */
    public static function windowFor(int $durationDays): array
    {
        $startsAt = now();

        return [
            'duration_days' => $durationDays,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addDays($durationDays),
            'is_active' => true,
        ];
    }

    public function endNow(): void
    {
        $this->is_active = false;
        $this->ends_at = now();
        $this->save();
    }
}
