<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_offer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('resume_id')->nullable()->constrained()->nullOnDelete();
            $table->text('cover_message')->nullable();
            // received | reviewing | shortlisted | interview | accepted | rejected | withdrawn
            $table->string('status', 20)->default('received')->index();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            // Instantané du CV au moment de la candidature (le CV peut être remplacé ensuite)
            $table->string('resume_snapshot_path')->nullable();
            $table->timestamps();

            // Empêche les candidatures en double, y compris en cas de requêtes concurrentes
            $table->unique(['job_offer_id', 'candidate_profile_id']);
        });

        Schema::create('application_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->text('note')->nullable();               // note interne recruteur
            $table->boolean('visible_to_candidate')->default(true);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('scheduled_at');
            $table->unsignedSmallInteger('duration_minutes')->default(30);
            // in_person | phone | video
            $table->string('mode', 20);
            $table->string('location')->nullable();
            $table->string('meeting_url')->nullable(); // lien externe (Meet, Zoom…)
            $table->string('phone', 30)->nullable();
            $table->text('instructions')->nullable();
            // proposed | confirmed | reschedule_requested | cancelled | completed
            $table->string('status', 30)->default('proposed')->index();
            $table->text('candidate_comment')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interviews');
        Schema::dropIfExists('application_status_histories');
        Schema::dropIfExists('applications');
    }
};
