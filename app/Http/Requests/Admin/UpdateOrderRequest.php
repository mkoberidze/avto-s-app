<?php

namespace App\Http\Requests\Admin;

use App\Enums\OrderStatus;
use App\Http\Requests\Concerns\UsesGenericValidationMessage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateOrderRequest extends FormRequest
{
    use UsesGenericValidationMessage;

    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(OrderStatus::class)],
            'admin_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (! $this->exists('status') && ! $this->exists('admin_note')) {
                    $validator->errors()->add('status', 'At least one of status or admin_note is required.');
                }
            },
        ];
    }

    /**
     * Validated changes; a blank note is stored as null.
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        $data = $this->validated();
        if (array_key_exists('admin_note', $data) && is_string($data['admin_note']) && trim($data['admin_note']) === '') {
            $data['admin_note'] = null;
        }

        return $data;
    }
}
