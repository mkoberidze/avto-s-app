<?php

namespace App\Services\Sms;

interface SmsSender
{
    /**
     * Sends one SMS. Returns false (and logs why) when it could not be sent;
     * never throws.
     */
    public function send(string $phone, string $message): bool;
}
