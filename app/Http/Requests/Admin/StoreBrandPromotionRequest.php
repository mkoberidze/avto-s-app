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

    /**
     * Attributes to update on the brand's promotion (the brand is the key).
     *
     * @return array<string, mixed>
     */
    public function toAttributes(): array
    {
        $data = $this->validated();

        return ['discount_percent' => $data['discount_percent'], ...BrandPromotion::windowFor((int) $data['duration_days'])];
    }
}
