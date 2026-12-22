<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiErrorEnvelopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_unknown_route_returns_error_envelope(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/tidak-ada')
            ->assertNotFound()
            ->assertJsonPath('code', 'not_found')
            ->assertJsonStructure(['code', 'message']);
    }

    public function test_wrong_method_returns_error_envelope_not_stack_trace(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->putJson('/api/v1/dashboard')
            ->assertStatus(405)
            ->assertJsonPath('code', 'method_not_allowed')
            ->assertJsonStructure(['code', 'message']);

        $this->assertArrayNotHasKey('exception', $response->json());
        $this->assertArrayNotHasKey('trace', $response->json());
    }

    public function test_unknown_id_returns_error_envelope(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/tasks/999999')->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->getJson('/api/v1/wallets/999999')->assertNotFound()->assertJsonPath('code', 'not_found');
    }

    public function test_unauthenticated_response_has_no_internal_details(): void
    {
        $response = $this->getJson('/api/v1/tasks')->assertUnauthorized();

        $this->assertArrayNotHasKey('exception', $response->json());
        $this->assertSame('unauthenticated', $response->json('code'));
    }

    public function test_unauthenticated_api_request_without_json_accept_header_returns_401(): void
    {
        $this->get('/api/v1/tasks')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_email_verification_rejects_tampered_signature(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);

        $unsigned = '/api/v1/auth/email/verify/'.$user->id.'/'.sha1($user->email);
        $this->getJson($unsigned)->assertForbidden()->assertJsonPath('code', 'forbidden');

        $tampered = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(30),
            ['id' => $user->id, 'hash' => sha1($user->email)],
        );

        $this->getJson(preg_replace('/signature=[a-f0-9]+/', 'signature=deadbeef', $tampered))->assertForbidden();

        // Signature sah tapi hash tidak cocok dengan email: ditolak oleh validasi.
        $wrongHash = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(30),
            ['id' => $user->id, 'hash' => sha1('orang-lain@example.com')],
        );

        $this->getJson($wrongHash)->assertUnprocessable()->assertJsonValidationErrors('hash');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_valid_signed_verification_link_works(): void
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
