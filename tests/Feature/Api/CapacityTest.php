<?php

namespace Tests\Feature\Api;

use App\Models\Application;
use App\Models\JobOffer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Places limitées : candidatures (max_applications) et postes (positions). */
class CapacityTest extends TestCase
{
    private function applyAs($candidate, JobOffer $job)
    {
        $this->uploadResume($candidate);

        return $this->actingAs($candidate)->postJson('/api/v1/candidate/applications', ['job_offer_id' => $job->id]);
    }

    public function test_last_place_goes_to_one_candidate_and_next_ones_get_409(): void
    {
        $job = $this->publishedJob();
        $job->update(['max_applications' => 2]);

        $this->applyAs($this->candidate(), $job)->assertCreated();
        $this->applyAs($this->candidate(), $job)->assertCreated();   // dernière place
        $this->assertTrue(Cache::has(JobOffer::fullCacheKey($job->id)));

        $late = $this->candidate();
        $this->applyAs($late, $job)->assertStatus(409)->assertJsonPath('full', true);

        $this->assertSame(2, $job->fresh()->applications_count);
        $this->assertSame(2, Application::where('job_offer_id', $job->id)->count());
        $this->assertFalse($job->fresh()->isOpenForApplications());

        // Aucune copie de CV orpheline pour la candidature refusée
        $this->assertCount(2, Storage::disk('private')->files("applications/{$job->id}"));

        $this->getJson("/api/v1/jobs/{$job->slug}")->assertOk()->assertJsonPath('data.is_full', true)->assertJsonPath('data.places_left', 0);
    }

    public function test_withdrawal_frees_a_place(): void
    {
        $job = $this->publishedJob();
        $job->update(['max_applications' => 1]);
        $first = $this->candidate();

        $appId = $this->applyAs($first, $job)->assertCreated()->json('data.id');
        $second = $this->candidate();
        $this->applyAs($second, $job)->assertStatus(409);

        $this->actingAs($first)->postJson("/api/v1/candidate/applications/$appId/withdraw")->assertOk();

        $this->actingAs($second)->postJson('/api/v1/candidate/applications', ['job_offer_id' => $job->id])->assertCreated();
        $this->assertSame(1, $job->fresh()->applications_count);
    }

    public function test_recruiter_cannot_hire_more_than_positions_and_offer_closes_when_filled(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany();
        $job = $this->publishedJob($company);
        $job->update(['positions' => 1]);

        $ids = [];
        foreach ([1, 2] as $i) {
            $ids[] = $this->applyAs($this->candidate(), $job)->assertCreated()->json('data.id');
        }
        foreach ($ids as $id) {
            Application::find($id)->forceFill(['status' => 'shortlisted'])->save();
        }

        $this->actingAs($recruiter)->patchJson("/api/v1/recruiter/applications/{$ids[0]}/status", ['status' => 'accepted'])->assertOk();
        $this->assertSame('closed', $job->fresh()->status->value);
        $this->assertNotNull($job->fresh()->filled_at);

        $this->patchJson("/api/v1/recruiter/applications/{$ids[1]}/status", ['status' => 'accepted'])
            ->assertStatus(409)->assertJsonPath('filled', true);
        $this->assertSame('shortlisted', Application::find($ids[1])->status->value);
    }

    public function test_max_applications_cannot_go_below_received_count(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany();
        $job = JobOffer::factory()->for($company)->create(['applications_count' => 5]);

        $this->actingAs($recruiter)->patchJson("/api/v1/recruiter/jobs/{$job->id}", ['max_applications' => 3])
            ->assertUnprocessable()->assertJsonValidationErrors('max_applications');
        $this->patchJson("/api/v1/recruiter/jobs/{$job->id}", ['max_applications' => 10])->assertOk();
    }

    public function test_candidate_search_requires_a_plan_that_includes_it(): void
    {
        [$starter] = $this->recruiterWithCompany(); // Starter : option non incluse
        $this->actingAs($starter)->getJson('/api/v1/recruiter/candidates')->assertForbidden();

        [$business] = $this->recruiterWithCompany(plan: 'business');
        $this->actingAs($business)->getJson('/api/v1/recruiter/candidates')->assertOk();
    }

    public function test_server_side_rendering_has_its_own_rate_quota(): void
    {
        // 130 appels du serveur Next (machine locale, sans IP de visiteur) : pas de 429
        for ($i = 0; $i < 130; $i++) {
            $this->getJson('/api/v1/references')->assertOk();
        }

        // Un visiteur identifié par son IP reste limité à 120/min
        for ($i = 0; $i < 120; $i++) {
            $this->getJson('/api/v1/references', ['X-Forwarded-For' => '203.0.113.7']);
        }
        $this->getJson('/api/v1/references', ['X-Forwarded-For' => '203.0.113.7'])->assertStatus(429);
        $this->getJson('/api/v1/references', ['X-Forwarded-For' => '198.51.100.9'])->assertOk();
    }
}
