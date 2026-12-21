<?php

namespace App\Services\Sms;

use App\Support\GeorgianPhone;
use Illuminate\Support\Facades\Log;

/**
 * Local development driver (SMS_DRIVER=log): writes the message to the log.
 */
class LogSmsSender implements SmsSender
{
    public function send(string $phone, string $message): bool
    {
        Log::info('SMS', [
            'phone' => GeorgianPhone::normalize($phone),
            'message' => $message,
        ]);

        return true;
    }
}
