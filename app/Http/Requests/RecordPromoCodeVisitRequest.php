<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RecordPromoCodeVisitRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'visitor_key' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]+$/i'],
        ];
    }
}
