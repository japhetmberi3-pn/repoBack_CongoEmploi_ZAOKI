<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\JobOffer;
use App\Models\User;
use Tests\TestCase;

class JobOfferTest extends TestCase
{
    private function jobPayload(Company $company): array
    {
        return [
            'company_id' => $company->id,
            'title' => 'Comptable confirmé',
            'description' => str_repeat('Description détaillée du poste. ', 5),
            'type' => 'job',
            'contract_type' => 'cdi',
            'skills' => ['Comptabilité', 'Microsoft Excel'],
        ];
    }

    public function test_public_search_only_shows_published_non_expired_offers(): void
    {
        $visible = $this->publishedJob();
        JobOffer::factory()->for($visible->company)->create(); // brouillon
        JobOffer::factory()->published()->for($visible->company)->create(['expires_at' => now()->subDay()]);

        $this->getJson('/api/v1/jobs')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visible->id)
            ->assertJsonMissingPath('data.0.status');

        $this->getJson("/api/v1/jobs/{$visible->slug}")->assertOk()->assertJsonPath('data.slug', $visible->slug);
    }

    public function test_full_publication_cycle_with_history(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany();
        $moderator = User::factory()->moderator()->create();

        $id = $this->actingAs($recruiter)->postJson('/api/v1/recruiter/jobs', $this->jobPayload($company))
            ->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');

        $this->postJson("/api/v1/recruiter/jobs/$id/submit")->assertOk()->assertJsonPath('data.status', 'pending');

        $this->actingAs($moderator)->patchJson("/api/v1/admin/jobs/$id/moderation", ['status' => 'published'])
            ->assertOk()->assertJsonPath('data.status', 'published');

        $job = JobOffer::find($id);
        $this->assertNotNull($job->published_at);
        $this->assertNotNull($job->expires_at);
        $this->assertSame(['draft', 'pending', 'published'], $job->statusHistories()->reorder('id')->pluck('to_status')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'job_offer.moderated', 'auditable_id' => $id]);
    }

    public function test_unverified_company_can_save_draft_but_cannot_submit(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany(verified: false);

        $id = $this->actingAs($recruiter)->postJson('/api/v1/recruiter/jobs', $this->jobPayload($company))
            ->assertCreated()->json('data.id');

        $this->postJson("/api/v1/recruiter/jobs/$id/submit")->assertUnprocessable()->assertJsonValidationErrors('company');
    }

    public function test_admin_exception_allows_unverified_company_to_publish(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany(verified: false);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->patchJson("/api/v1/admin/companies/{$company->id}/publishing-exception", [
            'enabled' => true, 'reason' => 'Organisme public partenaire',
        ])->assertOk();

        $id = $this->actingAs($recruiter)->postJson('/api/v1/recruiter/jobs', $this->jobPayload($company))->json('data.id');
        $this->postJson("/api/v1/recruiter/jobs/$id/submit")->assertOk();
    }

    public function test_rejection_requires_a_reason_and_invalid_transition_is_refused(): void
    {
        $moderator = User::factory()->moderator()->create();
        $job = JobOffer::factory()->pending()->for(Company::factory()->verified())->create();

        $this->actingAs($moderator)->patchJson("/api/v1/admin/jobs/{$job->id}/moderation", ['status' => 'rejected'])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');

        $draft = JobOffer::factory()->for(Company::factory()->verified())->create();
        $this->patchJson("/api/v1/admin/jobs/{$draft->id}/moderation", ['status' => 'published'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_recruiter_cannot_touch_another_company_offer(): void
    {
        [$recruiter] = $this->recruiterWithCompany();
        [, $otherCompany] = $this->recruiterWithCompany();
        $job = JobOffer::factory()->for($otherCompany)->create();

        $this->actingAs($recruiter)->getJson("/api/v1/recruiter/jobs/{$job->id}")->assertForbidden();
        $this->patchJson("/api/v1/recruiter/jobs/{$job->id}", ['title' => 'Piratage'])->assertForbidden();
        $this->postJson('/api/v1/recruiter/jobs', $this->jobPayload($otherCompany))->assertForbidden();
        $this->getJson("/api/v1/recruiter/jobs/{$job->id}/applications")->assertForbidden();
    }

    public function test_candidate_and_recruiter_cannot_moderate(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany();
        $job = JobOffer::factory()->pending()->for($company)->create();

        $this->actingAs($recruiter)->patchJson("/api/v1/admin/jobs/{$job->id}/moderation", ['status' => 'published'])->assertForbidden();
        $this->actingAs($this->candidate())->getJson('/api/v1/admin/reports')->assertForbidden();
    }

    public function test_plan_quota_limits_active_offers(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany(); // formule Starter : 3 offres actives
        JobOffer::factory()->count(3)->published()->for($company)->create();

        $id = $this->actingAs($recruiter)->postJson('/api/v1/recruiter/jobs', $this->jobPayload($company))->json('data.id');
        $this->postJson("/api/v1/recruiter/jobs/$id/submit")->assertUnprocessable()->assertJsonValidationErrors('quota');
    }

    public function test_scheduled_command_expires_outdated_offers(): void
    {
        $job = JobOffer::factory()->published()->for(Company::factory()->verified())->create(['expires_at' => now()->subHour()]);
        $open = $this->publishedJob();

        $this->artisan('jobs:expire')->assertSuccessful();

        $this->assertSame('expired', $job->fresh()->status->value);
        $this->assertSame('published', $open->fresh()->status->value);
    }
}
