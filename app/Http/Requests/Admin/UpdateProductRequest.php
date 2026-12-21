<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\RejectsUnknownFields;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductRequest extends FormRequest
{
    use RejectsUnknownFields;

    protected function allowedFields(): array
    {
        return ['is_hidden', 'is_featured'];
    }

    protected function unknownFieldsMessage(): string
    {
        return 'Only is_hidden and is_featured can be updated.';
    }

    public function rules(): array
    {
        return [
            'is_hidden' => ['sometimes', 'boolean'],
            'is_featured' => ['sometimes', 'boolean'],
        ];
    }
}
