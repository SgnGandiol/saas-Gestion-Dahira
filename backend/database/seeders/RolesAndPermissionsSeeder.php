<?php

namespace Database\Seeders;

use App\Support\Permissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Rôles du bureau et leurs permissions par défaut (App\Support\Permissions).
 * Idempotent : relançable sans effet de bord. Les permissions individuelles
 * des comptes ne sont jamais modifiées.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (array_keys(Permissions::CATALOG) as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        // Permission retirée du catalogue : supprimée (rôles et comptes)
        Permission::where('guard_name', 'web')->whereNotIn('name', array_keys(Permissions::CATALOG))->delete();

        foreach (Permissions::ROLES as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web'])
                ->syncPermissions(Permissions::forRole($roleName));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->command?->info(sprintf('%d permissions, %d rôles synchronisés.', count(Permissions::CATALOG), count(Permissions::ROLES)));
    }
}
