<?php

namespace App\Http\Requests\Auth;

use App\Support\GeorgianPhone;
use Illuminate\Foundation\Http\FormRequest;

class VerifyOtpRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string'],
            'otp' => ['required', 'string'],
        ];
    }

    public function phone(): string
    {
        return GeorgianPhone::normalize($this->validated('phone'));
    }

    public function code(): string
    {
        return preg_replace('/\D+/', '', trim($this->validated('otp'))) ?? '';
    }
}
