<?php

namespace Tests\Feature\Contract;

use App\Models\User;
use Ichtrojan\Otp\Models\Otp as OtpModel;
use Ichtrojan\Otp\Otp;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Contract for /api/auth/* and /api/user.
 */
class AuthContractTest extends ContractTestCase
{
    private const PHONE = '+995555111222';

    public function test_otp_request_success_and_validation_shapes(): void
    {
        $this->fakeSms();

        $this->postJson('/api/auth/otp/request', ['phone' => '555 11 12 22'])
            ->assertOk()
            ->assertExactJson(['status' => 'ok', 'expires_in' => 600]);

        // Phone is normalized before the OTP is stored.
        $this->assertTrue(OtpModel::query()->where('identifier', self::PHONE)->exists());

        $this->assertValidationShape($this->postJson('/api/auth/otp/request', []), ['phone']);
    }

    public function test_otp_request_429_shape(): void
    {
        $this->fakeSms();
        $this->postJson('/api/auth/otp/request', ['phone' => self::PHONE])->assertOk();

        $response = $this->postJson('/api/auth/otp/request', ['phone' => self::PHONE])
            ->assertStatus(429)
            ->assertJsonStructure(['message', 'retry_after'])
            ->assertJsonPath('message', 'too_many_attempts');
        $this->assertIsInt($response->json('retry_after'));
        $this->assertSame((string) $response->json('retry_after'), $response->headers->get('Retry-After'));
    }

    public function test_otp_verify_success_exact_shape(): void
    {
        $otp = (new Otp())->generate(self::PHONE, 'numeric', 6, 10);

        $response = $this->postJson('/api/auth/otp/verify', ['phone' => self::PHONE, 'otp' => (string) $otp->token])
            ->assertOk()
            ->assertJsonStructure(['status', 'message', 'token', 'user' => ['id', 'phone', 'name', 'role']]);

        $json = $response->json();
        $this->assertSame(['status', 'message', 'token', 'user'], array_keys($json));
        $this->assertSame('ok', $json['status']);
        $this->assertSame('Authenticated', $json['message']);
        $this->assertIsString($json['token']);
        $this->assertMatchesRegularExpression('/^\d+\|.+$/', $json['token']);
        $this->assertSame([
            'id' => User::query()->where('phone', self::PHONE)->value('id'),
            'phone' => self::PHONE,
            'name' => null,
            'role' => 'user',
        ], $json['user']);
    }

    public function test_otp_verify_error_shapes(): void
    {
        $this->assertValidationShape($this->postJson('/api/auth/otp/verify', []), ['phone', 'otp']);

        // Wrong code: 422 with status/message (not the Laravel validation shape).
        $this->postJson('/api/auth/otp/verify', ['phone' => self::PHONE, 'otp' => '000000'])
            ->assertStatus(422)
            ->assertExactJson(['status' => 'error', 'message' => 'OTP does not exist']);
    }

    public function test_otp_verify_rate_limit_429_shape(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/otp/verify', ['phone' => self::PHONE, 'otp' => '000000'])->assertStatus(422);
        }

