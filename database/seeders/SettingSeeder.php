<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            'registration.phone_required' => [false, "Téléphone obligatoire à l'inscription"],
            'candidates.default_visibility' => ['private', 'Visibilité par défaut du profil candidat'],
            'jobs.require_moderation' => [true, 'Les offres passent par la modération avant publication'],
            'data_retention.closed_account_days' => [365, 'Durée de conservation des données après fermeture de compte (à valider)'],
            'support.email' => ['support@zaoki.cg', 'Adresse e-mail du support'],
            'support.whatsapp' => [null, 'Numéro WhatsApp du support (lien wa.me)'],
        ];

        foreach ($settings as $key => [$value, $description]) {
            Setting::firstOrCreate(['key' => $key], ['value' => $value, 'description' => $description]);
        }
    }
}
