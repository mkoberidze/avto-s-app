<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromoCodeVisit extends Model
{
    protected $fillable = [
        'promo_code_id',
        'visitor_key_hash',
    ];

    public static function hashVisitorKey(string $visitorKey): string
    {
        return hash('sha256', strtolower($visitorKey));
    }

    /**
     * Records one visit per visitor key; repeats are ignored.
     */
    public static function record(PromoCode $promoCode, string $visitorKey): void
    {
        static::query()->insertOrIgnore([
            'promo_code_id' => $promoCode->id,
            'visitor_key_hash' => static::hashVisitorKey($visitorKey),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }
}
