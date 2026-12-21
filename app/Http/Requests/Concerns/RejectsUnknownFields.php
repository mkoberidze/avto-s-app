<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Rejects a request that sends any field outside allowedFields(), before
 * validation runs: 422 {"message": unknownFieldsMessage(), "fields": [...]}.
 */
trait RejectsUnknownFields
{
    /**
     * @return list<string>
     */
    abstract protected function allowedFields(): array;

    abstract protected function unknownFieldsMessage(): string;

    protected function prepareForValidation(): void
    {
        $unknown = array_values(array_diff(array_keys($this->all()), $this->allowedFields()));

        if ($unknown !== []) {
            throw new HttpResponseException(response()->json([
                'message' => $this->unknownFieldsMessage(),
                'fields' => $unknown,
            ], 422));
        }
    }
}
