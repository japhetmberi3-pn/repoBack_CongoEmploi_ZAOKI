<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            ReferenceSeeder::class,
            PlanSeeder::class,
            SettingSeeder::class,
            AdminUserSeeder::class,
        ]);

        // Données de démonstration uniquement en local
        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}
