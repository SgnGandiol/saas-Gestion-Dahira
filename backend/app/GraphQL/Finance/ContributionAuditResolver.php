<?php

namespace App\GraphQL\Finance;

use App\Models\Contribution;
use App\Models\ContributionAudit;
use App\Models\Member;
use App\Models\User;
use GraphQL\Error\Error;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Traçabilité des paiements, côté tableau de bord :
 * financiers (membres autorisés à encaisser), corrections, annulations, historique.
 */
final class ContributionAuditResolver
{
    /** Voir l'historique, corriger, annuler un paiement. */
    private const FINANCE_ROLES = ['super_admin', 'admin', 'tresorier'];

    /** Désigner les financiers. */
    private const ADMIN_ROLES = ['super_admin', 'admin'];

    public function setCollector(null $root, array $args): Member
    {
        $this->requireRole(self::ADMIN_ROLES, 'Seul un administrateur peut désigner les financiers.');

        // TenantScope : seul un membre du dahira du compte est trouvé
        $member = Member::findOrFail($args['member_id']);
        $member->update(['is_collector' => (bool) $args['is_collector']]);

        return $member;
    }

    public function update(null $root, array $args): Contribution
    {
        $this->requireRole(self::FINANCE_ROLES, 'Seuls l\'administrateur et le trésorier corrigent un paiement.');

        $c = Contribution::findOrFail($args['id']);
        $data = array_intersect_key($args['input'], array_flip(['amount', 'paid_at', 'status', 'notes']));
        if (array_key_exists('amount', $data) && (float) $data['amount'] <= 0) {
            throw ValidationException::withMessages(['amount' => 'Le montant doit être positif.']);
        }
        $c->update($data);

        return $c->fresh();
    }

    public function cancel(null $root, array $args): Contribution
    {
        $this->requireRole(self::FINANCE_ROLES, 'Seuls l\'administrateur et le trésorier annulent un paiement.');

        // La portée « non annulé » fait qu'un paiement déjà annulé n'est pas trouvé
        $c = Contribution::find($args['id']);
        if (! $c) {
            throw new Error('Paiement introuvable ou déjà annulé.');
        }
        $c->update(['cancelled_at' => now(), 'cancel_reason' => $args['reason'] ?? null]);

        return $c;
    }

    public function history(null $root, array $args): array
    {
        $user = $this->requireRole(self::FINANCE_ROLES, 'Accès réservé à l\'administrateur et au trésorier.');
        $dahiraId = (int) $args['dahira_id'];
        if (! $user->hasRole('super_admin') && (int) $user->dahira_id !== $dahiraId) {
            throw new Error('Accès refusé à ce dahira.');
        }

        $base = ContributionAudit::query()
            ->where('contribution_audits.dahira_id', $dahiraId)
            ->when($args['action'] ?? null, fn ($q, $a) => $q->where('contribution_audits.action', $a))
            ->when($args['from'] ?? null, fn ($q, $d) => $q->where('contribution_audits.created_at', '>=', $d.' 00:00:00'))
            ->when($args['to'] ?? null, fn ($q, $d) => $q->where('contribution_audits.created_at', '<=', $d.' 23:59:59'));

        // Synthèse par auteur (sur la période, tous auteurs confondus)
        $authors = $this->authors(clone $base);

        $filtered = (clone $base)
            ->when(($args['author'] ?? null) !== null, function ($q) use ($args) {
                [$kind, $id] = array_pad(explode(':', (string) $args['author'], 2), 2, null);
                match ($kind) {
                    'user'   => $q->where('actor_user_id', (int) $id),
                    'member' => $q->where('actor_member_id', (int) $id),
                    default  => $q->whereNull('actor_user_id')->whereNull('actor_member_id'),
                };
            });

        $total = (clone $filtered)->count();
        $limit = max(1, min((int) ($args['limit'] ?? 200), 500));

        $entries = $filtered
            ->with(['contribution.member' => fn ($q) => $q->withoutGlobalScopes(), 'contribution.event' => fn ($q) => $q->withoutGlobalScopes(), 'actorUser', 'actorMember'])
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (ContributionAudit $a) => $this->entry($a))
            ->all();

