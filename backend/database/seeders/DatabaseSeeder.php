<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Rôles du bureau et leurs permissions (App\Support\Permissions)
        $this->call(RolesAndPermissionsSeeder::class);

        // Crée le super admin, puis le Dahira + l'admin
        $this->call([
            SuperAdminSeeder::class,
            DahiraSeeder::class,
            MemberCategorySeeder::class,
            HouseSeeder::class,
            MemberSeeder::class,
        ]);
    }
}
