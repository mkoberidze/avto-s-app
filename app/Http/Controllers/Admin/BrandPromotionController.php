<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBrandPromotionRequest;
use App\Http\Resources\Admin\BrandPromotionResource;
use App\Models\BrandPromotion;
use App\Models\Product;
use Illuminate\Http\JsonResponse;

class BrandPromotionController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'brands' => Product::brandNames(visibleOnly: false),
            'promotions' => BrandPromotionResource::collection(BrandPromotion::query()->orderBy('brand')->get()),
            'durations' => BrandPromotion::DURATIONS,
        ]);
    }

    /**
     * Starts (or restarts) the promotion for a brand. One promotion per brand,
     * so this always answers 200.
     */
    public function store(StoreBrandPromotionRequest $request): JsonResponse
    {
        $promotion = BrandPromotion::query()->updateOrCreate(
            ['brand' => $request->validated('brand')],
            $request->toAttributes()
        );

        return (new BrandPromotionResource($promotion))->response()->setStatusCode(200);
    }

    public function end(BrandPromotion $promotion): BrandPromotionResource
    {
        $promotion->endNow();

        return new BrandPromotionResource($promotion->refresh());
    }
}
