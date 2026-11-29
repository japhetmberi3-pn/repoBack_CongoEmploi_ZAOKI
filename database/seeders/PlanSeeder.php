<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * Formules ZAOKI (rapport de mise à jour, § 4) — tarifs indicatifs en XAF, à valider avant le lancement commercial.
 * Gratuit pour les candidats ; payant pour les recruteurs : sans formule active, une entreprise peut préparer
 * des brouillons mais pas soumettre d'offre à publication.
 *
 * - max_active_jobs : offres simultanément en attente ou publiées (null = sur mesure / illimité)
 * - features.jobs_per_subscription : nombre total d'offres soumises sur la période (publication ponctuelle)
 */
class PlanSeeder extends Seeder
{
    /** Anciennes formules « Congo Emploi » : conservées en base (abonnements historiques) mais désactivées. */
    private const LEGACY = ['gratuit', 'pme', 'premium'];

    public function run(): void
    {
        $plans = [
            [
                'slug' => 'ponctuelle', 'name' => 'Publication ponctuelle', 'price' => 5000, 'billing_period' => 'one_time',
                'description' => '1 offre publiée pendant 30 jours.',
                'max_active_jobs' => 1, 'job_duration_days' => 30, 'max_recruiters' => 1,
                'features' => ['jobs_per_subscription' => 1, 'featured_jobs' => 0, 'candidate_search' => false], 'sort_order' => 1,
            ],
            [
                'slug' => 'starter', 'name' => 'Starter', 'price' => 15000, 'billing_period' => 'monthly',
                'description' => "Jusqu'à 3 offres actives, publiées 30 jours.",
                'max_active_jobs' => 3, 'job_duration_days' => 30, 'max_recruiters' => 1,
                'features' => ['featured_jobs' => 0, 'candidate_search' => false], 'sort_order' => 2,
            ],
            [
                'slug' => 'business', 'name' => 'Business', 'price' => 35000, 'billing_period' => 'monthly',
                'description' => "Jusqu'à 10 offres actives, publiées 45 jours, 3 recruteurs.",
                'max_active_jobs' => 10, 'job_duration_days' => 45, 'max_recruiters' => 3,
                'features' => ['featured_jobs' => 2, 'candidate_search' => true], 'sort_order' => 3,
            ],
            [
                'slug' => 'enterprise', 'name' => 'Enterprise', 'price' => 75000, 'billing_period' => 'monthly',
                'description' => 'À partir de 75 000 FCFA/mois : offre adaptée aux besoins (volume, recruteurs, accompagnement).',
                'max_active_jobs' => null, 'job_duration_days' => 60, 'max_recruiters' => null,
                'features' => ['featured_jobs' => 10, 'candidate_search' => true, 'priority_support' => true, 'custom_pricing' => true], 'sort_order' => 4,
            ],
        ];

        foreach ($plans as $plan) {
            Plan::updateOrCreate(['slug' => $plan['slug']], [
                'currency' => 'XAF',
                'is_active' => true,
                'is_default' => false,
                ...$plan,
            ]);
        }

        Plan::whereIn('slug', self::LEGACY)->update(['is_active' => false, 'is_default' => false]);
    }
}
