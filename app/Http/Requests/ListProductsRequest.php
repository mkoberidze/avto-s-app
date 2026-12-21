<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\Paginates;
use Illuminate\Foundation\Http\FormRequest;

class ListProductsRequest extends FormRequest
{
    use Paginates;

    public const MAX_IDS = 100;

    protected function prepareForValidation(): void
    {
        // ?brand=X and ?brand[]=X are both accepted.
        $brand = $this->query('brand');
        if (is_string($brand)) {
            $this->merge(['brand' => $brand === '' ? null : [$brand]]);
        }
    }

    public function rules(): array
    {
        return [
            ...$this->paginationRules(),
            'q' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer'],
            'brand' => ['nullable', 'array'],
            'brand.*' => ['string', 'max:255'],
            'min_price' => ['nullable', 'numeric'],
            'max_price' => ['nullable', 'numeric'],
            'sort' => ['nullable', 'string'],
            'ids' => ['nullable', 'array', 'max:'.self::MAX_IDS],
            'ids.*' => ['integer'],
        ];
    }

    /**
     * @return list<int>|null
     */
    public function ids(): ?array
    {
        $ids = $this->validated('ids');

        return is_array($ids) ? array_values(array_unique(array_map('intval', $ids))) : null;
    }
}
