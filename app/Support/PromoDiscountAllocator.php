<?php

namespace App\Support;

class PromoDiscountAllocator
{
    /**
     * @param  array<int, int>  $lineTotalsCents
     * @return array<int, int>
     */
    public static function allocate(array $lineTotalsCents, int $discountPercent): array
    {
        $totalCents = array_sum($lineTotalsCents);
        $targetCents = intdiv($totalCents * $discountPercent + 50, 100);
        $allocations = [];
        $remainders = [];
        $allocatedCents = 0;

        foreach ($lineTotalsCents as $index => $lineTotalCents) {
            $numerator = $lineTotalCents * $discountPercent;
            $allocations[$index] = intdiv($numerator, 100);
            $remainders[$index] = $numerator % 100;
            $allocatedCents += $allocations[$index];
        }

        $order = array_keys($lineTotalsCents);
        usort($order, fn (int $left, int $right) => $remainders[$right] <=> $remainders[$left] ?: $left <=> $right);

        for ($remaining = $targetCents - $allocatedCents, $i = 0; $remaining > 0; $remaining--, $i++) {
            $allocations[$order[$i]]++;
        }

        ksort($allocations);

        return $allocations;
    }
}
