<?php

namespace App\GraphQL\Member;

use App\Models\Member;
use App\Models\MemberDevice;
use App\Models\MemberLoginLink;
use App\Models\MemberProfileChange;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use App\Models\Scopes\TenantScope;
use App\Models\User;
use App\Support\Permissions;
use App\Services\MemberLoginService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;

/**
 * Côté admin : distribution des accès membres (@guard(with: ["sanctum"])).
 *
 * Réservé aux rôles qui gèrent les membres. Le membre et l'appareil sont
 * chargés via TenantScope : un admin ne voit que ceux de son dahira.
 */
class MemberAccessResolver
{

    private const BATCH_MAX = 200;

    public function __construct(private readonly MemberLoginService $login) {}

    public function generate(null $root, array $args): array
    {
        $user   = $this->authorize();
        $member = $this->member($user, $args['member_id']);

        if (! $member->is_active) {
            throw new AuthorizationException('Ce membre est désactivé.');
        }

        $issued = $this->login->issue($member, $user);

        return [
            'member_id'  => $member->id,
            'full_name'  => trim("{$member->first_name} {$member->last_name}"),
            'phone'      => $member->phone,
            'url'        => $issued['url'],
            'code'       => $issued['code'],
            'expires_at' => $issued['link']->expires_at,
            'created_at' => $issued['link']->created_at,
        ];
    }

    /** Génération en lot (liste à copier-coller). */
    public function generateMany(null $root, array $args): array
    {
        $user = $this->authorize();
        $ids  = array_values(array_unique(array_map('intval', $args['member_ids'])));

        if (count($ids) > self::BATCH_MAX) {
            throw new AuthorizationException('Maximum ' . self::BATCH_MAX . ' membres à la fois.');
        }

        // Sans TenantScope puis vérification explicite : un membre étranger
        // dans le lot fait échouer toute la demande au lieu d'être ignoré.
        $members = Member::withoutGlobalScope(TenantScope::class)->whereIn('id', $ids)->get();
        foreach ($members as $member) {
            $this->assertSameDahira($user, $member->dahira_id);
        }
        $members = $members->where('is_active', true);

        return $members
            ->sortBy(fn (Member $m) => mb_strtolower("{$m->first_name} {$m->last_name}"))
            ->map(function (Member $member) use ($user) {
                $issued = $this->login->issue($member, $user);

                return [
                    'member_id'  => $member->id,
                    'full_name'  => trim("{$member->first_name} {$member->last_name}"),
                    'phone'      => $member->phone,
                    'url'        => $issued['url'],
                    'code'       => $issued['code'],
                    'expires_at' => $issued['link']->expires_at,
                    'created_at' => $issued['link']->created_at,
                ];
            })
            ->values()
            ->all();
    }

    /** État des accès de tous les membres d'un dahira. */
    public function overview(null $root, array $args): array
    {
        $user     = $this->authorize();
        $dahiraId = (int) $args['dahira_id'];
        $this->assertSameDahira($user, $dahiraId);

        $members = Member::where('dahira_id', $dahiraId)
            ->with('category')
            ->withCount(['devices as active_devices' => fn ($q) => $q->active()])
            ->withMax(['devices as last_seen_at' => fn ($q) => $q->active()], 'last_used_at')
            ->withMax(['loginLinks as pending_link_expires_at' => fn ($q) => $q->usable()->where('kind', 'link')->whereNotNull('expires_at')], 'expires_at')
            ->withMax(['loginLinks as link_created_at' => fn ($q) => $q->usable()->where('kind', 'link')->whereNull('expires_at')], 'created_at')
            ->orderBy('first_name')->orderBy('last_name')
            ->get();

        return $members->map(fn (Member $m) => [
            'member_id'               => $m->id,
            'full_name'               => trim("{$m->first_name} {$m->last_name}"),
            'phone'                   => $m->phone,
            'gender'                  => $m->gender,
            'is_active'               => (bool) $m->is_active,
            'category_label'          => $m->category?->name,
            'active_devices'          => (int) $m->active_devices,
            'last_seen_at'            => $m->last_seen_at,
            'pending_link_expires_at' => $m->pending_link_expires_at,
            'link_created_at'         => $m->link_created_at,
        ])->all();
    }

    /**
     * Liens permanents de tous les membres actifs, réaffichables (lien + code).
     * Un membre sans lien (ou avec un ancien lien non réaffichable) a url = null.
     */
    public function links(null $root, array $args): array
    {
        $user     = $this->authorize();
        $dahiraId = (int) $args['dahira_id'];
        $this->assertSameDahira($user, $dahiraId);

        $members = Member::where('dahira_id', $dahiraId)
            ->where('is_active', true)
            ->withCount(['devices as active_devices' => fn ($q) => $q->active()])
            ->withMax(['devices as last_seen_at' => fn ($q) => $q->active()], 'last_used_at')
            ->orderBy('first_name')->orderBy('last_name')
            ->get();

        $links = MemberLoginLink::where('dahira_id', $dahiraId)
            ->where('kind', MemberLoginLink::KIND_LINK)
            ->whereNull('expires_at')
            ->usable()
            ->orderBy('id')
            ->get()
            ->keyBy('member_id');                      // le plus récent l'emporte

        return $members->map(function (Member $m) use ($links) {
            $link  = $links->get($m->id);
            $token = $link?->token_encrypted;

            return [
                'member_id'      => $m->id,
                'full_name'      => trim("{$m->first_name} {$m->last_name}"),
                'phone'          => $m->phone,
                'url'            => $token ? MemberLoginService::url($token) : null,
                'code'           => $token ? $link->code_encrypted : null,
                'created_at'     => $link?->created_at,
                'uses_count'     => (int) ($link?->uses_count ?? 0),
                'link_last_used' => $link?->last_used_at,
                'active_devices' => (int) $m->active_devices,
                'last_seen_at'   => $m->last_seen_at,
            ];
        })->all();
    }

