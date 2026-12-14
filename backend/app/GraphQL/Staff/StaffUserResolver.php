<?php

namespace App\GraphQL\Staff;

use App\Models\Member;
use App\Models\MemberProfileChange;
use App\Models\Scopes\TenantScope;
use App\Models\User;
use App\Support\Phone;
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

    /**
     * Un membre du dahira rejoint l'équipe : compte créé depuis sa fiche
     * (nom, téléphone de connexion, email s'il en a un) et rattaché à elle.
     */
    public function create(null $root, array $args): User
    {
        $admin = $this->authorize();
        $input = $args['input'];
        $role = $this->role($input['role']);

        // TenantScope + contrôle explicite du dahira
        $member = Member::find($input['member_id']);
        if (! $member) {
            throw ValidationException::withMessages(['member_id' => 'Membre introuvable.']);
        }
        $this->assertDahira($admin, (int) $member->dahira_id);
        if (! $member->is_active) {
            throw ValidationException::withMessages(['member_id' => 'Ce membre est inactif.']);
        }
        if ($member->user_id) {
            throw ValidationException::withMessages(['member_id' => "{$member->first_name} {$member->last_name} a déjà un compte du bureau."]);
        }

        $phone = Phone::normalize($member->phone);
        if ($phone === null) {
            throw ValidationException::withMessages(['member_id' => 'Ce membre n\'a pas de téléphone valide : complétez sa fiche, c\'est son identifiant de connexion.']);
        }
        if (User::where('phone', $phone)->exists()) {
            throw ValidationException::withMessages(['member_id' => 'Ce téléphone est déjà l\'identifiant d\'un autre compte.']);
        }
        $email = $member->email ? mb_strtolower(trim($member->email)) : null;
        if ($email && User::where('email', $email)->exists()) {
            $email = null; // email déjà pris par un autre compte : connexion par téléphone uniquement
        }

        return DB::transaction(function () use ($input, $member, $role, $phone, $email, $admin) {
            $user = User::create([
                'name'      => trim("{$member->first_name} {$member->last_name}"),
                'email'     => $email,
                'phone'     => $phone,
                'password'  => Hash::make($input['password']),
                'dahira_id' => $member->dahira_id,
            ]);
            $user->syncRoles([$role]);
            $user->syncPermissions($this->extra($role, $input['permissions'] ?? []));
            $member->forceFill(['user_id' => $user->id])->save();
            MemberProfileChange::withoutGlobalScope(TenantScope::class)->create([
                'dahira_id' => $member->dahira_id, 'member_id' => $member->id, 'field' => 'user_id',
                'before' => null, 'after' => $phone, 'actor_user_id' => $admin->id,
            ]);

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

    /** Désactive (connexion refusée, sessions coupées) ou réactive un compte de l'équipe. */
    public function setActive(null $root, array $args): User
    {
        $admin = $this->authorize();
        $user = User::findOrFail($args['id']);

        if ($user->hasRole('super_admin')) {
            throw new AuthorizationException('Le compte du super administrateur ne se désactive pas ici.');
        }
        $this->assertDahira($admin, (int) $user->dahira_id);
        if ($user->id === $admin->id) {
            throw ValidationException::withMessages(['id' => 'Vous ne pouvez pas désactiver votre propre compte.']);
        }

        $active = (bool) $args['active'];
        if (! $active && $user->hasRole('admin') && ! $this->otherActiveAdmin($user)) {
            throw ValidationException::withMessages(['id' => 'C\'est le dernier administrateur actif du dahira : nommez-en un autre avant.']);
        }

        DB::transaction(function () use ($user, $active) {
            $user->forceFill(['deactivated_at' => $active ? null : now()])->save();
            if (! $active) {
                $user->tokens()->delete();
            }
        });

        return $user->fresh();
    }

    private function otherActiveAdmin(User $user): bool
    {
        return User::role('admin')->where('dahira_id', $user->dahira_id)
            ->where('id', '!=', $user->id)->whereNull('deactivated_at')->exists();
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
