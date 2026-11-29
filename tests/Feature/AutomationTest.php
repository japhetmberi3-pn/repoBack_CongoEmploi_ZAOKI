<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Interview;
use App\Models\JobOffer;
use App\Notifications\CompanyDocumentToRenew;
use App\Notifications\IncompleteProfileReminder;
use App\Notifications\InterviewReminder;
use App\Notifications\InterviewUnanswered;
use App\Notifications\JobOfferExpiringSoon;
use App\Notifications\StaleDraftReminder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AutomationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function age(string $table, int $id, array $dates): void
    {
        DB::table($table)->where('id', $id)->update($dates);
    }

    private function interview(array $attributes = []): Interview
    {
        [$recruiter, $company] = $this->recruiterWithCompany();
        $job = $this->publishedJob($company);
        $candidate = $this->candidate();
        $application = Application::create([
            'job_offer_id' => $job->id,
            'candidate_profile_id' => $candidate->candidateProfile->id,
        ]);
        $application->forceFill(['status' => 'interview'])->save();

        $interview = new Interview(['scheduled_at' => now()->addDays(5), 'mode' => 'phone', 'phone' => '+242 06 000 00 00']);
        $interview->application()->associate($application);
        $interview->forceFill(['status' => 'proposed', 'proposed_by' => $recruiter->id, ...$attributes])->save();

        return $interview;
    }

    public function test_expiring_offer_is_signalled_once(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany();
        $job = JobOffer::factory()->published()->for($company)->create(['author_id' => $recruiter->id, 'expires_at' => now()->addDays(2)]);
        $later = JobOffer::factory()->published()->for($company)->create(['author_id' => $recruiter->id, 'expires_at' => now()->addDays(20)]);

        $this->artisan('zaoki:automation jobs:remind-expiring')->assertSuccessful();
        $this->artisan('zaoki:automation jobs:remind-expiring')->assertSuccessful();

        Notification::assertSentToTimes($recruiter, JobOfferExpiringSoon::class, 1);
        $this->assertNotNull($job->fresh()->expiry_reminded_at);
        $this->assertNull($later->fresh()->expiry_reminded_at);
    }

    public function test_stale_draft_is_reminded_then_purged_but_not_if_it_has_applications(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany();
        $draft = JobOffer::factory()->for($company)->create(['author_id' => $recruiter->id]);
        $fresh = JobOffer::factory()->for($company)->create(['author_id' => $recruiter->id]);

        $this->age('job_offers', $draft->id, ['updated_at' => now()->subDays(31)]);
        $this->artisan('zaoki:automation jobs:remind-drafts')->assertSuccessful();

        Notification::assertSentToTimes($recruiter, StaleDraftReminder::class, 1);
        // La relance ne doit pas « rajeunir » le brouillon
        $this->assertTrue($draft->fresh()->updated_at->lt(now()->subDays(30)));

        $this->age('job_offers', $draft->id, ['updated_at' => now()->subDays(91)]);
        $this->artisan('zaoki:automation jobs:purge-drafts')->assertSuccessful();

        $this->assertSoftDeleted($draft);
        $this->assertNotSoftDeleted($fresh);
        $this->assertDatabaseHas('audit_logs', ['action' => 'job_offer.draft_purged', 'auditable_id' => $draft->id]);
    }

    public function test_unanswered_interview_is_reminded_once(): void
    {
        $interview = $this->interview();
        $this->age('interviews', $interview->id, ['updated_at' => now()->subHours(49)]);

        $this->artisan('zaoki:automation interviews:remind')->assertSuccessful();
        $this->artisan('zaoki:automation interviews:remind')->assertSuccessful();

        Notification::assertSentToTimes($interview->application->candidateProfile->user, InterviewReminder::class, 1);

        // Reprogrammer l'entretien réarme la relance
        $interview->fresh()->update(['scheduled_at' => now()->addDays(7)]);
        $this->assertNull($interview->fresh()->reminded_at);
    }

    public function test_past_unanswered_interview_is_cancelled_and_recruiter_notified(): void
    {
        $interview = $this->interview();
        $this->age('interviews', $interview->id, ['scheduled_at' => now()->subHour()]);
        $confirmed = $this->interview(['status' => 'confirmed']);
        $this->age('interviews', $confirmed->id, ['scheduled_at' => now()->subHour()]);

        $this->artisan('zaoki:automation interviews:cancel-unanswered')->assertSuccessful();

        $this->assertSame('cancelled', $interview->fresh()->status->value);
        $this->assertSame('confirmed', $confirmed->fresh()->status->value);
        Notification::assertSentTo($interview->application->jobOffer->company->activeMembers()->first(), InterviewUnanswered::class);
    }

    public function test_expired_company_document_is_flagged_to_renew(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany();
        $doc = $company->documents()->create([
            'type' => 'rccm', 'disk' => 'private', 'path' => 'x.pdf', 'original_name' => 'rccm.pdf',
            'mime_type' => 'application/pdf', 'size' => 100, 'expires_at' => now()->subDay(),
        ]);
        $doc->forceFill(['status' => 'approved'])->save();
        $valid = $company->documents()->create([
            'type' => 'niu', 'disk' => 'private', 'path' => 'y.pdf', 'original_name' => 'niu.pdf',
            'mime_type' => 'application/pdf', 'size' => 100, 'expires_at' => now()->addYear(),
        ]);
        $valid->forceFill(['status' => 'approved'])->save();

        $this->artisan('zaoki:automation documents:flag-expired')->assertSuccessful();

        $this->assertSame('to_renew', $doc->fresh()->status->value);
        $this->assertSame('approved', $valid->fresh()->status->value);
        Notification::assertSentTo($recruiter, CompanyDocumentToRenew::class);
    }

    public function test_candidate_without_resume_is_reminded_once(): void
    {
        $withoutCv = $this->candidate();
        $withCv = $this->candidate();
        $this->uploadResume($withCv);
        $this->age('candidate_profiles', $withoutCv->candidateProfile->id, ['created_at' => now()->subDays(4)]);
        $this->age('candidate_profiles', $withCv->candidateProfile->id, ['created_at' => now()->subDays(4)]);

        $this->artisan('zaoki:automation profiles:remind-incomplete')->assertSuccessful();
        $this->artisan('zaoki:automation profiles:remind-incomplete')->assertSuccessful();

        Notification::assertSentToTimes($withoutCv, IncompleteProfileReminder::class, 1);
        Notification::assertNotSentTo($withCv, IncompleteProfileReminder::class);
    }

    public function test_unknown_task_is_rejected(): void
    {
        $this->artisan('zaoki:automation inexistante')->assertFailed();
    }
}
