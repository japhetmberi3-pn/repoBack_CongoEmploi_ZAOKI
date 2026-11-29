<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\JobOffer;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\InvoicePaid;
use App\Notifications\SubscriptionActivated;
use App\Notifications\SubscriptionExpired;
use App\Notifications\SubscriptionExpiringSoon;
use App\Notifications\SubscriptionRequested;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Formules ZAOKI, quotas, factures et paiements (rapport de mise à jour § 3.3 et § 4). */
class SubscriptionBillingTest extends TestCase
{
    private function draft(Company $company, User $author): JobOffer
    {
        return JobOffer::factory()->for($company)->create(['author_id' => $author->id]);
    }

    public function test_pricing_is_reserved_to_recruiters(): void
    {
        // Ni le grand public, ni les candidats ne voient les tarifs
        $this->getJson('/api/v1/plans')->assertUnauthorized();
        $this->actingAs($this->candidate())->getJson('/api/v1/plans')->assertForbidden();

        [$recruiter] = $this->recruiterWithCompany();
        $this->actingAs($recruiter)->getJson('/api/v1/plans')
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.slug', 'ponctuelle')
            ->assertJsonPath('data.0.price', 5000)
            ->assertJsonPath('data.1.max_active_jobs', 3)
            ->assertJsonPath('data.2.price', 35000)
            ->assertJsonPath('data.2.max_active_jobs', 10)
            ->assertJsonPath('data.3.price', 75000)
            ->assertJsonPath('meta.candidates_free', true);
    }

    public function test_company_without_plan_keeps_drafts_but_cannot_submit(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany(plan: null);
        $job = $this->draft($company, $recruiter);

        $this->actingAs($recruiter)->postJson("/api/v1/recruiter/jobs/{$job->id}/submit")
            ->assertUnprocessable()->assertJsonValidationErrors('quota');
        $this->assertSame('draft', $job->fresh()->status->value);

        $this->getJson("/api/v1/companies/{$company->id}/subscription")
            ->assertOk()->assertJsonPath('data.plan', null)->assertJsonPath('data.can_submit_job', false);
    }

    public function test_one_time_publication_covers_a_single_offer(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany(plan: 'ponctuelle');
        $first = $this->draft($company, $recruiter);
        $second = $this->draft($company, $recruiter);

        $this->actingAs($recruiter)->postJson("/api/v1/recruiter/jobs/{$first->id}/submit")->assertOk();
        $first->refresh()->forceFill(['status' => 'closed', 'closed_at' => now()])->save(); // publiée puis clôturée

        // Offre clôturée : le quota simultané est libre, mais la formule ponctuelle est consommée
        $this->postJson("/api/v1/recruiter/jobs/{$second->id}/submit")
            ->assertUnprocessable()->assertJsonValidationErrors('quota');
    }

