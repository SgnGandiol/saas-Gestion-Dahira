<?php

namespace App\GraphQL\Member;

use App\Models\Member;
use App\Models\MemberDevice;
use App\Models\Scopes\TenantScope;
use App\Models\User;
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
    private const ROLES = ['super_admin', 'admin', 'secretaire'];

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
            ->withCount(['devices as active_devices' => fn ($q) => $q->whereNull('revoked_at')])
            ->withMax(['devices as last_seen_at' => fn ($q) => $q->whereNull('revoked_at')], 'last_used_at')
            ->withMax(['loginLinks as pending_link_expires_at' => fn ($q) => $q->usable()], 'expires_at')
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
        ])->all();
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

        if ($device->revoked_at === null) {
            $device->forceFill(['revoked_at' => now()])->save();
        }

        return self::device($device);
    }

    private function authorize(): User
    {
        $user = Auth::guard('sanctum')->user();

        if (! $user instanceof User || ! $user->hasAnyRole(self::ROLES)) {
            throw new AuthorizationException('Seuls les administrateurs et secrétaires gèrent les accès des membres.');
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

    private static function device(MemberDevice $d): array
    {
        return [
            'id'           => $d->id,
            'user_agent'   => $d->user_agent,
            'last_used_at' => $d->last_used_at,
            'revoked_at'   => $d->revoked_at,
            'created_at'   => $d->created_at,
        ];
    }
}
