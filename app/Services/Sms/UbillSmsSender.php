<?php

namespace App\Services\Sms;

use App\Support\GeorgianPhone;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class UbillSmsSender implements SmsSender
{
    private const ENDPOINT = 'https://api.ubill.dev/v1/sms/send';

    public function __construct(
        private readonly ?string $apiKey,
        private readonly ?string $brandId,
    ) {}

    public function send(string $phone, string $message): bool
    {
        if (! $this->apiKey || ! $this->brandId) {
            Log::warning('SMS not sent: UBILL_API_KEY or UBILL_BRAND_ID not configured');

            return false;
        }

        $number = ltrim(GeorgianPhone::normalize($phone), '+');

        try {
            $response = Http::timeout(5)->get(self::ENDPOINT, [
                'key' => $this->apiKey,
                'brandID' => $this->brandId,
                'numbers' => $number,
                'text' => $message,
                'stopList' => 'false',
            ]);
        } catch (Throwable $e) {
            // The API key travels in the query string, so keep it out of the log.
            Log::error('SMS send failed.', [
                'phone' => $number,
                'exception' => $e::class,
                'error' => str_replace($this->apiKey, '***', $e->getMessage()),
            ]);

            return false;
        }

        if (! $response->successful()) {
            Log::error('SMS send failed.', [
                'phone' => $number,
                'http_status' => $response->status(),
            ]);

            return false;
        }

        return true;
    }
}
