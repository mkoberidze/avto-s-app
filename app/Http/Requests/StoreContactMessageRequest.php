<?php

namespace App\Http\Requests;

use App\Support\GeorgianPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreContactMessageRequest extends FormRequest
{
    /**
     * Bots fill the hidden "website" field. They get a fake success.
     */
    public function isHoneypot(): bool
    {
        return trim((string) $this->input('website', '')) !== '';
    }

    public function rules(): array
    {
        if ($this->isHoneypot()) {
            return [];
        }

        return [
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string'],
            'email' => ['nullable', 'email'],
            'message' => ['required', 'string', 'min:5', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $phone = $this->input('phone');
                if (! $this->isHoneypot() && is_string($phone) && ! $validator->errors()->has('phone')
                    && ! GeorgianPhone::isValid($phone)) {
                    $validator->errors()->add('phone', 'Enter a Georgian mobile number.');
                }
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(): array
    {
        return [
            'name' => trim($this->validated('name')),
            'phone' => $this->phone(),
            'email' => $this->validated('email') ?: null,
            'message' => $this->validated('message'),
            'handled' => false,
            'ip' => $this->ip(),
        ];
    }

    public function phone(): string
    {
        return GeorgianPhone::normalize($this->validated('phone'));
    }
}
