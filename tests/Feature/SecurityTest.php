<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\JobOffer;
use App\Models\User;
use App\Services\LoginGuard;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Tests de sécurité (cahier des charges §8 et §10.1) : injections, assignation
 * de champs protégés, XSS, élévation de privilèges, fuite de données,
 * énumération de comptes, jetons, liens signés, CORS et en-têtes HTTP.
 */
class SecurityTest extends TestCase
{
    // ------------------------------------------------------------ Injections

    public function test_sql_injection_attempts_in_search_are_harmless(): void
    {
        $job = $this->publishedJob();

        foreach (["' OR 1=1 --", "'; DROP TABLE users; --", '%', '_', "\\' UNION SELECT password FROM users --"] as $payload) {
            $this->getJson('/api/v1/jobs?q='.urlencode($payload))->assertOk();
            $this->getJson('/api/v1/jobs?city='.urlencode($payload))->assertOk()->assertJsonCount(0, 'data');
        }

        // « % » et « _ » sont échappés : ils ne servent pas de jokers qui renverraient toutes les offres
        $this->getJson('/api/v1/jobs?q=%25%25')->assertOk()->assertJsonCount(0, 'data');
        $this->assertTrue(Schema::hasTable('users'));
        $this->getJson("/api/v1/jobs/{$job->slug}")->assertOk();
    }

    // ------------------------------------------- Champs protégés (mass assignment)

    public function test_protected_fields_sent_by_client_are_ignored(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany(verified: false);

        // Une offre ne peut pas se créer directement « publiée » ni « mise en avant »
        $id = $this->actingAs($recruiter)->postJson('/api/v1/recruiter/jobs', [
            'company_id' => $company->id,
            'title' => 'Comptable',
            'description' => str_repeat('Description du poste. ', 5),
            'type' => 'job',
            'status' => 'published',
            'is_featured' => true,
            'views_count' => 9999,
            'author_id' => 1,
        ])->assertCreated()->json('data.id');

        $job = JobOffer::find($id);
        $this->assertSame('draft', $job->status->value);
        $this->assertFalse($job->is_featured);
        $this->assertSame(0, $job->views_count);
        $this->assertSame($recruiter->id, $job->author_id);

        // La modification ne peut ni changer de statut ni déplacer l'offre vers une autre entreprise
        [, $other] = $this->recruiterWithCompany();
        $this->patchJson("/api/v1/recruiter/jobs/$id", ['status' => 'published', 'title' => 'Comptable confirmé'])->assertOk();
        $this->patchJson("/api/v1/recruiter/jobs/$id", ['company_id' => $other->id])->assertUnprocessable();
        $this->assertSame('draft', $job->fresh()->status->value);
        $this->assertSame($company->id, $job->fresh()->company_id);

        // Une entreprise ne peut pas se déclarer vérifiée ni s'accorder une dérogation
        $companyId = $this->postJson('/api/v1/companies', [
            'legal_name' => 'Fraude SARL', 'public_name' => 'Fraude',
            'verification_status' => 'verified', 'can_publish_unverified' => true,
        ])->assertCreated()->json('data.id');
        $created = Company::find($companyId);
        $this->assertSame('unverified', $created->verification_status->value);
        $this->assertFalse($created->can_publish_unverified);
    }

