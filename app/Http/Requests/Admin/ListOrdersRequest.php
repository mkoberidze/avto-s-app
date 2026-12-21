<?php

namespace App\Http\Requests\Admin;

use App\Enums\OrderStatus;
use App\Http\Requests\Concerns\Paginates;
use App\Http\Requests\Concerns\UsesGenericValidationMessage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ListOrdersRequest extends FormRequest
{
    use Paginates, UsesGenericValidationMessage;

    public function rules(): array
    {
        return [
            ...$this->paginationRules(),
            'status' => ['nullable', Rule::enum(OrderStatus::class)],
            'q' => ['nullable', 'string', 'max:255'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'status' => 'invalid',
        ];
    }

    public function status(): ?OrderStatus
    {
        $status = $this->validated('status');

        return $status === null || $status === '' ? null : OrderStatus::from($status);
    }

    public function search(): ?string
    {
        $q = trim((string) $this->validated('q'));

        return $q === '' ? null : $q;
    }

    /**
     * Start of date_from (inclusive).
     */
    public function from(): ?Carbon
    {
        $date = $this->validated('date_from');

        return $date ? Carbon::parse($date)->startOfDay() : null;
    }

    /**
     * Start of the day after date_to (exclusive).
     */
    public function until(): ?Carbon
    {
        $date = $this->validated('date_to');

        return $date ? Carbon::parse($date)->addDay()->startOfDay() : null;
    }
}
