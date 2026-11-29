<?php

namespace Database\Seeders;

use App\Enums\AccountType;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_EMAIL', 'admin@zaoki.local');

        if (User::where('email', $email)->exists()) {
            return;
        }

        $password = env('ADMIN_PASSWORD') ?: Str::password(16);

        $admin = User::create([
            'name' => 'Administrateur',
            'email' => $email,
            'password' => $password,
            'account_type' => AccountType::Staff,
            'terms_accepted_at' => now(),
            'terms_version' => config('zaoki.legal.terms_version'),
            'privacy_accepted_at' => now(),
            'privacy_version' => config('zaoki.legal.privacy_version'),
        ]);
        $admin->forceFill(['email_verified_at' => now()])->save();
        $admin->assignRole(Role::ADMIN);

        if (! env('ADMIN_PASSWORD')) {
            $this->command?->warn("Compte administrateur créé : $email / $password (changez ce mot de passe).");
        }
    }
}
