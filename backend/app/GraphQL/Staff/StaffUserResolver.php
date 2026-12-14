<?php

namespace App\GraphQL\Staff;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Comptes du bureau d'un dahira : rôle + permissions individuelles.
 * Permission users.manage (vérifiée aussi par MutationAccessDirective, avec le dahira_id).
 */
final class StaffUserResolver
{
    public function catalog(): array
    {
        return collect(Permissions::CATALOG)->map(fn ($meta, $code) => [
            'code'  => $code,
            'group' => $meta[0],
            'label' => $meta[1],
            'roles' => collect(Permissions::STAFF_ROLES)->filter(fn ($r) => in_array($code, Permissions::forRole($r), true))->values()->all(),
        ])->values()->all();
    }

    public function create(null $root, array $args): User
    {
        $admin = $this->authorize();
        $input = $args['input'];
        $dahiraId = (int) $input['dahira_id'];
        $this->assertDahira($admin, $dahiraId);
        $role = $this->role($input['role']);

        return DB::transaction(function () use ($input, $dahiraId, $role) {
            $user = User::create([
                'name'      => trim($input['name']),
                'email'     => mb_strtolower(trim($input['email'])),
                'password'  => Hash::make($input['password']),
                'dahira_id' => $dahiraId,
            ]);
            $user->syncRoles([$role]);
            $user->syncPermissions($this->extra($role, $input['permissions'] ?? []));

            return $user->fresh();
        });
    }

    public function update(null $root, array $args): User
    {
        $admin = $this->authorize();
        $user = User::findOrFail($args['id']);

        if ($user->hasRole('super_admin')) {
            throw new AuthorizationException('Le compte du super administrateur ne se modifie pas ici.');
        }
        $this->assertDahira($admin, (int) $user->dahira_id);
        $role = $this->role($args['role']);

        // Pas d'auto-rétrogradation : le dahira ne doit pas se retrouver sans administrateur
        if ($user->id === $admin->id && ! $admin->hasRole('super_admin') && $role !== 'admin') {
            throw ValidationException::withMessages(['role' => 'Vous ne pouvez pas changer votre propre rôle d\'administrateur.']);
        }

        DB::transaction(function () use ($user, $role, $args) {
            $user->syncRoles([$role]);
            $user->syncPermissions($this->extra($role, $args['permissions']));
        });

        return $user->fresh();
    }

    private function authorize(): User
    {
        $user = Auth::guard('sanctum')->user();
        if (! $user instanceof User || ! $user->can(Permissions::USERS_MANAGE)) {
            throw new AuthorizationException('Votre compte ne gère pas les comptes de l\'équipe.');
        }

        return $user;
    }

    private function assertDahira(User $admin, int $dahiraId): void
    {
        if (! $admin->hasRole('super_admin') && (int) $admin->dahira_id !== $dahiraId) {
            throw new AuthorizationException('Ce compte n\'appartient pas à votre dahira.');
        }
    }

    private function role(string $role): string
    {
        if (! in_array($role, Permissions::STAFF_ROLES, true)) {
            throw ValidationException::withMessages(['role' => 'Rôle invalide (admin, secretaire, tresorier ou organisateur).']);
        }

        return $role;
    }

    /** Permissions individuelles = demandées moins celles déjà données par le rôle. */
    private function extra(string $role, array $permissions): array
    {
        $unknown = array_diff($permissions, array_keys(Permissions::CATALOG));
        if ($unknown) {
            throw ValidationException::withMessages(['permissions' => 'Permission inconnue : '.implode(', ', $unknown)]);
        }

        return array_values(array_diff(array_unique($permissions), Permissions::forRole($role)));
    }
}
