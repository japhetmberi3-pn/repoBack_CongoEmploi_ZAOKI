<?php

namespace Tests\Feature\Api;

use App\Models\Application;
use App\Models\JobOffer;
use App\Notifications\ApplicationReceived;
use App\Notifications\ApplicationStatusChanged;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ApplicationTest extends TestCase
{
    public function test_candidate_applies_and_recruiter_is_notified(): void
    {
        Notification::fake();
        [$recruiter, $company] = $this->recruiterWithCompany();
        $job = $this->publishedJob($company);
        $candidate = $this->candidate();
        $this->uploadResume($candidate);

        $this->actingAs($candidate)->postJson('/api/v1/candidate/applications', [
            'job_offer_id' => $job->id,
            'cover_message' => 'Très motivé.',
        ])->assertCreated()->assertJsonPath('data.status', 'received');

        Notification::assertSentTo($recruiter, ApplicationReceived::class);
        $this->getJson('/api/v1/candidate/applications')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_duplicate_application_is_refused(): void
    {
        $job = $this->publishedJob();
        $candidate = $this->candidate();
        $this->uploadResume($candidate);

        $this->actingAs($candidate)->postJson('/api/v1/candidate/applications', ['job_offer_id' => $job->id])->assertCreated();
        $this->postJson('/api/v1/candidate/applications', ['job_offer_id' => $job->id])
            ->assertUnprocessable()->assertJsonValidationErrors('job_offer_id');

        $this->assertSame(1, Application::count());
    }

    public function test_application_refused_on_closed_expired_or_unpublished_offer(): void
    {
        $candidate = $this->candidate();
        $this->uploadResume($candidate);
        $base = $this->publishedJob();

        $closed = JobOffer::factory()->for($base->company)->create(['status' => 'closed']);
        $draft = JobOffer::factory()->for($base->company)->create();
        $expired = JobOffer::factory()->published()->for($base->company)->create(['expires_at' => now()->subMinute()]);

        foreach ([$closed, $draft, $expired] as $job) {
            $this->actingAs($candidate)->postJson('/api/v1/candidate/applications', ['job_offer_id' => $job->id])
                ->assertUnprocessable();
        }
    }

    public function test_application_requires_a_resume(): void
    {
        $job = $this->publishedJob();

        $this->actingAs($this->candidate())->postJson('/api/v1/candidate/applications', ['job_offer_id' => $job->id])
            ->assertUnprocessable()->assertJsonValidationErrors('resume_id');
    }

    public function test_status_workflow_history_and_candidate_visibility(): void
    {
        Notification::fake();
        [$recruiter, $company] = $this->recruiterWithCompany();
        $job = $this->publishedJob($company);
        $candidate = $this->candidate();
        $this->uploadResume($candidate);
        $appId = $this->actingAs($candidate)->postJson('/api/v1/candidate/applications', ['job_offer_id' => $job->id])->json('data.id');

        $this->actingAs($recruiter)->patchJson("/api/v1/recruiter/applications/$appId/status", ['status' => 'reviewing'])->assertOk();
        $this->patchJson("/api/v1/recruiter/applications/$appId/status", [
            'status' => 'shortlisted', 'note' => 'Note interne', 'visible_to_candidate' => false,
        ])->assertOk();
        // Transition interdite : présélectionnée → reçue
        $this->patchJson("/api/v1/recruiter/applications/$appId/status", ['status' => 'received'])->assertUnprocessable();
        // Le retrait est réservé au candidat
        $this->patchJson("/api/v1/recruiter/applications/$appId/status", ['status' => 'withdrawn'])->assertUnprocessable();

        Notification::assertSentTo($candidate, ApplicationStatusChanged::class);

        $history = $this->actingAs($candidate)->getJson("/api/v1/candidate/applications/$appId")
            ->assertOk()->json('data.history');

        // Le candidat ne voit pas l'étape interne ni la note
        $this->assertSame(['received', 'reviewing'], array_column($history, 'to'));
        $this->assertNull($history[1]['note']);
    }

    public function test_candidate_can_withdraw_until_final_state(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany();
        $job = $this->publishedJob($company);
        $candidate = $this->candidate();
        $this->uploadResume($candidate);
        $appId = $this->actingAs($candidate)->postJson('/api/v1/candidate/applications', ['job_offer_id' => $job->id])->json('data.id');

        $this->postJson("/api/v1/candidate/applications/$appId/withdraw")->assertOk()->assertJsonPath('data.status', 'withdrawn');
        $this->postJson("/api/v1/candidate/applications/$appId/withdraw")->assertUnprocessable();
    }

    public function test_recruiter_only_sees_applications_of_own_offers(): void
    {
        [$recruiterA, $companyA] = $this->recruiterWithCompany();
        [$recruiterB] = $this->recruiterWithCompany();
        $job = $this->publishedJob($companyA);
        $candidate = $this->candidate();
        $this->uploadResume($candidate);
        $appId = $this->actingAs($candidate)->postJson('/api/v1/candidate/applications', ['job_offer_id' => $job->id])->json('data.id');

        $this->actingAs($recruiterB)->getJson("/api/v1/recruiter/applications/$appId")->assertForbidden();
        $this->getJson("/api/v1/recruiter/applications/$appId/resume")->assertForbidden();
        $this->patchJson("/api/v1/recruiter/applications/$appId/status", ['status' => 'rejected'])->assertForbidden();

        $this->actingAs($recruiterA)->getJson("/api/v1/recruiter/jobs/{$job->id}/applications")->assertOk()->assertJsonCount(1, 'data');
        $this->get("/api/v1/recruiter/applications/$appId/resume")->assertOk();
    }

    public function test_other_candidate_cannot_view_application(): void
    {
        $job = $this->publishedJob();
        $candidate = $this->candidate();
        $this->uploadResume($candidate);
        $appId = $this->actingAs($candidate)->postJson('/api/v1/candidate/applications', ['job_offer_id' => $job->id])->json('data.id');

        $this->actingAs($this->candidate())->getJson("/api/v1/candidate/applications/$appId")->assertForbidden();
    }

    public function test_interview_invitation_and_candidate_response(): void
    {
        Notification::fake();
        [$recruiter, $company] = $this->recruiterWithCompany();
        $job = $this->publishedJob($company);
        $candidate = $this->candidate();
        $this->uploadResume($candidate);
        $appId = $this->actingAs($candidate)->postJson('/api/v1/candidate/applications', ['job_offer_id' => $job->id])->json('data.id');
        $this->actingAs($recruiter)->patchJson("/api/v1/recruiter/applications/$appId/status", ['status' => 'reviewing']);

        $interviewId = $this->postJson("/api/v1/recruiter/applications/$appId/interviews", [
            'scheduled_at' => now()->addDays(3)->toIso8601String(),
            'mode' => 'video',
            'meeting_url' => 'https://meet.example.com/abc',
        ])->assertCreated()->json('data.id');

        $this->assertSame('interview', Application::find($appId)->status->value);

        $this->actingAs($candidate)->postJson("/api/v1/candidate/interviews/$interviewId/respond", ['response' => 'confirmed'])
            ->assertOk()->assertJsonPath('data.status', 'confirmed');
    }
}
