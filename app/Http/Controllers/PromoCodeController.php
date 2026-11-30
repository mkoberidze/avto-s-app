<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\PromoCode;
use App\Models\PromoCodeVisit;
use App\Support\PromoCodes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PromoCodeController extends Controller
{
    private const DURATIONS = [1, 3, 7, 8, 14, 30];

    public function index(): JsonResponse
    {
        $promoCodes = PromoCode::query()->orderByDesc('id')->get();
        $codeStrings = $promoCodes->pluck('code')->all();
        $codeIds = $promoCodes->pluck('id')->all();
        $placedOrders = $codeStrings === [] ? collect() : DB::table('orders')
            ->whereIn('promo_code', $codeStrings)
            ->selectRaw('promo_code, COUNT(*) AS order_count')
            ->groupBy('promo_code')
            ->get()
            ->keyBy('promo_code');
        $completedOrders = $codeStrings === [] ? collect() : DB::table('orders')
            ->whereIn('promo_code', $codeStrings)
            ->where('status', 'completed')
            ->selectRaw('promo_code, COUNT(*) AS order_count, SUM(total + promo_discount) AS gross_revenue, SUM(promo_discount) AS discount_total, SUM(total) AS net_revenue')
            ->groupBy('promo_code')
            ->get()
            ->keyBy('promo_code');
        $visits = $codeIds === [] ? collect() : PromoCodeVisit::query()
            ->whereIn('promo_code_id', $codeIds)
            ->selectRaw('promo_code_id, COUNT(*) AS visit_count')
            ->groupBy('promo_code_id')
            ->get()
            ->keyBy('promo_code_id');
        $conversions = $codeIds === [] ? collect() : DB::table('orders')
            ->join('promo_code_visits', 'promo_code_visits.id', '=', 'orders.promo_visit_id')
            ->whereIn('promo_code_visits.promo_code_id', $codeIds)
            ->where('orders.status', 'completed')
            ->selectRaw('promo_code_visits.promo_code_id, COUNT(DISTINCT promo_code_visits.id) AS conversion_count')
            ->groupBy('promo_code_visits.promo_code_id')
            ->get()
            ->keyBy('promo_code_id');

        return response()->json([
            'promo_codes' => $promoCodes->map(
                fn (PromoCode $promoCode) => array_merge($this->payload($promoCode), [
                    'statistics' => $this->statistics(
                        $placedOrders->get($promoCode->code),
                        $completedOrders->get($promoCode->code),
                        $visits->get($promoCode->id),
                        $conversions->get($promoCode->id),
                    ),
                ])
            )->values(),
            'durations' => self::DURATIONS,
            'brands' => Product::query()
                ->visible()
                ->whereNotNull('brand')
                ->where('brand', '!=', '')
                ->distinct()
                ->orderBy('brand')
                ->pluck('brand')
                ->values(),
            'visit_tracking_note' => 'Promotional link visits are tracked from this release onward; historical visit data is unavailable.',
        ]);
    }

    public function show(string $code): JsonResponse
    {
        $promoCode = PromoCodes::active($code);

        if (! $promoCode) {
            return response()->json(['message' => 'promo_code_invalid'], 404);
        }

        return response()->json($this->payload($promoCode));
    }

    public function visit(Request $request, string $code): JsonResponse
    {
        $data = $request->validate([
            'visitor_key' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]+$/i'],
        ]);
        $promoCode = PromoCodes::active($code);

        if (! $promoCode) {
            return response()->json(['message' => 'promo_code_invalid'], 404);
        }

        DB::table('promo_code_visits')->insertOrIgnore([
            'promo_code_id' => $promoCode->id,
            'visitor_key_hash' => hash('sha256', strtolower($data['visitor_key'])),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json($this->payload($promoCode));
    }

    public function store(Request $request): JsonResponse
    {
        $code = $request->input('code');
        if (is_string($code)) {
            $request->merge(['code' => strtoupper(trim($code))]);
        }
        $data = $request->validate([
            'code' => [
                'required',
                'string',
                'min:3',
                'max:32',
                'regex:/^[A-Z0-9_-]+$/',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (PromoCodes::isReserved((string) $value)) {
                        $fail('This code conflicts with a reserved application route.');
                    }
                },
                Rule::unique('promo_codes', 'code'),
            ],
            'discount_percent' => ['required', 'integer', 'min:1', 'max:90'],
            'duration_days' => ['required', 'integer', Rule::in(self::DURATIONS)],
            'applies_to' => ['required', Rule::in(['all', 'brands'])],
            'brands' => ['exclude_unless:applies_to,brands', 'required', 'array', 'min:1', 'max:100'],
            'brands.*' => [
                'required',
                'string',
                'max:120',
                'distinct',
                Rule::in(Product::query()
                    ->visible()
                    ->whereNotNull('brand')
                    ->where('brand', '!=', '')
                    ->distinct()
                    ->pluck('brand')
                    ->all()),
            ],
        ]);

        $startsAt = now();
        $promoCode = PromoCode::query()->create([
            'code' => $data['code'],
            'discount_percent' => $data['discount_percent'],
            'duration_days' => $data['duration_days'],
            'applies_to' => $data['applies_to'],
            'brands' => $data['applies_to'] === 'brands' ? $data['brands'] : null,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addDays($data['duration_days']),
            'is_active' => true,
        ]);

        return response()->json($this->payload($promoCode), 201);
    }

    public function end(int $id): JsonResponse
    {
        $promoCode = PromoCode::query()->findOrFail($id);
        $promoCode->is_active = false;
        $promoCode->ends_at = now();
        $promoCode->save();

        return response()->json($this->payload($promoCode->fresh()));
    }

    private function payload(PromoCode $promoCode): array
    {
        return [
            'id' => $promoCode->id,
            'code' => $promoCode->code,
            'discount_percent' => $promoCode->discount_percent,
            'duration_days' => $promoCode->duration_days,
            'applies_to' => $promoCode->applies_to ?: 'all',
            'brands' => $promoCode->applies_to === 'brands' ? ($promoCode->brands ?? []) : [],
            'starts_at' => $promoCode->starts_at->toISOString(),
            'ends_at' => $promoCode->ends_at->toISOString(),
            'ended_manually' => ! $promoCode->is_active,
            'is_active' => $promoCode->is_active
                && $promoCode->starts_at->lte(now())
                && $promoCode->ends_at->gt(now()),
        ];
    }

    private function statistics(
        ?object $placedOrders,
        ?object $completedOrders,
        ?object $visits,
        ?object $conversions,
    ): array {
        $visitCount = (int) ($visits->visit_count ?? 0);
        $completedCount = (int) ($completedOrders->order_count ?? 0);
        $netRevenue = (float) ($completedOrders->net_revenue ?? 0);
        $conversionCount = (int) ($conversions->conversion_count ?? 0);

        return [
            'link_visits' => $visitCount,
            'orders_placed' => (int) ($placedOrders->order_count ?? 0),
            'orders_completed' => $completedCount,
            'revenue_before_discount' => round((float) ($completedOrders->gross_revenue ?? 0), 2),
            'promo_discounts_given' => round((float) ($completedOrders->discount_total ?? 0), 2),
            'net_revenue' => round($netRevenue, 2),
            'average_completed_order_value' => $completedCount > 0
                ? round($netRevenue / $completedCount, 2)
                : 0,
            'link_conversions' => $conversionCount,
            'link_conversion_rate' => $visitCount > 0
                ? round($conversionCount * 100 / $visitCount, 2)
                : 0,
        ];
    }
}