    public function test_recruiter_request_invoice_payment_and_activation(): void
    {
        Notification::fake();
        [$recruiter, $company] = $this->recruiterWithCompany(plan: null);
        $admin = User::factory()->admin()->create();
        $business = Plan::where('slug', 'business')->first();

        $response = $this->actingAs($recruiter)->postJson("/api/v1/companies/{$company->id}/subscriptions", [
            'plan_id' => $business->id, 'payment_method' => 'mobile_money',
        ])->assertCreated()->assertJsonPath('data.invoice.amount', 35000)->assertJsonPath('data.invoice.status', 'pending');

        $invoiceId = $response->json('data.invoice.id');
        $this->assertMatchesRegularExpression('/^ZAO-\d{4}-000001$/', $response->json('data.invoice.number'));
        Notification::assertSentTo($admin, SubscriptionRequested::class);

        // Une seule demande en attente à la fois ; formule non active tant que la facture n'est pas payée
        $this->postJson("/api/v1/companies/{$company->id}/subscriptions", ['plan_id' => $business->id])->assertUnprocessable();
        $this->assertNull($company->fresh()->currentPlan());

        // Un recruteur ne peut pas encaisser sa propre facture
        $this->postJson("/api/v1/admin/invoices/$invoiceId/pay", ['payment_method' => 'mobile_money', 'payment_reference' => 'X'])->assertForbidden();

        $this->actingAs($admin)->postJson("/api/v1/admin/invoices/$invoiceId/pay", ['payment_method' => 'mobile_money'])
            ->assertUnprocessable()->assertJsonValidationErrors('payment_reference');
        $this->postJson("/api/v1/admin/invoices/$invoiceId/pay", ['payment_method' => 'mobile_money', 'payment_reference' => 'MTN-123456'])
            ->assertOk()->assertJsonPath('data.status', 'paid');

        $this->assertSame('business', $company->fresh()->currentPlan()->slug);
        Notification::assertSentTo($recruiter, SubscriptionActivated::class);
        Notification::assertSentTo($recruiter, InvoicePaid::class);
        $this->assertDatabaseHas('audit_logs', ['action' => 'invoice.paid', 'user_id' => $admin->id]);

        $this->actingAs($recruiter)->getJson("/api/v1/companies/{$company->id}/subscription")
            ->assertOk()->assertJsonPath('data.max_active_jobs', 10)->assertJsonPath('data.can_submit_job', true);
        $this->getJson("/api/v1/companies/{$company->id}/invoices")->assertOk()->assertJsonPath('data.0.status', 'paid');
        $this->getJson("/api/v1/companies/{$company->id}/invoices/$invoiceId")->assertOk()->assertJsonPath('data.customer.legal_name', $company->legal_name);
    }

    public function test_renewal_of_same_plan_starts_after_current_period(): void
    {
        Notification::fake();
        [$recruiter, $company] = $this->recruiterWithCompany(); // Starter actif
        $current = $company->activeSubscription;
        $admin = User::factory()->admin()->create();

        $invoiceId = $this->actingAs($recruiter)->postJson("/api/v1/companies/{$company->id}/subscriptions", [
            'plan_id' => $current->plan_id,
        ])->assertCreated()->json('data.invoice.id');

        $this->actingAs($admin)->postJson("/api/v1/admin/invoices/$invoiceId/pay", ['payment_method' => 'cash'])->assertOk();

        $renewal = Invoice::find($invoiceId)->subscription;
        $this->assertTrue($renewal->is_renewal);
        $this->assertSame($current->ends_at->timestamp, $renewal->starts_at->timestamp);
        // La période en cours n'est pas annulée et reste celle prise en compte
        $this->assertSame('active', $current->fresh()->status->value);
        $this->assertSame($current->id, $company->fresh()->activeSubscription->id);
    }

    public function test_other_company_cannot_see_invoices(): void
    {
        [, $company] = $this->recruiterWithCompany();
        [$intruder] = $this->recruiterWithCompany();

        $this->actingAs($intruder)->getJson("/api/v1/companies/{$company->id}/invoices")->assertForbidden();
        $this->postJson("/api/v1/companies/{$company->id}/subscriptions", ['plan_id' => Plan::value('id')])->assertForbidden();
    }

    public function test_expiry_reminder_and_expiration_notify_company(): void
    {
        Notification::fake();
        [$recruiter, $company] = $this->recruiterWithCompany();
        $sub = $company->activeSubscription;
        $sub->update(['ends_at' => now()->addDays(3)]);

        $this->artisan('zaoki:automation subscriptions:remind-expiring')->assertSuccessful();
        $this->artisan('zaoki:automation subscriptions:remind-expiring')->assertSuccessful();
        Notification::assertSentToTimes($recruiter, SubscriptionExpiringSoon::class, 1);

        $sub->update(['ends_at' => now()->subMinute()]);
        $this->artisan('subscriptions:expire')->assertSuccessful();

        $this->assertSame('expired', $sub->fresh()->status->value);
        Notification::assertSentTo($recruiter, SubscriptionExpired::class);
        $this->assertNull($company->fresh()->currentPlan());
    }
}
