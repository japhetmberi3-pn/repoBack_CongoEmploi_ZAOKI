<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthTest extends TestCase
{
    private function payload(array $overrides = []): array
    {
        return [
            'account_type' => 'candidate',
            'first_name' => 'Grâce',
            'last_name' => 'Mabiala',
            'email' => 'grace@example.cg',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
            'accept_terms' => true,
            'accept_privacy' => true,
            ...$overrides,
        ];
    }

    public function test_candidate_can_register_and_gets_profile_role_and_terms_recorded(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/v1/auth/register', $this->payload())->assertCreated();

        $this->assertNotEmpty($response->json('token'));
        $user = User::where('email', 'grace@example.cg')->first();
        $this->assertTrue($user->hasRole('candidate'));
        $this->assertNotNull($user->candidateProfile);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertSame('1.0', $user->terms_version);
        $this->assertNotSame('Secret123', $user->password);
    }

    public function test_registration_requires_terms_and_rejects_staff_account_type(): void
    {
        $this->postJson('/api/v1/auth/register', $this->payload(['accept_terms' => false, 'account_type' => 'staff']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['accept_terms', 'account_type']);
    }

    public function test_login_logout_and_me(): void
    {
        $user = User::factory()->candidate()->create(['email' => 'a@example.cg']);

        $token = $this->postJson('/api/v1/auth/login', ['email' => 'a@example.cg', 'password' => 'password'])
            ->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.capabilities.is_candidate', true)
            ->assertJsonPath('data.email', 'a@example.cg');

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_account_is_locked_after_repeated_failures(): void
    {
        // On isole le verrouillage du compte de la limitation de débit (testée séparément)
        $this->withoutMiddleware(ThrottleRequests::class);
        $user = User::factory()->create(['email' => 'b@example.cg']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'b@example.cg', 'password' => 'mauvais']);
        }

        $this->assertTrue($user->fresh()->isLocked());
        $this->postJson('/api/v1/auth/login', ['email' => 'b@example.cg', 'password' => 'password'])
            ->assertUnprocessable();
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'x@example.cg', 'password' => 'mauvais']);
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'x@example.cg', 'password' => 'mauvais'])->assertStatus(429);
    }

    public function test_suspended_user_token_is_rejected(): void
    {
        $user = User::factory()->candidate()->create();
        $token = $user->createToken('t')->plainTextToken;
        $user->forceFill(['status' => 'suspended'])->save();

        $this->withToken($token)->getJson('/api/v1/me')->assertForbidden();
    }

    public function test_private_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->getJson('/api/v1/candidate/applications')->assertUnauthorized();
        $this->getJson('/api/v1/admin/reports')->assertUnauthorized();
    }
}
