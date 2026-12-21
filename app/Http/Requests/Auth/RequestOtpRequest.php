<?php

namespace App\Http\Requests\Auth;

use App\Support\GeorgianPhone;
use Illuminate\Foundation\Http\FormRequest;

class RequestOtpRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string'],
        ];
    }

    public function phone(): string
    {
        return GeorgianPhone::normalize($this->validated('phone'));
    }
}