    /**
     * Rattache (ou détache, user_id null) le compte du bureau d'un responsable à sa fiche de membre.
     * Administrateurs uniquement ; même dahira ; un compte = une fiche.
     */
    public function linkUser(null $root, array $args): Member
    {
        $admin = Auth::guard('sanctum')->user();
        if (! $admin instanceof User || ! $admin->can(Permissions::USERS_MANAGE)) {
            throw new AuthorizationException('Votre compte ne gère pas les comptes de l\'équipe.');
        }
        $member = $this->member($admin, $args['member_id']);

        $user = null;
        if (! empty($args['user_id'])) {
            $user = User::find($args['user_id']);
            // Le super administrateur n'a pas de dahira : seul lui-même peut rattacher son compte
            $selfSuperAdmin = $user && $user->id === $admin->id && $user->hasRole('super_admin');
            if (! $user || (! $selfSuperAdmin && (int) $user->dahira_id !== (int) $member->dahira_id)) {
                throw ValidationException::withMessages(['user_id' => 'Ce compte n\'appartient pas au dahira du membre.']);
            }
            $other = Member::withoutGlobalScope(TenantScope::class)
                ->where('user_id', $user->id)->where('id', '!=', $member->id)->first();
            if ($other) {
                throw ValidationException::withMessages(['user_id' => "Ce compte est déjà rattaché à {$other->first_name} {$other->last_name}."]);
            }
        }

        $current = $member->user_id ? User::find($member->user_id) : null;
        if ($current && (int) $current->id !== (int) $user?->id && $current->isActive()
            && ! $current->hasRole('super_admin') && $current->hasAnyRole(Permissions::STAFF_ROLES)) {
            throw ValidationException::withMessages(['user_id' => "{$current->name} fait partie de l'équipe : désactivez d'abord son compte (Paramètres → Équipe dirigeante)."]);
        }
        $before = $current?->email ?? $current?->phone;
        if ((int) $member->user_id === (int) $user?->id) {
            return $member;
        }

        DB::transaction(function () use ($member, $user, $before, $admin) {
            MemberProfileChange::withoutGlobalScope(TenantScope::class)->create([
                'dahira_id' => $member->dahira_id, 'member_id' => $member->id, 'field' => 'user_id',
                'before' => $before, 'after' => $user?->email ?? $user?->phone, 'actor_user_id' => $admin->id,
            ]);
            $member->forceFill(['user_id' => $user?->id])->save();
        });

        return $member->refresh();
    }

    /** Modifications faites par le membre sur son profil (plus récentes d'abord). */
    public function profileChanges(null $root, array $args): array
    {
        $member = $this->member($this->authorize(), $args['member_id']);

        return MemberProfileChange::where('member_id', $member->id)
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (MemberProfileChange $c) => [
                'id' => $c->id, 'field' => $c->field, 'before' => $c->before, 'after' => $c->after,
                'by_office' => $c->actor_user_id !== null, 'created_at' => $c->created_at,
            ])
            ->all();
    }

    public function devices(null $root, array $args): array
    {
        $member = $this->member($this->authorize(), $args['member_id']);

        return MemberDevice::where('member_id', $member->id)
            ->orderByRaw('revoked_at IS NOT NULL')
            ->orderByDesc('last_used_at')
            ->get()
            ->map(fn (MemberDevice $d) => self::device($d))
            ->all();
    }

    public function revoke(null $root, array $args): array
    {
        $user   = $this->authorize();
        $device = MemberDevice::findOrFail($args['id']);
        $this->assertSameDahira($user, $device->dahira_id);

        $device->revoke('admin');

        return self::device($device);
    }

    private function authorize(): User
    {
        $user = Auth::guard('sanctum')->user();

        if (! $user instanceof User || ! $user->can(Permissions::MEMBER_ACCESS_MANAGE)) {
            throw new AuthorizationException('Votre compte ne gère pas les accès des membres.');
        }

        return $user;
    }

    /**
     * Vérification explicite du dahira : TenantScope peut être résolu depuis
     * l'en-tête X-Tenant-ID, fourni par le client.
     */
    private function member(User $user, $id): Member
    {
        $member = Member::findOrFail($id);
        $this->assertSameDahira($user, $member->dahira_id);

        return $member;
    }

    private function assertSameDahira(User $user, int $dahiraId): void
    {
        if (! $user->hasRole('super_admin') && (int) $user->dahira_id !== $dahiraId) {
            throw new AuthorizationException('Ce membre n\'appartient pas à votre dahira.');
        }
    }

    public static function device(MemberDevice $d): array
    {
        // Inutilisé depuis IDLE_DAYS mais pas encore traité par la tâche quotidienne
        $idle = $d->revoked_at === null && $d->last_used_at?->lt(now()->subDays(MemberDevice::IDLE_DAYS));

        return [
            'id'             => $d->id,
            'user_agent'     => $d->user_agent,
            'label'          => MemberDevice::label($d->user_agent),
            'last_used_at'   => $d->last_used_at,
            'revoked_at'     => $idle ? $d->last_used_at->copy()->addDays(MemberDevice::IDLE_DAYS) : $d->revoked_at,
            'revoked_reason' => $idle ? 'idle' : $d->revoked_reason,
            'created_at'     => $d->created_at,
        ];
    }
}
