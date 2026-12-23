<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use App\Models\PromoCode;
use App\Support\PromoCodes;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePromoCodeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $code = $this->input('code');
        if (is_string($code)) {
            $this->merge(['code' => PromoCode::normalizeCode($code)]);
        }
    }

    public function rules(): array
    {
        return [
            'code' => [
                'required',
                'string',
                'min:3',
                'max:32',
                'regex:/^[A-Z0-9_-]+$/',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (PromoCodes::isReserved((string) $value)) {
                        $fail('This code conflicts with a reserved application route.');
                    }
                },
                Rule::unique('promo_codes', 'code'),
            ],
            'discount_percent' => ['required', 'integer', 'min:1', 'max:90'],
            'duration_days' => ['required', 'integer', Rule::in(PromoCode::DURATIONS)],
            'applies_to' => ['required', Rule::in([PromoCode::APPLIES_TO_ALL, PromoCode::APPLIES_TO_BRANDS])],
            'brands' => ['exclude_unless:applies_to,brands', 'required', 'array', 'min:1', 'max:100'],
            'brands.*' => ['required', 'string', 'max:120', 'distinct', Rule::in(Product::brandNames()->all())],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(): array
    {
        $data = $this->validated();

        return [
            'code' => $data['code'],
            'discount_percent' => $data['discount_percent'],
            'applies_to' => $data['applies_to'],
            'brands' => $data['applies_to'] === PromoCode::APPLIES_TO_BRANDS ? $data['brands'] : null,
            ...PromoCode::windowFor((int) $data['duration_days']),
        ];
    }
}
