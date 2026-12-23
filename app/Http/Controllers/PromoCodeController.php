<?php

namespace App\Http\Controllers;

use App\Http\Requests\RecordPromoCodeVisitRequest;
use App\Http\Resources\PromoCodeResource;
use App\Models\PromoCode;
use App\Models\PromoCodeVisit;
use Illuminate\Http\JsonResponse;

class PromoCodeController extends Controller
{
    public function show(string $code): JsonResponse|PromoCodeResource
    {
        $promoCode = PromoCode::findActiveByCode($code);

        return $promoCode ? new PromoCodeResource($promoCode) : $this->invalid();
    }

    /**
     * Records one visit per visitor key (for link conversion statistics).
     */
    public function visit(RecordPromoCodeVisitRequest $request, string $code): JsonResponse|PromoCodeResource
    {
        $promoCode = PromoCode::findActiveByCode($code);
        if (! $promoCode) {
            return $this->invalid();
        }

        PromoCodeVisit::record($promoCode, $request->validated('visitor_key'));

        return new PromoCodeResource($promoCode);
    }

    private function invalid(): JsonResponse
    {
        return response()->json(['message' => 'promo_code_invalid'], 404);
    }
}
