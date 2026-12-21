<?php

namespace App\Http\Resources;

use App\Models\PromoCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PromoCode */
class PromoCodeResource extends JsonResource
{
    /**
     * @param  array<string, int|float>|null  $statistics  admin listing only
     */
    public function __construct(PromoCode $resource, protected ?array $statistics = null)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'discount_percent' => $this->discount_percent,
            'duration_days' => $this->duration_days,
            'applies_to' => $this->applies_to ?: PromoCode::APPLIES_TO_ALL,
            'brands' => $this->applies_to === PromoCode::APPLIES_TO_BRANDS ? ($this->brands ?? []) : [],
            'starts_at' => $this->starts_at->toISOString(),
            'ends_at' => $this->ends_at->toISOString(),
            'ended_manually' => ! $this->is_active,
            'is_active' => $this->isCurrentlyActive(),
            'statistics' => $this->when($this->statistics !== null, fn () => $this->statistics),
        ];
    }
}
