<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\Sms\SmsSender;
use App\Support\AdminPhones;
use App\Support\GeorgianPhone;
use Ichtrojan\Otp\Models\Otp as OtpModel;
use Ichtrojan\Otp\Otp;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Phone + SMS one-time-code login. Phones listed in config/admin.php become
 * admins on login. ADMIN_OTP, when set, is a fixed code for those phones only.
 */
class PhoneLogin
{
    public const CODE_TTL_MINUTES = 10;

    private const CODE_LENGTH = 6;

    public function __construct(private readonly SmsSender $sms) {}

    /**
     * Generates a code and texts it. On SMS failure the code is invalidated.
     */
    public function sendCode(string $phone): bool
    {
        $otp = (new Otp)->generate($phone, 'numeric', self::CODE_LENGTH, self::CODE_TTL_MINUTES);

        if ($this->sms->send($phone, (string) $otp->token)) {
            return true;
        }

        OtpModel::query()->where('identifier', $phone)->update(['valid' => false]);

        return false;
    }

    /**
     * @return object{status: bool, message?: string}
     */
    public function verify(string $phone, string $code): object
    {
        if ($this->matchesAdminOtp($phone, $code)) {
            return (object) ['status' => true];
        }

        return (new Otp)->validate($phone, $code);
    }

    /**
     * Finds the account for a phone (any stored format), or creates it, and
     * makes sure it has a role.
     */
    public function resolveUser(string $phone): User
    {
        $user = $this->findOrCreateUser($phone);

        if (AdminPhones::contains($phone) && ! $user->hasRole('admin')) {
            $user->assignRole(Role::findOrCreate('admin', 'web'));
        } elseif (! $user->hasRole('admin') && ! $user->hasRole('user')) {
            $user->assignRole(Role::findOrCreate('user', 'web'));
        }

        return $user;
    }

    public function issueToken(User $user): string
    {
        $minutes = (int) config('sanctum.expiration', 43200);
        $expiresAt = $minutes > 0 ? now()->addMinutes($minutes) : null;

        return $user->createToken('auth_token', ['*'], $expiresAt)->plainTextToken;
    }

    private function matchesAdminOtp(string $phone, string $code): bool
    {
        $adminOtp = preg_replace('/\D+/', '', (string) config('admin.otp')) ?? '';

        return $adminOtp !== ''
            && AdminPhones::contains($phone)
            && hash_equals($adminOtp, $code);
    }

    private function findOrCreateUser(string $phone): User
    {
        $matches = User::query()->whereIn('phone', GeorgianPhone::variants($phone))->get();
        $user = $matches->first(fn (User $candidate) => $candidate->phone === $phone)
            ?? $matches->first(fn (User $candidate) => $candidate->hasRole('admin'))
            ?? $matches->first();

        if (! $user) {
            try {
                return User::query()->create([
                    'phone' => $phone,
                    'name' => null,
                    'email' => $phone.'@example.local',
                    'password' => Hash::make(Str::random(32)),
                ]);
            } catch (UniqueConstraintViolationException $e) {
                return User::query()->where('phone', $phone)->first() ?? throw $e;
            }
        }

        // Move a legacy-format phone to the normalized form when it is free.
        if ($user->phone !== $phone && ! User::query()->where('phone', $phone)->whereKeyNot($user->id)->exists()) {
            try {
                $user->update(['phone' => $phone]);
            } catch (UniqueConstraintViolationException $e) {
                return User::query()->where('phone', $phone)->first() ?? throw $e;
            }
        }

        return $user;
    }
}
