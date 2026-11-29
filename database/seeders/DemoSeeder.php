<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\JobOffer;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Données fictives pour le développement local (mot de passe : « password »). */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('email', 'recruteur@demo.cg')->exists()) {
            return;
        }

        $recruiter = User::factory()->recruiter()->create(['name' => 'Recruteur Démo', 'email' => 'recruteur@demo.cg']);
        User::factory()->candidate(['first_name' => 'Candidat', 'last_name' => 'Démo', 'visibility' => 'verified_recruiters', 'contact_consent' => true])
            ->create(['name' => 'Candidat Démo', 'email' => 'candidat@demo.cg']);
        User::factory()->moderator()->create(['name' => 'Modérateur Démo', 'email' => 'moderateur@demo.cg']);

        $verified = Company::factory()->verified()->withMember($recruiter)->create(['public_name' => 'Congo Tech Solutions']);
        $pending = Company::factory()->withMember($recruiter)->create(['public_name' => 'Brazza Services', 'verification_status' => 'pending']);

        $skills = Skill::pluck('id');

        JobOffer::factory()->count(12)->published()->for($verified)->create(['author_id' => $recruiter->id])
            ->each(fn (JobOffer $job) => $job->skills()->attach($skills->random(3)));
        JobOffer::factory()->count(2)->pending()->for($verified)->create(['author_id' => $recruiter->id]);
        JobOffer::factory()->count(2)->for($pending)->create(['author_id' => $recruiter->id]);

        User::factory()->count(10)->candidate()->create();

        $this->command?->info('Comptes démo (mot de passe « password ») : recruteur@demo.cg, candidat@demo.cg, moderateur@demo.cg');
    }
}
