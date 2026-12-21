<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePromoCodeRequest;
use App\Http\Resources\PromoCodeResource;
use App\Models\Product;
use App\Models\PromoCode;
use App\Services\PromoCodes\PromoCodeStatistics;
use Illuminate\Http\JsonResponse;

class PromoCodeController extends Controller
{
    public function index(PromoCodeStatistics $statistics): JsonResponse
    {
        $promoCodes = PromoCode::query()->orderByDesc('id')->get();
        $stats = $statistics->forCodes($promoCodes);

        return response()->json([
            'promo_codes' => $promoCodes->map(fn (PromoCode $promoCode) => new PromoCodeResource($promoCode, $stats[$promoCode->id]))->values(),
            'durations' => PromoCode::DURATIONS,
            'brands' => Product::brandNames(),
            'visit_tracking_note' => 'Promotional link visits are tracked from this release onward; historical visit data is unavailable.',
        ]);
    }

    public function store(StorePromoCodeRequest $request): JsonResponse
    {
        $data = $request->validated();
        $promoCode = PromoCode::query()->create([
            'code' => $data['code'],
            'discount_percent' => $data['discount_percent'],
            'applies_to' => $data['applies_to'],
            'brands' => $data['applies_to'] === PromoCode::APPLIES_TO_BRANDS ? $data['brands'] : null,
            ...PromoCode::windowFor((int) $data['duration_days']),
        ]);

        return (new PromoCodeResource($promoCode))->response()->setStatusCode(201);
    }

    public function end(PromoCode $promoCode): PromoCodeResource
    {
        $promoCode->endNow();

        return new PromoCodeResource($promoCode->refresh());
    }
}
