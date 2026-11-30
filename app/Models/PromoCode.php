<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PromoCode extends Model
{
    protected $guarded = [];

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

    public function appliesToBrand(?string $brand): bool
    {
        return $this->applies_to === 'all'
            || ($brand !== null && in_array($brand, $this->brands ?? [], true));
    }
}
