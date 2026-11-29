<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Tests\TestCase;

class CompanyTest extends TestCase
{
    public function test_owner_can_update_company_and_manage_members(): void
    {
        [$owner, $company] = $this->recruiterWithCompany(verified: false);
        $colleague = User::factory()->candidate()->create();
        // Formule Business (3 recruteurs) : Starter n'en autorise qu'un
        $company->subscriptions()->update(['status' => 'cancelled']);
        $this->subscribe($company, 'business');

        $this->actingAs($owner)->patchJson("/api/v1/companies/{$company->id}", ['public_name' => 'Nouveau nom'])
            ->assertOk()->assertJsonPath('data.public_name', 'Nouveau nom');

        $this->postJson("/api/v1/companies/{$company->id}/members", ['email' => $colleague->email, 'role' => 'recruiter'])
            ->assertCreated();
        $this->assertTrue($colleague->fresh()->belongsToCompany($company));
        $this->assertTrue($colleague->fresh()->hasRole('recruiter'));

        $this->getJson("/api/v1/my/companies/{$company->id}")->assertOk()->assertJsonCount(2, 'data.members');

        $this->deleteJson("/api/v1/companies/{$company->id}/members/{$colleague->id}")->assertNoContent();
        $this->assertFalse($colleague->fresh()->belongsToCompany($company));

        // Le propriétaire ne peut pas être retiré
        $this->deleteJson("/api/v1/companies/{$company->id}/members/{$owner->id}")->assertUnprocessable();
    }

    public function test_verified_company_legal_identity_is_locked(): void
    {
        [$owner, $company] = $this->recruiterWithCompany(verified: true);

        $this->actingAs($owner)->patchJson("/api/v1/companies/{$company->id}", ['legal_name' => 'Autre SARL'])
            ->assertUnprocessable();
        $this->patchJson("/api/v1/companies/{$company->id}", ['description' => 'Nouvelle description'])->assertOk();
    }

    public function test_plan_limits_number_of_recruiters(): void
    {
        [$owner, $company] = $this->recruiterWithCompany(); // formule Starter : 1 recruteur
        $colleague = User::factory()->create();

        $this->actingAs($owner)->postJson("/api/v1/companies/{$company->id}/members", ['email' => $colleague->email, 'role' => 'recruiter'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
    }
}