        $this->postJson('/api/auth/otp/verify', ['phone' => self::PHONE, 'otp' => '000000'])
            ->assertStatus(429)
            ->assertJsonPath('message', 'too_many_attempts')
            ->assertJsonStructure(['message', 'retry_after']);
    }

    public function test_otp_cannot_be_reused(): void
    {
        $otp = (new Otp())->generate(self::PHONE, 'numeric', 6, 10);

        $this->postJson('/api/auth/otp/verify', ['phone' => self::PHONE, 'otp' => (string) $otp->token])->assertOk();

        $this->postJson('/api/auth/otp/verify', ['phone' => self::PHONE, 'otp' => (string) $otp->token])
            ->assertStatus(422)
            ->assertExactJson(['status' => 'error', 'message' => 'OTP is not valid']);
    }

    public function test_otp_expires_after_ten_minutes(): void
    {
        $otp = (new Otp())->generate(self::PHONE, 'numeric', 6, 10);

        $this->travel(11)->minutes();

        $this->postJson('/api/auth/otp/verify', ['phone' => self::PHONE, 'otp' => (string) $otp->token])
            ->assertStatus(422)
            ->assertExactJson(['status' => 'error', 'message' => 'OTP Expired']);
        $this->assertDatabaseMissing('users', ['phone' => self::PHONE]);
    }

    public function test_otp_still_valid_just_before_expiry(): void
    {
        $otp = (new Otp())->generate(self::PHONE, 'numeric', 6, 10);

        $this->travel(9)->minutes();

        $this->postJson('/api/auth/otp/verify', ['phone' => self::PHONE, 'otp' => (string) $otp->token])->assertOk();
    }

    public function test_requesting_a_new_otp_invalidates_the_previous_one(): void
    {
        $first = (new Otp())->generate(self::PHONE, 'numeric', 6, 10);
        $second = (new Otp())->generate(self::PHONE, 'numeric', 6, 10);

        if ((string) $first->token !== (string) $second->token) {
            $this->postJson('/api/auth/otp/verify', ['phone' => self::PHONE, 'otp' => (string) $first->token])
                ->assertStatus(422);
        }
        $this->postJson('/api/auth/otp/verify', ['phone' => self::PHONE, 'otp' => (string) $second->token])->assertOk();
    }

    public function test_get_user_and_patch_user_exact_shapes(): void
    {
        $user = $this->actingAsUser();

        $this->getJson('/api/user')
            ->assertOk()
            ->assertExactJson([
                'status' => 'ok',
                'user' => ['id' => $user->id, 'phone' => '+995555000002', 'name' => 'Nika', 'role' => 'user'],
            ]);

        $this->patchJson('/api/user', ['name' => '  Giorgi  '])
            ->assertOk()
            ->assertExactJson([
                'status' => 'ok',
                'user' => ['id' => $user->id, 'phone' => '+995555000002', 'name' => 'Giorgi', 'role' => 'user'],
            ]);

        $this->assertValidationShape($this->patchJson('/api/user', ['name' => '   ']), ['name']);
        $this->assertValidationShape($this->patchJson('/api/user', ['name' => str_repeat('a', 101)]), ['name']);
    }

    public function test_admin_role_is_reported_on_user_payload(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.role', 'admin');
    }

    public function test_guest_gets_401_on_authenticated_user_routes(): void
    {
        $this->getJson('/api/user')->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
        $this->patchJson('/api/user', ['name' => 'X'])->assertUnauthorized();
        $this->postJson('/api/auth/logout')->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_logout_revokes_the_bearer_token(): void
    {
        $otp = (new Otp())->generate(self::PHONE, 'numeric', 6, 10);
        $token = $this->postJson('/api/auth/otp/verify', ['phone' => self::PHONE, 'otp' => (string) $otp->token])
            ->assertOk()
            ->json('token');
        $headers = ['Authorization' => 'Bearer '.$token];

        $this->getJson('/api/user', $headers)->assertOk();
        $this->assertSame(1, PersonalAccessToken::query()->count());

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/logout', [], $headers)
            ->assertOk()
            ->assertExactJson(['status' => 'ok', 'message' => 'Logged out successfully']);

        $this->assertSame(0, PersonalAccessToken::query()->count());

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/user', $headers)->assertUnauthorized();
    }

    public function test_logout_only_revokes_the_current_token(): void
    {
        $user = $this->makeUser(self::PHONE);
        $tokenA = $user->createToken('auth_token')->plainTextToken;
        $tokenB = $user->createToken('auth_token')->plainTextToken;

        $this->postJson('/api/auth/logout', [], ['Authorization' => 'Bearer '.$tokenA])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/user', ['Authorization' => 'Bearer '.$tokenB])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/user', ['Authorization' => 'Bearer '.$tokenA])->assertUnauthorized();
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = $this->makeUser(self::PHONE);
        $token = $user->createToken('auth_token', ['*'], now()->addMinute())->plainTextToken;

        $this->getJson('/api/user', ['Authorization' => 'Bearer '.$token])->assertOk();

        $this->travel(2)->minutes();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/user', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    }
}
