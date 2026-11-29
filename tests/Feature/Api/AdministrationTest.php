<?php

namespace Tests\Feature\Api;

use App\Models\Plan;
use App\Models\User;
use Tests\TestCase;

class AdministrationTest extends TestCase
{
    public function test_company_verification_requires_approved_document_and_reason(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany(verified: false);
        $moderator = User::factory()->moderator()->create();

        $docId = $this->actingAs($recruiter)->postJson("/api/v1/companies/{$company->id}/documents", [
            'type' => 'rccm', 'file' => $this->pdf('rccm.pdf'),
        ])->json('data.id');

        $this->actingAs($moderator)->patchJson("/api/v1/admin/companies/{$company->id}/verification", ['status' => 'verified'])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->patchJson("/api/v1/admin/companies/{$company->id}/verification", ['status' => 'verified', 'reason' => 'RCCM conforme'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->patchJson("/api/v1/admin/company-documents/$docId", ['status' => 'approved'])->assertOk();
        $this->get("/api/v1/company-documents/$docId/download")->assertOk();

        $this->patchJson("/api/v1/admin/companies/{$company->id}/verification", ['status' => 'verified', 'reason' => 'RCCM conforme'])
            ->assertOk();

        $this->assertTrue($company->fresh()->isVerified());
        $this->assertDatabaseHas('company_verifications', ['company_id' => $company->id, 'to_status' => 'verified', 'actor_id' => $moderator->id]);
    }

    public function test_report_lifecycle(): void
    {
        $job = $this->publishedJob();
        $moderator = User::factory()->moderator()->create();

        $reportId = $this->actingAs($this->candidate())->postJson('/api/v1/reports', [
            'reportable_type' => 'job_offer',
            'reportable_id' => $job->id,
            'category' => 'scam',
            'description' => 'Demande de frais pour postuler.',
        ])->assertCreated()->json('id');

        $this->actingAs($moderator)->getJson('/api/v1/admin/reports')->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson("/api/v1/admin/reports/$reportId", ['status' => 'in_progress'])->assertOk();
        $this->patchJson("/api/v1/admin/reports/$reportId", ['status' => 'resolved'])->assertUnprocessable();
        $this->patchJson("/api/v1/admin/reports/$reportId", ['status' => 'resolved', 'note' => 'Offre suspendue.'])
            ->assertOk()->assertJsonPath('data.status', 'resolved');

        $this->assertDatabaseCount('report_actions', 3);
    }

    public function test_moderator_cannot_manage_users_but_admin_can_suspend_with_reason(): void
    {
        $target = $this->candidate();
        $token = $target->createToken('t')->plainTextToken;

        $this->actingAs(User::factory()->moderator()->create())
            ->patchJson("/api/v1/admin/users/{$target->id}/status", ['status' => 'suspended', 'reason' => 'Fraude avérée'])
            ->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->patchJson("/api/v1/admin/users/{$target->id}/status", ['status' => 'suspended'])
            ->assertUnprocessable();
        $this->patchJson("/api/v1/admin/users/{$target->id}/status", ['status' => 'suspended', 'reason' => 'Fraude avérée'])
            ->assertOk();

        $this->assertSame(0, $target->tokens()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.status_changed', 'auditable_id' => $target->id, 'user_id' => $admin->id]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_manual_subscription_activation_changes_quota(): void
    {
        [, $company] = $this->recruiterWithCompany();
        $admin = User::factory()->admin()->create();
        $planId = Plan::where('slug', 'enterprise')->value('id');

        $this->actingAs($admin)->postJson('/api/v1/admin/subscriptions', [
            'company_id' => $company->id,
            'plan_id' => $planId,
            'payment_method' => 'mobile_money',
            'payment_reference' => 'MM-2026-0001',
        ])->assertCreated();

        $this->assertSame('enterprise', $company->fresh()->currentPlan()->slug);
        $this->assertNull($company->fresh()->currentPlan()->max_active_jobs);
    }
}
