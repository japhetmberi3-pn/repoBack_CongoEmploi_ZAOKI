<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les offres sont stockées dans « job_offers » : la table « jobs »
 * est réservée par Laravel à la file d'attente (queue).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('summary', 500)->nullable();
            $table->longText('description');
            // job | internship | first_job | apprenticeship | mission
            $table->string('type', 30)->index();
            // cdi | cdd | internship | apprenticeship | freelance | interim | other
            $table->string('contract_type', 30)->nullable()->index();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sector_id')->nullable()->constrained()->nullOnDelete();
            $table->string('location')->nullable();
            $table->boolean('is_remote')->default(false);
            $table->string('education_level', 30)->nullable()->index();
            $table->unsignedTinyInteger('min_experience_years')->nullable();
            $table->unsignedInteger('salary_min')->nullable();
            $table->unsignedInteger('salary_max')->nullable();
            $table->string('salary_currency', 3)->default('XAF');
            $table->string('salary_period', 10)->nullable(); // month | day | hour | mission
            $table->unsignedSmallInteger('positions')->default(1);
            // draft | pending | published | rejected | suspended | expired | closed
            $table->string('status', 20)->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->text('moderation_reason')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->unsignedInteger('views_count')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'expires_at']);
            $table->index(['status', 'published_at']);

            if (Schema::getConnection()->getDriverName() === 'mysql') {
                $table->fullText(['title', 'description']);
            }
        });

        Schema::create('job_skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_offer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_required')->default(true);
            $table->unique(['job_offer_id', 'skill_id']);
        });

        // Historique du cycle de vie et de la modération des offres
        Schema::create('job_offer_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_offer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('saved_job_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_offer_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'job_offer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_job_offers');
        Schema::dropIfExists('job_offer_status_histories');
        Schema::dropIfExists('job_skills');
        Schema::dropIfExists('job_offers');
    }
};