        return ['total' => $total, 'entries' => $entries, 'authors' => $authors];
    }

    // ── internes ─────────────────────────────────────────────────

    private function authors($query): array
    {
        $rows = $query
            ->leftJoin('contributions', 'contributions.id', '=', 'contribution_audits.contribution_id')
            ->groupBy('contribution_audits.actor_user_id', 'contribution_audits.actor_member_id')
            ->select([
                'contribution_audits.actor_user_id',
                'contribution_audits.actor_member_id',
                DB::raw("SUM(CASE WHEN contribution_audits.action = 'created' THEN 1 ELSE 0 END) AS created_count"),
                DB::raw("SUM(CASE WHEN contribution_audits.action = 'created' AND contributions.cancelled_at IS NULL THEN contributions.amount ELSE 0 END) AS created_amount"),
                DB::raw("SUM(CASE WHEN contribution_audits.action = 'updated' THEN 1 ELSE 0 END) AS updated_count"),
                DB::raw("SUM(CASE WHEN contribution_audits.action = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_count"),
            ])
            ->get();

        $users   = User::whereIn('id', $rows->pluck('actor_user_id')->filter())->pluck('name', 'id');
        $members = Member::withoutGlobalScopes()->whereIn('id', $rows->pluck('actor_member_id')->filter())->get()->keyBy('id');

        return $rows->map(function ($r) use ($users, $members) {
            [$kind, $id, $name] = $this->actorOf($r->actor_user_id, $r->actor_member_id,
                $users[$r->actor_user_id] ?? null, $members[$r->actor_member_id] ?? null);

            return [
                'key'             => $id ? "$kind:$id" : $kind,
                'actor_kind'      => $kind,
                'actor_id'        => $id,
                'actor_name'      => $name,
                'created_count'   => (int) $r->created_count,
                'created_amount'  => (float) $r->created_amount,
                'updated_count'   => (int) $r->updated_count,
                'cancelled_count' => (int) $r->cancelled_count,
            ];
        })->sortByDesc('created_amount')->values()->all();
    }

    private function entry(ContributionAudit $a): array
    {
        $c = $a->contribution;
        [$kind, $id, $name] = $this->actorOf($a->actor_user_id, $a->actor_member_id, $a->actorUser?->name, $a->actorMember);

        return [
            'id'                => $a->id,
            'action'            => $a->action,
            'created_at'        => $a->created_at,
            'actor_kind'        => $kind,
            'actor_id'          => $id,
            'actor_name'        => $name,
            'contribution_id'   => $a->contribution_id,
            'member_name'       => $c?->member ? trim("{$c->member->first_name} {$c->member->last_name}") : null,
            'contribution_type' => $c?->type,
            'event_name'        => $c?->event?->name,
            'amount'            => $c ? (float) $c->amount : null,
            'paid_at'           => $c?->paid_at,
            'period'            => $c?->period,
            'cancelled'         => $c?->cancelled_at !== null,
            'changes'           => collect($a->changes ?? [])->map(fn ($v, $field) => [
                'field'  => $field,
                'before' => isset($v[0]) ? (string) $v[0] : null,
                'after'  => isset($v[1]) ? (string) $v[1] : null,
            ])->values()->all(),
        ];
    }

    /** @return array{0: string, 1: ?int, 2: string} */
    private function actorOf(?int $userId, ?int $memberId, ?string $userName, ?Member $member): array
    {
        if ($userId) {
            return ['user', $userId, $userName ?? 'Compte supprimé'];
        }
        if ($memberId) {
            return ['member', $memberId, $member ? trim("{$member->first_name} {$member->last_name}") : 'Membre supprimé'];
        }

        return ['unknown', null, 'Auteur inconnu'];
    }

    private function requireRole(array $roles, string $message): User
    {
        $user = Auth::guard('sanctum')->user();
        if (! $user instanceof User || ! $user->hasAnyRole($roles)) {
            throw new Error($message);
        }

        return $user;
    }
}
