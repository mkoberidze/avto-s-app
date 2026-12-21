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

    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }
}
