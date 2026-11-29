<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mise à jour ZAOKI (rapport de mise à jour du cahier des charges) :
 * - factures et paiements des abonnements (§ 3.3) ;
 * - demande d'abonnement par le recruteur, renouvellement, relance avant expiration ;
 * - rappel avant entretien et motif d'annulation (§ 3.2, 3.4) ;
 * - anonymisation des comptes supprimés après la durée de conservation (§ 3.5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();            // ZAO-2026-000001
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('label');                            // libellé figé au moment de l'émission
            $table->unsignedInteger('amount');                  // montant TTC en unités de la devise (XAF)
            $table->string('currency', 3)->default('XAF');
            // pending | paid | cancelled | refunded
            $table->string('status', 20)->default('pending')->index();
            $table->string('payment_method', 30)->nullable();   // mobile_money | bank_transfer | cash | manual
            $table->string('payment_reference', 100)->nullable();
            $table->timestamp('issued_at');
            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status']);
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreignId('requested_by')->nullable()->after('activated_by')->constrained('users')->nullOnDelete();
            $table->boolean('is_renewal')->default(false)->after('requested_by');
            $table->timestamp('expiry_reminded_at')->nullable()->after('notes');
            $table->index(['company_id', 'status', 'ends_at']);
        });

        Schema::table('interviews', function (Blueprint $table) {
            $table->timestamp('upcoming_reminded_at')->nullable()->after('reminded_at');
            $table->text('cancellation_reason')->nullable()->after('candidate_comment');
            $table->foreignId('cancelled_by')->nullable()->after('cancellation_reason')->constrained('users')->nullOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('anonymized_at')->nullable()->after('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('anonymized_at'));

        Schema::table('interviews', function (Blueprint $t) {
            $t->dropConstrainedForeignId('cancelled_by');
            $t->dropColumn(['upcoming_reminded_at', 'cancellation_reason']);
        });

        // InnoDB a remplacé l'index de la clé étrangère company_id par l'index composite :
        // le recréer (nom d'origine) avant de supprimer le composite, sinon MySQL refuse.
        if (! Schema::hasIndex('subscriptions', 'subscriptions_company_id_foreign')) {
            Schema::table('subscriptions', fn (Blueprint $t) => $t->index('company_id', 'subscriptions_company_id_foreign'));
        }

        Schema::table('subscriptions', function (Blueprint $t) {
            $t->dropIndex(['company_id', 'status', 'ends_at']);
            $t->dropConstrainedForeignId('requested_by');
            $t->dropColumn(['is_renewal', 'expiry_reminded_at']);
        });

        Schema::dropIfExists('invoices');
    }
};
