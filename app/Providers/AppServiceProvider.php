<?php

namespace App\Providers;

use App\Models\Product;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsSender;
use App\Services\Sms\UbillSmsSender;
use App\Support\GeorgianPhone;
use App\Support\RateLimitResponse;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Resolved per use, so a runtime change of services.sms_driver applies.
        $this->app->bind(SmsSender::class, function () {
            return config('services.sms_driver', 'ubill') === 'log'
                ? new LogSmsSender
                : new UbillSmsSender(config('services.ubill.api_key'), config('services.ubill.brand_id'));
        });
    }

    public function boot(): void
    {
        Schema::defaultStringLength(191);
        JsonResource::withoutWrapping();

        // Storefront product pages only resolve visible products (404 otherwise).
        Route::bind('visibleProduct', fn (string $id) => Product::query()->visible()->findOrFail($id));

        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        $tooMany = fn (Request $request, array $headers) => RateLimitResponse::make((int) $headers['Retry-After'], $headers);

        // OTP SMS: 1/minute and 5/hour per phone, 20/hour per IP.
        RateLimiter::for('otp-request', function (Request $request) use ($tooMany) {
            $phone = $request->input('phone');
            if (! is_string($phone) || trim($phone) === '') {
                return Limit::none(); // Let validation answer with 422.
            }
            $phone = GeorgianPhone::normalize($phone);

            return [
                Limit::perMinute(1)->by('phone:'.$phone)->response($tooMany),
                Limit::perHour(5)->by('phone-hour:'.$phone)->response($tooMany),
                Limit::perHour(20)->by('ip:'.$request->ip())->response($tooMany),
            ];
        });

        // OTP verification: 5 failed attempts per phone per 10 minutes. Applied
        // by AuthController so only failures count and a success resets it.
        RateLimiter::for('otp-verify', fn (Request $request) => Limit::perMinutes(10, 5)
            ->by('otp-verify:'.GeorgianPhone::normalize((string) $request->input('phone'))));

        // Contact form: 5/hour per IP and 3/hour per phone. Requests with an
        // invalid phone are left to validation; honeypot hits count per IP.
        RateLimiter::for('contact', function (Request $request) use ($tooMany) {
            $ipLimit = Limit::perHour(5)->by('ip:'.$request->ip())->response($tooMany);
            if (trim((string) $request->input('website', '')) !== '') {
                return $ipLimit;
            }

            $phone = $request->input('phone');
            if (! is_string($phone) || ! GeorgianPhone::isValid($phone)) {
                return Limit::none();
            }

            return [
                $ipLimit,
                Limit::perHour(3)->by('phone:'.GeorgianPhone::normalize($phone))->response($tooMany),
            ];
        });
    }
}
