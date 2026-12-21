<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\Paginates;
use Illuminate\Foundation\Http\FormRequest;

class ListProductsRequest extends FormRequest
{
    use Paginates;

    public function rules(): array
    {
        return [
            ...$this->paginationRules(),
            'q' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer'],
            'brand' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string'],
            'sort' => ['nullable', 'string'],
        ];
    }
}
