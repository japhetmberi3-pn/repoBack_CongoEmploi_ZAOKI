<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Places limitées et accès concurrents :
 * - max_applications : nombre de candidatures acceptées par l'offre (null = illimité) ;
 * - applications_count : compteur réservé de façon atomique (UPDATE conditionnel), jamais dépassé ;
 * - filled_at : date à laquelle tous les postes (positions) ont été pourvus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_offers', function (Blueprint $table) {
            $table->unsignedInteger('max_applications')->nullable()->after('positions');
            $table->unsignedInteger('applications_count')->default(0)->after('max_applications');
            $table->timestamp('filled_at')->nullable()->after('closed_at');
        });

        // Compteur initial : candidatures existantes hors retraits
        DB::statement("UPDATE job_offers SET applications_count = (
            SELECT COUNT(*) FROM applications a WHERE a.job_offer_id = job_offers.id AND a.status <> 'withdrawn'
        )");
    }

    public function down(): void
    {
        Schema::table('job_offers', fn (Blueprint $t) => $t->dropColumn(['max_applications', 'applications_count', 'filled_at']));
    }
};
