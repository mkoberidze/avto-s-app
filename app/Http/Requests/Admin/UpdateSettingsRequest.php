<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\RejectsUnknownFields;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingsRequest extends FormRequest
{
    use RejectsUnknownFields;

    protected function allowedFields(): array
    {
        return array_keys($this->rules());
    }

    protected function unknownFieldsMessage(): string
    {
        return 'Unexpected settings keys.';
    }

    public function rules(): array
    {
        return [
            'logo_url' => ['nullable', 'string', 'max:2048'],
            'favicon_url' => ['nullable', 'string', 'max:2048'],
            'store_name' => ['nullable', 'string', 'max:120'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'delivery_note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
