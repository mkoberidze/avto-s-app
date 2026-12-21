<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\Paginates;
use Illuminate\Foundation\Http\FormRequest;

class ListMessagesRequest extends FormRequest
{
    use Paginates;

    public function rules(): array
    {
        return [
            ...$this->paginationRules(),
            'handled' => ['nullable', 'string'],
        ];
    }

    /**
     * null = all messages; "all" and "" also mean no filter.
     */
    public function handled(): ?bool
    {
        $handled = $this->validated('handled');

        return $handled === null || $handled === '' || $handled === 'all' ? null : $this->boolean('handled');
    }
}
