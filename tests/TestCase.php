<?php

namespace Tests;

use App\Models\Company;
use App\Models\JobOffer;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Database\Seeders\ReferenceSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolePermissionSeeder::class, ReferenceSeeder::class, PlanSeeder::class]);
        Storage::fake('private');
    }

    protected function candidate(): User
    {
        return User::factory()->candidate()->create();
    }

    /**
     * Recruteur + son entreprise (vérifiée par défaut), avec une formule active (Starter par défaut).
     * Passer plan: null pour une entreprise sans formule.
     */
    protected function recruiterWithCompany(bool $verified = true, ?string $plan = 'starter'): array
    {
        $recruiter = User::factory()->recruiter()->create();
        $factory = Company::factory()->withMember($recruiter);
        $company = ($verified ? $factory->verified() : $factory)->create();

        if ($plan) {
            $this->subscribe($company, $plan);
        }

        return [$recruiter, $company];
    }

    protected function subscribe(Company $company, string $plan, array $attributes = []): Subscription
    {
        return $company->subscriptions()->create([
            'plan_id' => Plan::where('slug', $plan)->value('id'),
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            ...$attributes,
        ]);
    }

    protected function publishedJob(?Company $company = null): JobOffer
    {
        return JobOffer::factory()->published()->for($company ?? Company::factory()->verified()->create())->create();
    }

    protected function pdf(string $name = 'cv.pdf', int $kb = 100): UploadedFile
    {
        return UploadedFile::fake()->create($name, $kb, 'application/pdf');
    }

    /** Dépose un CV pour le candidat et renvoie son identifiant. */
    protected function uploadResume(User $candidate): int
    {
        return $this->actingAs($candidate)
            ->postJson('/api/v1/candidate/resumes', ['file' => $this->pdf()])
            ->assertCreated()
            ->json('data.id');
    }
}
