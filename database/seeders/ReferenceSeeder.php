<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\Department;
use App\Models\Sector;
use App\Models\Skill;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ReferenceSeeder extends Seeder
{
    /** Départements => villes principales. Lancement : Brazzaville uniquement (activable ensuite). */
    private const DEPARTMENTS = [
        'Brazzaville' => ['Brazzaville'],
        'Pointe-Noire' => ['Pointe-Noire'],
        'Bouenza' => ['Nkayi', 'Madingou', 'Mouyondzi'],
        'Cuvette' => ['Owando', 'Oyo', 'Makoua'],
        'Cuvette-Ouest' => ['Ewo', 'Kellé'],
        'Kouilou' => ['Hinda', 'Madingo-Kayes'],
        'Lékoumou' => ['Sibiti'],
        'Likouala' => ['Impfondo'],
        'Niari' => ['Dolisie', 'Mossendjo'],
        'Plateaux' => ['Djambala', 'Gamboma'],
        'Pool' => ['Kinkala'],
        'Sangha' => ['Ouesso'],
    ];

    private const ACTIVE_AT_LAUNCH = ['Brazzaville', 'Pointe-Noire'];

    private const SECTORS = [
        'Administration publique', 'Agriculture et agroalimentaire', 'Banque, finance et assurance',
        'BTP et construction', 'Commerce et distribution', 'Communication et marketing',
        'Éducation et formation', 'Énergie', 'Hôtellerie, restauration et tourisme',
        'Industrie', 'Informatique et numérique', 'Juridique', 'Logistique et transport',
        'Mines', 'ONG et organisations internationales', 'Pétrole et gaz', 'Ressources humaines',
        'Santé', 'Services aux entreprises', 'Télécommunications', 'Forêt et bois', 'Autre',
    ];

    private const SKILLS = [
        'Microsoft Excel', 'Microsoft Word', 'Comptabilité', 'Gestion de projet', 'Service client',
        'Vente', 'Négociation', 'Marketing digital', 'Community management', 'Rédaction',
        'Anglais', 'Français', 'Lingala', 'Kituba', 'Permis B', 'Conduite poids lourd',
        'PHP', 'Laravel', 'JavaScript', 'React', 'Python', 'SQL', 'Réseaux informatiques',
        'Maintenance informatique', 'Électricité', 'Plomberie', 'Mécanique', 'Soudure',
        'Logistique', 'Gestion de stock', 'Secrétariat', 'Ressources humaines', 'Paie',
        'Fiscalité', 'Audit', 'Hygiène et sécurité (HSE)', 'Soins infirmiers', 'Enseignement',
    ];

    public function run(): void
    {
        foreach (self::DEPARTMENTS as $department => $cities) {
            $active = in_array($department, self::ACTIVE_AT_LAUNCH, true);
            $dep = Department::updateOrCreate(['slug' => Str::slug($department)], ['name' => $department, 'is_active' => $active]);

            foreach ($cities as $city) {
                City::updateOrCreate(
                    ['slug' => Str::slug($city)],
                    ['name' => $city, 'department_id' => $dep->id, 'is_active' => $active],
                );
            }
        }

        foreach (self::SECTORS as $sector) {
            Sector::updateOrCreate(['slug' => Str::slug($sector)], ['name' => $sector]);
        }

        foreach (self::SKILLS as $skill) {
            Skill::updateOrCreate(['slug' => Str::slug($skill)], ['name' => $skill, 'is_validated' => true]);
        }
    }
}
