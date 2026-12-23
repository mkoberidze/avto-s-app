<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Order extends Model
{
    protected $fillable = [
        'user_id',
        'status',
        'customer_name',
        'phone',
        'address',
        'comment',
        'attachment_url',
        'attachment_path',
        'attachment_name',
        'total',
        'promo_code',
        'promo_visit_id',
        'promo_discount',
        'client_token',
        'admin_note',
        // Kept fillable so imported/seeded orders can carry their original timestamps.
        'created_at',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'total' => 'decimal:2',
            'promo_discount' => 'decimal:2',
        ];
    }

    protected function number(): Attribute
    {
        return Attribute::get(fn () => 'SO-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT));
    }

    /**
     * Matches customer name or phone (contains), or the order id given as
     * "123" or "SO-00123".
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $pattern = Like::contains($term);
        $id = null;
        if (preg_match('/^SO-?0*(\d+)$/i', $term, $match)) {
            $id = (int) $match[1];
        } elseif (preg_match('/^\d+$/', $term)) {
            $id = (int) $term;
        }

        return $query->where(function (Builder $inner) use ($pattern, $id) {
            $inner->whereRaw("customer_name LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("phone LIKE ? ESCAPE '!'", [$pattern]);
            if ($id) {
                $inner->orWhere('id', $id);
            }
        });
    }

    public function scopeCreatedFrom(Builder $query, Carbon $from): Builder
    {
        return $query->where('created_at', '>=', $from);
    }

    public function scopeCreatedBefore(Builder $query, Carbon $until): Builder
    {
        return $query->where('created_at', '<', $until);
    }

    public function scopeWithStatus(Builder $query, OrderStatus $status): Builder
    {
        return $query->where('status', $status);
    }

    /**
     * Number of orders per status, every status present (zero-filled).
     *
     * @param  Builder<Order>|null  $query  optional pre-filtered query
     * @return array<string, int>
     */
    public static function countByStatus(?Builder $query = null): array
    {
        $counts = ($query ? clone $query : static::query())
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->toBase()
            ->pluck('aggregate', 'status');

        $result = [];
        foreach (OrderStatus::values() as $status) {
            $result[$status] = (int) $counts->get($status, 0);
        }

        return $result;
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function promoVisit(): BelongsTo
    {
        return $this->belongsTo(PromoCodeVisit::class, 'promo_visit_id');
    }
}
