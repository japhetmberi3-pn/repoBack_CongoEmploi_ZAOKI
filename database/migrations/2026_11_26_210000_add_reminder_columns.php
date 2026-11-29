<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Horodatages des relances automatiques : chaque relance n'est envoyée qu'une fois.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_offers', function (Blueprint $table) {
            $table->timestamp('draft_reminded_at')->nullable()->after('closed_at');
            $table->timestamp('expiry_reminded_at')->nullable()->after('draft_reminded_at');
        });

        Schema::table('interviews', function (Blueprint $table) {
            $table->timestamp('reminded_at')->nullable()->after('responded_at');
        });

        Schema::table('candidate_profiles', function (Blueprint $table) {
            $table->timestamp('completion_reminded_at')->nullable()->after('portfolio_links');
        });

        Schema::table('company_documents', function (Blueprint $table) {
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::table('company_documents', fn (Blueprint $t) => $t->dropIndex(['status', 'expires_at']));
        Schema::table('candidate_profiles', fn (Blueprint $t) => $t->dropColumn('completion_reminded_at'));
        Schema::table('interviews', fn (Blueprint $t) => $t->dropColumn('reminded_at'));
        Schema::table('job_offers', fn (Blueprint $t) => $t->dropColumn(['draft_reminded_at', 'expiry_reminded_at']));
    }
};
