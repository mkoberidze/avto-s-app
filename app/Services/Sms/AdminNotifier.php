<?php

namespace App\Services\Sms;

use App\Models\Setting;
use App\Models\User;
use App\Support\GeorgianPhone;
use Illuminate\Support\Facades\Log;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Sends shop notifications (new order, new contact message) by SMS to every
 * admin, the extra SMS_NOTIFY_PHONES and the shop phone from settings.
 */
class AdminNotifier
{
    public function __construct(private readonly SmsSender $sms) {}

    /**
     * Sends after the HTTP response has been flushed to the client, so a slow
     * or failing SMS gateway never delays or fails the request. There is no
     * queue worker in production, so this replaces a queued job.
     */
    public function notifyAfterResponse(string $message): void
    {
        defer(fn () => $this->notify($message));
    }

    public function notify(string $message): void
    {
        foreach ($this->recipients() as $phone) {
            try {
                $this->sms->send($phone, $message);
            } catch (Throwable $e) {
                Log::error('Admin SMS notification failed.', ['phone' => $phone, 'exception' => $e]);
            }
        }
    }

    /**
     * Valid, normalized, de-duplicated Georgian numbers.
     *
     * @return list<string>
     */
    public function recipients(): array
    {
        $phones = User::role('admin')->whereNotNull('phone')->pluck('phone')->all();
        $phones = array_merge($phones, (array) config('services.sms_notify_phones', []));
        $phones[] = Setting::get('phone');

        $recipients = [];
        foreach ($phones as $phone) {
            if (! is_string($phone) || $phone === '') {
                continue;
            }
            $normalized = GeorgianPhone::normalize($phone);
            if (GeorgianPhone::isValid($normalized)) {
                $recipients[$normalized] = $normalized;
            }
        }

        return array_values($recipients);
    }
}
