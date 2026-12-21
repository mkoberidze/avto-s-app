<?php

namespace App\Services\PromoCodes;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\PromoCodeVisit;
use Illuminate\Support\Collection;

/**
 * Usage statistics per promo code. Revenue counts completed orders only.
 */
class PromoCodeStatistics
{
    /**
     * @param  Collection<int, PromoCode>  $promoCodes
     * @return array<int, array<string, int|float>> promo code id => statistics
     */
    public function forCodes(Collection $promoCodes): array
    {
        if ($promoCodes->isEmpty()) {
            return [];
        }

        $codes = $promoCodes->pluck('code')->all();
        $ids = $promoCodes->modelKeys();

        $placed = Order::query()
            ->whereIn('promo_code', $codes)
            ->selectRaw('promo_code, COUNT(*) AS order_count')
            ->groupBy('promo_code')
            ->toBase()
            ->get()
            ->keyBy('promo_code');
        $completed = Order::query()
            ->whereIn('promo_code', $codes)
            ->where('status', OrderStatus::Completed)
            ->selectRaw('promo_code, COUNT(*) AS order_count, SUM(total + promo_discount) AS gross_revenue, SUM(promo_discount) AS discount_total, SUM(total) AS net_revenue')
            ->groupBy('promo_code')
            ->toBase()
            ->get()
            ->keyBy('promo_code');
        $visits = PromoCodeVisit::query()
            ->whereIn('promo_code_id', $ids)
            ->selectRaw('promo_code_id, COUNT(*) AS visit_count')
            ->groupBy('promo_code_id')
            ->toBase()
            ->get()
            ->keyBy('promo_code_id');
        $conversions = Order::query()
            ->join('promo_code_visits', 'promo_code_visits.id', '=', 'orders.promo_visit_id')
            ->whereIn('promo_code_visits.promo_code_id', $ids)
            ->where('orders.status', OrderStatus::Completed)
            ->selectRaw('promo_code_visits.promo_code_id, COUNT(DISTINCT promo_code_visits.id) AS conversion_count')
            ->groupBy('promo_code_visits.promo_code_id')
            ->toBase()
            ->get()
            ->keyBy('promo_code_id');

        $statistics = [];
        foreach ($promoCodes as $promoCode) {
            $statistics[$promoCode->id] = $this->summarize(
                $placed->get($promoCode->code),
                $completed->get($promoCode->code),
                $visits->get($promoCode->id),
                $conversions->get($promoCode->id),
            );
        }

        return $statistics;
    }

    private function summarize(?object $placed, ?object $completed, ?object $visits, ?object $conversions): array
    {
        $visitCount = (int) ($visits->visit_count ?? 0);
        $completedCount = (int) ($completed->order_count ?? 0);
        $netRevenue = (float) ($completed->net_revenue ?? 0);
        $conversionCount = (int) ($conversions->conversion_count ?? 0);

        return [
            'link_visits' => $visitCount,
            'orders_placed' => (int) ($placed->order_count ?? 0),
            'orders_completed' => $completedCount,
            'revenue_before_discount' => round((float) ($completed->gross_revenue ?? 0), 2),
            'promo_discounts_given' => round((float) ($completed->discount_total ?? 0), 2),
            'net_revenue' => round($netRevenue, 2),
            'average_completed_order_value' => $completedCount > 0 ? round($netRevenue / $completedCount, 2) : 0,
            'link_conversions' => $conversionCount,
            'link_conversion_rate' => $visitCount > 0 ? round($conversionCount * 100 / $visitCount, 2) : 0,
        ];
    }
}
