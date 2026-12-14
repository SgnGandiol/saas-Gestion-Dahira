<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;

/** Pose les permissions du bureau au déploiement (seeder idempotent). */
return new class extends Migration
{
    public function up(): void
    {
        (new RolesAndPermissionsSeeder())->run();
    }

    public function down(): void
    {
        // Les permissions restent : les retirer bloquerait tous les comptes du bureau.
    }
};