    public function test_registration_cannot_grant_privileges(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'account_type' => 'candidate',
            'first_name' => 'Pirate', 'last_name' => 'Test',
            'email' => 'pirate@example.cg',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123',
            'accept_terms' => true, 'accept_privacy' => true,
            'roles' => ['admin'], 'status' => 'active', 'email_verified_at' => now()->toIso8601String(),
        ])->assertCreated();

        $user = User::where('email', 'pirate@example.cg')->first();
        $this->assertSame(['candidate'], $user->roles->pluck('name')->all());
        $this->assertNull($user->email_verified_at);
    }

    public function test_candidate_cannot_apply_with_another_candidates_resume(): void
    {
        $job = $this->publishedJob();
        $victim = $this->candidate();
        $victimResume = $this->uploadResume($victim);

        $this->actingAs($this->candidate())->postJson('/api/v1/candidate/applications', [
            'job_offer_id' => $job->id,
            'resume_id' => $victimResume,
        ])->assertNotFound();

        $this->assertSame(0, Application::count());
    }

    // ------------------------------------------------------------------ XSS

    public function test_html_and_scripts_are_neutralised_on_save(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany();

        $id = $this->actingAs($recruiter)->postJson('/api/v1/recruiter/jobs', [
            'company_id' => $company->id,
            'title' => '<img src=x onerror=alert(1)>Développeur',
            'description' => '<p onclick="voler()">Missions</p><script>alert(document.cookie)</script>'
                .'<a href="javascript:alert(1)">clic</a><ul><li style="x">PHP</li></ul>'.str_repeat(' texte', 10),
            'type' => 'job',
        ])->assertCreated()->json('data.id');

        $job = JobOffer::find($id);
        $this->assertSame('Développeur', $job->title);
        $this->assertStringNotContainsString('<script', $job->description);
        $this->assertStringNotContainsString('onclick', $job->description);
        $this->assertStringNotContainsString('javascript:', $job->description);
        $this->assertStringNotContainsString('style=', $job->description);
        $this->assertStringContainsString('<p>Missions</p>', $job->description);
        $this->assertStringContainsString('<li>PHP</li>', $job->description);

        // Les textes libres d'un candidat sont réduits à du texte brut
        $candidate = $this->candidate();
        $this->actingAs($candidate)->patchJson('/api/v1/candidate/profile', [
            'bio' => '<b>Motivé</b><script>alert(1)</script> et salaire < 200 000',
        ])->assertOk();
        $this->assertSame('Motivé et salaire < 200 000', $candidate->candidateProfile->fresh()->bio);
    }

    // ------------------------------------------------- Élévation de privilèges

    public function test_role_changes_are_restricted(): void
    {
        $moderator = User::factory()->moderator()->create();
        $admin = User::factory()->admin()->create();
        $target = $this->candidate();

        // Un modérateur ne peut pas s'attribuer ni attribuer le rôle administrateur
        $this->actingAs($moderator)->patchJson("/api/v1/admin/users/{$moderator->id}/roles", ['roles' => ['admin'], 'reason' => 'Je me promeus'])
            ->assertForbidden();
        $this->patchJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['admin'], 'reason' => 'Complicité'])
            ->assertForbidden();

        // Un administrateur ne peut pas modifier ses propres rôles ni se suspendre
        $this->actingAs($admin)->patchJson("/api/v1/admin/users/{$admin->id}/roles", ['roles' => ['candidate'], 'reason' => 'Erreur de clic'])
            ->assertUnprocessable();
        $this->patchJson("/api/v1/admin/users/{$admin->id}/status", ['status' => 'suspended', 'reason' => 'Erreur de clic'])
            ->assertUnprocessable();

        $this->assertFalse($moderator->fresh()->hasRole('admin'));
        $this->assertFalse($target->fresh()->hasRole('admin'));
    }

    public function test_recruiter_member_cannot_administer_company(): void
    {
        [$owner, $company] = $this->recruiterWithCompany();
        $member = User::factory()->recruiter()->create();
        $company->members()->attach($member->id, ['role' => 'recruiter', 'status' => 'active']);
        $outsider = User::factory()->recruiter()->create();

        // Un simple recruteur gère les offres, mais pas la fiche ni les membres
        $this->actingAs($member)->patchJson("/api/v1/companies/{$company->id}", ['public_name' => 'Renommée'])->assertForbidden();
        $this->postJson("/api/v1/companies/{$company->id}/members", ['email' => $outsider->email, 'role' => 'admin'])->assertForbidden();
        $this->deleteJson("/api/v1/companies/{$company->id}/members/{$owner->id}")->assertForbidden();

        // Un membre révoqué perd immédiatement l'accès
        $this->actingAs($owner)->deleteJson("/api/v1/companies/{$company->id}/members/{$member->id}")->assertNoContent();
        $job = JobOffer::factory()->for($company)->create();
        $this->actingAs($member)->getJson("/api/v1/recruiter/jobs/{$job->id}")->assertForbidden();
    }

    // ---------------------------------------------------- Fuite de données

    public function test_responses_never_expose_secrets_or_file_paths(): void
    {
        $candidate = $this->candidate();
        $this->uploadResume($candidate);
        $job = $this->publishedJob();

        $responses = [
            $this->actingAs($candidate)->getJson('/api/v1/me')->getContent(),
            $this->getJson('/api/v1/candidate/profile')->getContent(),
            $this->getJson('/api/v1/candidate/resumes')->getContent(),
            $this->postJson('/api/v1/candidate/applications', ['job_offer_id' => $job->id])->getContent(),
        ];

        foreach ($responses as $json) {
            foreach (['"password"', 'remember_token', '"path"', '"disk"', 'resume_snapshot_path', 'resumes/'] as $secret) {
                $this->assertStringNotContainsString($secret, $json, "Fuite de « $secret »");
            }
        }
    }

    public function test_private_contact_details_are_hidden_without_consent(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany();
        $job = $this->publishedJob($company);
        $candidate = $this->candidate();
        $candidate->candidateProfile->update(['contact_consent' => false, 'phone' => '+242 06 111 22 33', 'address' => 'Rue secrète']);
        $this->uploadResume($candidate);
        $appId = $this->actingAs($candidate)->postJson('/api/v1/candidate/applications', ['job_offer_id' => $job->id])->json('data.id');

        $json = $this->actingAs($recruiter)->getJson("/api/v1/recruiter/applications/$appId")->assertOk()->getContent();

        $this->assertStringNotContainsString($candidate->email, $json);
        $this->assertStringNotContainsString('111 22 33', $json);
        $this->assertStringNotContainsString('Rue secrète', $json);
    }

    public function test_audit_log_never_stores_secrets(): void
    {
        $admin = User::factory()->admin()->create();
        $target = $this->candidate();

        $this->actingAs($admin)->patchJson("/api/v1/admin/users/{$target->id}/status", ['status' => 'suspended', 'reason' => 'Contrôle sécurité'])
            ->assertOk();

        foreach (AuditLog::all() as $log) {
            $dump = json_encode([$log->old_values, $log->new_values]);
            $this->assertStringNotContainsString('password', $dump);
            $this->assertStringNotContainsString('token', $dump);
        }
    }

    // ------------------------------------------- Authentification et jetons

    public function test_login_does_not_reveal_whether_an_account_exists_or_is_locked(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        User::factory()->create(['email' => 'existe@example.cg']);

        $try = fn (string $email, string $password = 'x') => $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password])->json('errors.email.0');

        // Chaque étape (échecs, suspension d'une minute, blocage) renvoie le même message pour une adresse inconnue
        for ($i = 0; $i < 5; $i++) {
            $this->assertSame($try('inconnu@example.cg'), $try('existe@example.cg'));
        }
        $this->assertSame($try('inconnu@example.cg', 'password'), $try('existe@example.cg', 'password')); // en attente

        $this->travel(61)->seconds();
        $this->assertSame($try('inconnu@example.cg'), $try('existe@example.cg')); // bloqué
        $this->assertSame(LoginGuard::BLOCKED_MESSAGE, $try('existe@example.cg', 'password'));

        // Mot de passe oublié : réponse identique, que l'adresse existe ou non
        $a = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'existe@example.cg'])->json('message');
        $b = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'inconnu@example.cg'])->json('message');
        $this->assertSame($a, $b);
    }

    public function test_tokens_expire_after_thirty_days(): void
    {
        $user = $this->candidate();
        $token = $user->createToken('web')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/me')->assertOk();

        $this->travel(31)->days();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_tampered_or_forged_links_are_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        // Lien de vérification dont l'empreinte de l'e-mail a été modifiée
        $forged = URL::temporarySignedRoute('api.v1.verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1('autre@example.cg')]);
        $this->getJson($forged)->assertForbidden();

        // Lien valide mais signature altérée (autre utilisateur)
        $valid = URL::temporarySignedRoute('api.v1.verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->getJson(str_replace("/verify/{$user->id}/", '/verify/999999/', $valid))->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);

        // Le bon lien fonctionne
        $this->getJson($valid)->assertOk();
        $this->assertNotNull($user->fresh()->email_verified_at);

        // Jeton de réinitialisation inventé
        $this->postJson('/api/v1/auth/reset-password', [
            'token' => 'faux-jeton', 'email' => $user->email, 'password' => 'Nouveau123', 'password_confirmation' => 'Nouveau123',
        ])->assertUnprocessable();
    }

    // ------------------------------------------------------- CORS et en-têtes

    public function test_cors_only_allows_configured_origins(): void
    {
        config(['cors.allowed_origins' => ['http://localhost:3000']]);
        $headers = ['HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET'];

        $allowed = $this->call('OPTIONS', '/api/v1/jobs', [], [], [], ['HTTP_ORIGIN' => 'http://localhost:3000', ...$headers]);
        $this->assertSame('http://localhost:3000', $allowed->headers->get('Access-Control-Allow-Origin'));

        $evil = $this->call('OPTIONS', '/api/v1/jobs', [], [], [], ['HTTP_ORIGIN' => 'https://site-malveillant.example', ...$headers]);
        $this->assertNotSame('https://site-malveillant.example', $evil->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $evil->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_security_headers_are_sent(): void
    {
        $response = $this->getJson('/api/v1/jobs')->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'no-referrer');
        $response->assertHeader('Content-Security-Policy');
    }
}
