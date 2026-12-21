<?php

namespace App\Models;

use App\Models\Concerns\HasActiveWindow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PromoCode extends Model
{
    use HasActiveWindow;

    public const APPLIES_TO_ALL = 'all';

    public const APPLIES_TO_BRANDS = 'brands';

    protected $fillable = [
        'code',
        'discount_percent',
        'duration_days',
        'applies_to',
        'brands',
        'starts_at',
        'ends_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'discount_percent' => 'integer',
            'duration_days' => 'integer',
            'brands' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public static function normalizeCode(string $code): string
    {
        return strtoupper(trim($code));
    }

    public static function findActiveByCode(string $code): ?self
    {
        return static::query()->active()->where('code', static::normalizeCode($code))->first();
    }

    public function visits(): HasMany
    {
        return $this->hasMany(PromoCodeVisit::class);
    }

    public function appliesToBrand(?string $brand): bool
    {
        return $this->applies_to === self::APPLIES_TO_ALL
            || ($brand !== null && in_array($brand, $this->brands ?? [], true));
    }
}
