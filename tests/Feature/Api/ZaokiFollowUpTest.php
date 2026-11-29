<?php

namespace Tests\Feature\Api;

use App\Models\Application;
use App\Models\Interview;
use App\Models\Report;
use App\Models\User;
use App\Notifications\AccountRegistered;
use App\Notifications\InterviewResponded;
use App\Notifications\InterviewUpcoming;
use App\Notifications\InterviewUpdated;
use App\Notifications\PasswordChanged;
use App\Notifications\ReportProcessed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Compléments ZAOKI : entretiens, candidatures, signalements, vérification, compte et données (§ 3.1, 3.2, 3.4, 3.5). */
class ZaokiFollowUpTest extends TestCase
{
    /** Candidature au stade « entretien » + entretien proposé. */
    private function interviewSetup(array $attributes = []): array
    {
        [$recruiter, $company] = $this->recruiterWithCompany();
        $job = $this->publishedJob($company);
        $candidate = $this->candidate();
        $application = Application::create(['job_offer_id' => $job->id, 'candidate_profile_id' => $candidate->candidateProfile->id]);
        $application->forceFill(['status' => 'interview'])->save();

        $interview = new Interview(['scheduled_at' => now()->addDays(3), 'mode' => 'video', 'meeting_url' => 'https://meet.example/abc']);
        $interview->application()->associate($application);
        $interview->forceFill(['status' => 'proposed', 'proposed_by' => $recruiter->id, ...$attributes])->save();

        return [$recruiter, $candidate, $interview, $company];
    }

    // ------------------------------------------------------------- Entretiens

