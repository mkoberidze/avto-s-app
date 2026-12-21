<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UploadFaviconRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'favicon' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,gif,svg,webp,ico', 'max:5120'],
        ];
    }
}
