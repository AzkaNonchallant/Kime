<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_receives_token(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Azka',
            'email' => 'Azka@Example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'time_zone' => 'Asia/Jakarta',
            'device_name' => 'iphone',
        ]);

        $response->assertCreated()
            ->assertJsonPath('user.email', 'azka@example.com')
            ->assertJsonPath('user.time_zone', 'Asia/Jakarta')
            ->assertJsonStructure(['token', 'token_type', 'expires_at', 'user' => ['id', 'name', 'email']]);

        $this->assertNotEmpty($response->json('token'));
        $this->assertNotNull(User::first()->email_verified_at === null ? true : null);
        Notification::assertSentTo(User::first(), VerifyEmail::class);
    }

    public function test_register_validates_input(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'email' => 'not-an-email',
            'password' => 'short',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'validation_error')
            ->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_password_is_hashed_and_never_exposed(): void
    {
        $user = User::factory()->create(['password' => 'password123']);

        $this->assertNotSame('password123', $user->password);
        $this->assertTrue(Hash::check('password123', $user->password));

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertOk();

        $this->assertArrayNotHasKey('password', $response->json('user'));
        $this->assertArrayNotHasKey('remember_token', $response->json('user'));
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $user = User::factory()->create(['password' => 'password123']);

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'salah-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_logout_revokes_only_current_token(): void
    {
        $user = User::factory()->create();
        $current = $user->createToken('iphone')->plainTextToken;
        $other = $user->createToken('ipad')->plainTextToken;

        $this->withToken($current)->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->assertSame(1, $user->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->withToken($current)->getJson('/api/v1/profile')->assertUnauthorized();
        $this->withToken($other)->getJson('/api/v1/profile')->assertOk();
    }

    public function test_logout_all_revokes_every_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('iphone')->plainTextToken;
        $user->createToken('ipad');

        $this->withToken($token)->postJson('/api/v1/auth/logout-all')->assertNoContent();

        $this->assertSame(0, $user->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/profile')->assertUnauthorized();
    }

    public function test_forgot_password_does_not_leak_registered_emails(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email]);
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'tidak-ada@example.com']);

        $known->assertOk();
        $unknown->assertOk();
        $this->assertSame($known->json(), $unknown->json());

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_password_can_be_reset_and_tokens_revoked(): void
    {
        $user = User::factory()->create(['password' => 'password123']);
        $user->createToken('iphone');
        $token = app('auth.password.broker')->createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'password-baru',
            'password_confirmation' => 'password-baru',
        ])->assertOk();

        $this->assertTrue(Hash::check('password-baru', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_social_login_requires_valid_provider_input(): void
    {
        $this->postJson('/api/v1/auth/social', ['provider' => 'twitter', 'id_token' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('provider');
    }

    public function test_unauthenticated_requests_use_consistent_error_envelope(): void
    {
        $this->getJson('/api/v1/profile')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated')
            ->assertJsonStructure(['code', 'message']);
    }

    public function test_email_verification_link_marks_email_verified(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        $url = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(30),
            ['id' => $user->id, 'hash' => sha1($user->email)],
        );

        $this->getJson($url)->assertOk();

        $this->assertNotNull($user->fresh()->email_verified_at);
    }
}
