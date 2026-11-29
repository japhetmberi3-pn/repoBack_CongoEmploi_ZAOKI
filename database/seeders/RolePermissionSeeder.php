<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public const PERMISSIONS = [
        // Modération
        'jobs.moderate' => ['Modérer les offres', 'moderation'],
        'companies.verify' => ['Vérifier les entreprises et justificatifs', 'moderation'],
        'companies.exception' => ['Accorder une dérogation de publication', 'moderation'],
        'reports.manage' => ['Traiter les signalements', 'moderation'],
        // Administration
        'users.manage' => ['Gérer les comptes utilisateurs', 'administration'],
        'roles.manage' => ['Modifier les rôles des utilisateurs', 'administration'],
        'plans.manage' => ['Gérer les plans et abonnements', 'administration'],
        'references.manage' => ['Gérer les référentiels', 'administration'],
        'settings.manage' => ['Gérer les paramètres', 'administration'],
        'audit.view' => ["Consulter le journal d'audit", 'administration'],
        'stats.view' => ['Consulter les statistiques', 'administration'],
    ];

    public const ROLES = [
        Role::CANDIDATE => ['Candidat', 'Gère son profil, ses CV et ses candidatures.', []],
        Role::RECRUITER => ['Recruteur', 'Gère ses entreprises, ses offres et les candidatures reçues.', []],
        Role::MODERATOR => ['Modérateur', 'Examine les offres, entreprises et signalements.', [
            'jobs.moderate', 'companies.verify', 'reports.manage', 'stats.view',
        ]],
        // L'administrateur possède implicitement toutes les permissions
        Role::ADMIN => ['Administrateur', 'Accès complet à la plateforme.', '*'],
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $name => [$label, $group]) {
            Permission::updateOrCreate(['name' => $name], ['label' => $label, 'group' => $group]);
        }

        foreach (self::ROLES as $name => [$label, $description, $permissions]) {
            $role = Role::updateOrCreate(['name' => $name], ['label' => $label, 'description' => $description]);

            $ids = $permissions === '*'
                ? Permission::pluck('id')
                : Permission::whereIn('name', $permissions)->pluck('id');

            $role->permissions()->sync($ids);
        }
    }
}
