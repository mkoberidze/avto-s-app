<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\RequestOtpRequest;
use App\Http\Requests\Auth\VerifyOtpRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\PhoneLogin;
use App\Support\RateLimitResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    public function __construct(private readonly PhoneLogin $login) {}

    /**
     * Throttled by the "otp-request" limiter (routes/api.php).
     */
    public function requestOtp(RequestOtpRequest $request): JsonResponse
    {
        if (! $this->login->sendCode($request->phone())) {
            return response()->json(['message' => 'sms_failed'], 503);
        }

        return response()->json([
            'status' => 'ok',
            'expires_in' => PhoneLogin::CODE_TTL_MINUTES * 60,
        ]);
    }

    /**
     * Only failed attempts count against the "otp-verify" limiter; a
     * successful login resets it.
     */
    public function verifyOtp(VerifyOtpRequest $request): JsonResponse
    {
        $limit = RateLimiter::limiter('otp-verify')($request);
        if (RateLimiter::tooManyAttempts($limit->key, $limit->maxAttempts)) {
            return RateLimitResponse::make(RateLimiter::availableIn($limit->key));
        }

        $phone = $request->phone();
        $verification = $this->login->verify($phone, $request->code());
        if (! $verification->status) {
            RateLimiter::hit($limit->key, $limit->decaySeconds);

            return response()->json([
                'status' => 'error',
                'message' => $verification->message,
            ], 422);
        }

        RateLimiter::clear($limit->key);
        $user = $this->login->resolveUser($phone);

        return response()->json([
            'status' => 'ok',
            'message' => 'Authenticated',
            'token' => $this->login->issueToken($user),
            'user' => new UserResource($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'status' => 'ok',
            'message' => 'Logged out successfully',
        ]);
    }
}
