<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\RejectsUnknownFields;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCategoryRequest extends FormRequest
{
    use RejectsUnknownFields;

    protected function allowedFields(): array
    {
        return ['is_hidden', 'nav_order'];
    }

    protected function unknownFieldsMessage(): string
    {
        return 'Only is_hidden and nav_order can be updated.';
    }

    public function rules(): array
    {
        return [
            'is_hidden' => ['sometimes', 'boolean'],
            'nav_order' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ];
    }
}