    public function test_recruiter_cancel_needs_reason_and_candidate_is_notified(): void
    {
        Notification::fake();
        [$recruiter, $candidate, $interview] = $this->interviewSetup();

        $this->actingAs($recruiter)->patchJson("/api/v1/recruiter/interviews/{$interview->id}", ['status' => 'cancelled'])
            ->assertUnprocessable()->assertJsonValidationErrors('cancellation_reason');
        $this->patchJson("/api/v1/recruiter/interviews/{$interview->id}", ['status' => 'cancelled', 'cancellation_reason' => 'Poste pourvu en interne'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.cancellation_reason', 'Poste pourvu en interne');

        Notification::assertSentTo($candidate, InterviewUpdated::class, fn ($n) => str_contains($n->toArray($candidate)['title'], 'annulé'));

        // Un entretien annulé ne peut plus être reprogrammé
        $this->patchJson("/api/v1/recruiter/interviews/{$interview->id}", ['scheduled_at' => now()->addDays(5)->toIso8601String()])
            ->assertUnprocessable();
    }

    public function test_reschedule_sends_update_and_candidate_can_decline(): void
    {
        Notification::fake();
        [$recruiter, $candidate, $interview] = $this->interviewSetup();

        $this->actingAs($recruiter)->patchJson("/api/v1/recruiter/interviews/{$interview->id}", ['scheduled_at' => now()->addDays(6)->toIso8601String()])
            ->assertOk()->assertJsonPath('data.status', 'proposed');
        Notification::assertSentTo($candidate, InterviewUpdated::class, fn ($n) => str_contains($n->toArray($candidate)['title'], 'reporté'));

        $this->actingAs($candidate)->postJson("/api/v1/candidate/interviews/{$interview->id}/respond", ['response' => 'declined'])
            ->assertUnprocessable()->assertJsonValidationErrors('comment');
        $this->postJson("/api/v1/candidate/interviews/{$interview->id}/respond", ['response' => 'declined', 'comment' => 'J’ai accepté une autre offre.'])
            ->assertOk()->assertJsonPath('data.status', 'declined');

        Notification::assertSentTo($recruiter, InterviewResponded::class);
    }

    public function test_upcoming_confirmed_interview_reminder_is_sent_once(): void
    {
        Notification::fake();
        [$recruiter, $candidate, $interview] = $this->interviewSetup(['status' => 'confirmed', 'scheduled_at' => now()->addHours(5)]);
        $this->interviewSetup(['status' => 'confirmed', 'scheduled_at' => now()->addDays(4)]); // trop lointain

        $this->artisan('zaoki:automation interviews:remind-upcoming')->assertSuccessful();
        $this->artisan('zaoki:automation interviews:remind-upcoming')->assertSuccessful();

        Notification::assertSentToTimes($candidate, InterviewUpcoming::class, 1);
        Notification::assertSentToTimes($recruiter, InterviewUpcoming::class, 1);
        $this->assertNotNull($interview->fresh()->upcoming_reminded_at);
    }

    // ----------------------------------------------------------- Candidatures

    public function test_recruiter_can_filter_search_and_sort_applications(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany();
        $job = $this->publishedJob($company);

        foreach ([['Zola', 'received'], ['Akendengue', 'shortlisted'], ['Mabiala', 'rejected']] as [$name, $status]) {
            $candidate = User::factory()->candidate(['last_name' => $name])->create();
            Application::create(['job_offer_id' => $job->id, 'candidate_profile_id' => $candidate->candidateProfile->id])
                ->forceFill(['status' => $status])->save();
        }

        $this->actingAs($recruiter)->getJson("/api/v1/recruiter/jobs/{$job->id}/applications?status=received,shortlisted")
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.counts_by_status.rejected', 1);
        $this->getJson("/api/v1/recruiter/jobs/{$job->id}/applications?q=mabi")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/recruiter/jobs/{$job->id}/applications?sort=name")->assertOk()->assertJsonCount(3, 'data');
    }

    // ------------------------------------------------------------ Signalements

    public function test_duplicate_report_refused_and_offer_auto_suspended_at_threshold(): void
    {
        $job = $this->publishedJob();
        $payload = ['reportable_type' => 'job_offer', 'reportable_id' => $job->id, 'category' => 'scam', 'description' => 'Frais demandés pour postuler.'];
        $first = $this->candidate();

        $this->actingAs($first)->postJson('/api/v1/reports', $payload)->assertCreated();
        $this->postJson('/api/v1/reports', $payload)->assertUnprocessable();

        $this->actingAs($this->candidate())->postJson('/api/v1/reports', $payload)->assertCreated();
        $this->assertSame('published', $job->fresh()->status->value);

        $this->actingAs($this->candidate())->postJson('/api/v1/reports', $payload)->assertCreated();
        $this->assertSame('suspended', $job->fresh()->status->value);
        $this->assertDatabaseHas('audit_logs', ['action' => 'job_offer.auto_suspended', 'auditable_id' => $job->id]);
    }

    public function test_resolving_report_can_suspend_fraudulent_company_and_notifies_reporter(): void
    {
        Notification::fake();
        [, $company] = $this->recruiterWithCompany();
        $job = $this->publishedJob($company);
        $reporter = $this->candidate();
        $moderator = User::factory()->moderator()->create();

        $reportId = $this->actingAs($reporter)->postJson('/api/v1/reports', [
            'reportable_type' => 'company', 'reportable_id' => $company->id, 'category' => 'fraud', 'description' => 'Fausse entreprise, aucun RCCM.',
        ])->json('id');

        $this->actingAs($moderator)->patchJson("/api/v1/admin/reports/$reportId", [
            'status' => 'resolved', 'note' => 'Entreprise fictive confirmée', 'sanction' => 'suspend_company',
        ])->assertOk();

        $this->assertSame('suspended', $company->fresh()->verification_status->value);
        $this->assertSame('suspended', $job->fresh()->status->value);
        Notification::assertSentTo($reporter, ReportProcessed::class);

        // Suspendre un compte exige users.manage, que le modérateur n'a pas
        $userReport = Report::forceCreate([
            'reporter_id' => $reporter->id, 'reportable_type' => 'user', 'reportable_id' => $moderator->id,
            'category' => 'abusive_behavior', 'description' => 'Messages insultants', 'status' => 'new',
        ]);
        $this->patchJson("/api/v1/admin/reports/{$userReport->id}", ['status' => 'resolved', 'note' => 'Avéré', 'sanction' => 'suspend_user'])
            ->assertForbidden();
    }

    // -------------------------------------------------------------- Vérification

    public function test_verification_requires_the_mandatory_rccm(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany(verified: false);
        $moderator = User::factory()->moderator()->create();

        $docId = $this->actingAs($recruiter)->postJson("/api/v1/companies/{$company->id}/documents", ['type' => 'niu', 'file' => $this->pdf('niu.pdf')])->json('data.id');
        $this->actingAs($moderator)->patchJson("/api/v1/admin/company-documents/$docId", ['status' => 'approved'])->assertOk();

        $this->patchJson("/api/v1/admin/companies/{$company->id}/verification", ['status' => 'verified', 'reason' => 'NIU conforme'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->getJson('/api/v1/references')->assertJsonPath('data.company_verification.required_documents.0.value', 'rccm');
    }

    // ------------------------------------------------------- Compte et données

    public function test_registration_sends_welcome_notification(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/register', [
            'account_type' => 'candidate', 'first_name' => 'Grâce', 'last_name' => 'Nkounkou', 'email' => 'grace@example.cg',
            'password' => 'MotDePasse2026', 'password_confirmation' => 'MotDePasse2026', 'accept_terms' => true, 'accept_privacy' => true,
        ])->assertCreated();

        Notification::assertSentTo(User::where('email', 'grace@example.cg')->first(), AccountRegistered::class);
    }

    public function test_account_update_password_change_and_export(): void
    {
        Notification::fake();
        $user = $this->candidate();
        $other = $user->createToken('telephone')->plainTextToken;
        $current = $user->createToken('web')->plainTextToken;

        // Changer d'e-mail : mot de passe exigé, adresse à revérifier
        $this->withToken($current)->patchJson('/api/v1/me', ['email' => 'nouvelle@example.cg'])->assertUnprocessable();
        $this->withToken($current)->patchJson('/api/v1/me', ['email' => 'nouvelle@example.cg', 'current_password' => 'password', 'name' => 'Nouveau Nom'])
            ->assertOk()->assertJsonPath('user.email_verified', false);
        $this->assertSame('nouvelle@example.cg', $user->fresh()->email);

        $this->withToken($current)->putJson('/api/v1/me/password', [
            'current_password' => 'password', 'password' => 'NouveauSecret2026', 'password_confirmation' => 'NouveauSecret2026',
        ])->assertOk();

        $this->assertSame(1, $user->tokens()->count()); // seule la session courante reste ouverte
        Notification::assertSentTo($user, PasswordChanged::class);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.password_changed', 'auditable_id' => $user->id]);

        $this->app['auth']->forgetGuards();
        $this->withToken($other)->getJson('/api/v1/me')->assertUnauthorized();
        $this->withToken($current)->getJson('/api/v1/me/export')
            ->assertOk()->assertJsonPath('data.account.email', 'nouvelle@example.cg')->assertJsonStructure(['data' => ['candidate_profile', 'applications']]);
    }

    public function test_deleted_account_is_anonymized_after_retention_period(): void
    {
        $user = $this->candidate();
        $this->uploadResume($user);
        $kept = $this->candidate();

        $this->actingAs($user)->deleteJson('/api/v1/me', ['password' => 'password'])->assertOk();
        $kept->delete();
        DB::table('users')->where('id', $user->id)->update(['deleted_at' => now()->subDays(400)]);

        $this->artisan('zaoki:automation accounts:anonymize')->assertSuccessful();

        $row = DB::table('users')->find($user->id);
        $this->assertNotNull($row->anonymized_at);
        $this->assertStringEndsWith('@anonyme.zaoki.invalid', $row->email);
        $this->assertSame('Compte', DB::table('candidate_profiles')->where('user_id', $user->id)->value('first_name'));
        $this->assertDatabaseCount('resumes', 0);
        $this->assertNull(DB::table('users')->find($kept->id)->anonymized_at); // délai pas encore écoulé
    }
}
