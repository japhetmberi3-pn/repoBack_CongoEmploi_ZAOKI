<?php

namespace Tests\Feature\Api;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Services\GoogleIdTokenVerifier;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    private const CLIENT_ID = 'test-client.apps.googleusercontent.com';

    /** @var \OpenSSLAsymmetricKey */
    private $privateKey;

    private string $certificate;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => self::CLIENT_ID]);
        Notification::fake();

        // Paire de clés et certificat de test : la vraie vérification de signature est exercée
        $this->privateKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['commonName' => 'test'], $this->privateKey);
        openssl_x509_export(openssl_csr_sign($csr, null, $this->privateKey, 1), $certificate);
        $this->certificate = $certificate;
        $this->app->instance(GoogleIdTokenVerifier::class, new class($certificate) extends GoogleIdTokenVerifier
        {
            public function __construct(private string $cert) {}

            protected function certificates(bool $refresh = false): array
            {
                return ['test-kid' => $this->cert];
            }
        });
    }

    private function token(array $claims = [], string $kid = 'test-kid'): string
    {
        $b64 = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $header = $b64(json_encode(['alg' => 'RS256', 'kid' => $kid, 'typ' => 'JWT']));
        $payload = $b64(json_encode([
            'iss' => 'https://accounts.google.com',
            'aud' => self::CLIENT_ID,
            'sub' => '1234567890',
            'email' => 'grace@gmail.com',
            'email_verified' => true,
            'given_name' => 'Grâce',
            'family_name' => 'Mabiala',
            'iat' => time(),
            'exp' => time() + 3600,
            ...$claims,
        ]));
        openssl_sign("$header.$payload", $signature, $this->privateKey, OPENSSL_ALGO_SHA256);

        return "$header.$payload.".$b64($signature);
    }

    public function test_new_google_user_must_choose_account_type_and_accept_terms(): void
    {
        $this->postJson('/api/v1/auth/google', ['credential' => $this->token()])
            ->assertOk()
            ->assertJsonPath('needs_registration', true)
            ->assertJsonPath('profile.email', 'grace@gmail.com')
            ->assertJsonPath('profile.first_name', 'Grâce')
            ->assertJsonMissingPath('token');

        $this->assertDatabaseMissing('users', ['email' => 'grace@gmail.com']);
    }

    public function test_new_google_user_is_registered_as_candidate_with_verified_email(): void
    {
        $response = $this->postJson('/api/v1/auth/google', [
            'credential' => $this->token(),
            'account_type' => 'candidate',
            'accept_terms' => true,
            'accept_privacy' => true,
        ])->assertCreated()->assertJsonPath('created', true);

        $this->assertNotEmpty($response->json('token'));
        $user = User::where('email', 'grace@gmail.com')->first();
        $this->assertSame('1234567890', $user->google_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertTrue($user->hasRole('candidate'));
        $this->assertSame('Grâce', $user->candidateProfile->first_name);
    }

    public function test_existing_account_with_same_email_is_linked_and_logged_in(): void
    {
        $user = User::factory()->recruiter()->create(['email' => 'grace@gmail.com', 'email_verified_at' => null]);

        $this->postJson('/api/v1/auth/google', ['credential' => $this->token()])
            ->assertOk()
            ->assertJsonPath('created', false)
            ->assertJsonPath('user.id', $user->id);

        $user->refresh();
        $this->assertSame('1234567890', $user->google_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.google_linked', 'auditable_id' => $user->id]);
    }

    public function test_suspended_account_cannot_log_in_with_google(): void
    {
        User::factory()->candidate()->create(['email' => 'grace@gmail.com', 'status' => AccountStatus::Suspended]);

        $this->postJson('/api/v1/auth/google', ['credential' => $this->token()])
            ->assertUnprocessable()->assertJsonValidationErrors('credential');
    }

    public function test_blocked_account_is_unblocked_by_google_and_logged(): void
    {
        $user = User::factory()->candidate()->create([
            'email' => 'grace@gmail.com',
            'status' => AccountStatus::Blocked,
            'failed_login_attempts' => 6,
        ]);

        $this->postJson('/api/v1/auth/google', ['credential' => $this->token()])->assertOk();

        $user->refresh();
        $this->assertSame(AccountStatus::Active, $user->status);
        $this->assertSame(0, $user->failed_login_attempts);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.unblocked_by_google', 'auditable_id' => $user->id]);
    }

    public function test_invalid_tokens_are_rejected(): void
    {
        $cases = [
            'signature falsifiée' => $this->token().'x',
            'autre destinataire' => $this->token(['aud' => 'autre-app.apps.googleusercontent.com']),
            'expiré' => $this->token(['exp' => time() - 3600]),
            'faux émetteur' => $this->token(['iss' => 'https://evil.example']),
            'e-mail non vérifié' => $this->token(['email_verified' => false]),
            'clé inconnue' => $this->token([], 'unknown-kid'),
            'pas un JWT' => 'abc',
        ];

        // On isole la vérification du jeton de la limitation de débit (5 essais / minute, testée ailleurs)
        $this->withoutMiddleware(ThrottleRequests::class);

        foreach ($cases as $label => $credential) {
            $response = $this->postJson('/api/v1/auth/google', ['credential' => $credential]);
            $this->assertSame(422, $response->status(), "Cas « $label » : jeton accepté à tort");
            $response->assertJsonValidationErrors('credential');
        }

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_google_login_is_refused_when_not_configured(): void
    {
        config(['services.google.client_id' => null]);

        $this->postJson('/api/v1/auth/google', ['credential' => $this->token()])
            ->assertUnprocessable()->assertJsonValidationErrors('credential');
    }
}
