<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

class RateLimitResponse
{
    /**
     * The API's 429 body: {"message": "too_many_attempts", "retry_after": <seconds>}.
     *
     * @param  array<string, mixed>  $headers
     */
    public static function make(int $retryAfter, array $headers = []): JsonResponse
    {
        return response()->json([
            'message' => 'too_many_attempts',
            'retry_after' => $retryAfter,
        ], 429, array_merge($headers, ['Retry-After' => (string) $retryAfter]));
    }
}
