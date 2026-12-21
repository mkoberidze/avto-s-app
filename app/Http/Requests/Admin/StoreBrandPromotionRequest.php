<?php

namespace App\Http\Requests\Admin;

use App\Models\BrandPromotion;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBrandPromotionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'brand' => ['required', 'string', Rule::in(Product::brandNames(visibleOnly: false)->all())],
            'discount_percent' => ['required', 'integer', 'min:1', 'max:90'],
            'duration_days' => ['required', 'integer', Rule::in(BrandPromotion::DURATIONS)],
        ];
    }
}
