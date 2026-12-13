<?php

namespace App\GraphQL\Queries;

use App\Models\Contribution;
use App\Models\DahiraEvent;
use App\Models\Member;
use App\Models\MemberCategory;
use App\Models\Scopes\TenantScope;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;

/**
 * Statistiques d'un événement (Ziar, Thiant…) par catégorie de membres.
 *
 * Montant dû par membre : celui fixé sur l'événement pour sa catégorie (0 sinon :
 * le montant hebdomadaire finance le Ziar annuel, pas les événements).
 * Restant : calculé membre par membre (un trop-perçu ne compense pas
 * la dette d'un autre membre). Seuls les membres actifs sont comptés.
 */
class EventStatsQuery
{
    private const STAFF_ROLES = ['super_admin', 'admin', 'tresorier', 'secretaire', 'organisateur'];

    public function stats(null $root, array $args): array
    {
        $user = Auth::guard('sanctum')->user();
        if (! $user instanceof User || ! $user->hasAnyRole(self::STAFF_ROLES)) {
            throw new AuthorizationException('Statistiques réservées aux responsables du dahira.');
        }

        $event = DahiraEvent::withoutGlobalScope(TenantScope::class)->with('categoryAmounts')->findOrFail($args['event_id']);
        if (! $user->hasRole('super_admin') && (int) $user->dahira_id !== (int) $event->dahira_id) {
            throw new AuthorizationException('Cet événement n\'appartient pas à votre dahira.');
        }

        $eventAmounts = $event->categoryAmounts->pluck('amount', 'member_category_id')->map(fn ($a) => (float) $a);

        $categories = MemberCategory::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $event->dahira_id)
            ->orderBy('sort_order')
            ->get()
            ->keyBy('id');

        $members = Member::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $event->dahira_id)
            ->where('is_active', true)
            ->get(['id', 'gender', 'member_category_id']);

        $paidByMember = Contribution::withoutGlobalScope(TenantScope::class)
            ->where('event_id', $event->id)
            ->where('type', '!=', 'transport')   // le transport a ses propres statistiques
            ->whereIn('status', ['paid', 'partial'])
            ->groupBy('member_id')
            ->selectRaw('member_id, SUM(amount) as total')
            ->pluck('total', 'member_id')
            ->map(fn ($t) => (float) $t);

        $buckets = [];
        foreach ($members as $member) {
            $category = $categories->get($member->member_category_id);
            $key      = $category?->id ?? 'none';

            $buckets[$key] ??= [
                'category_id'        => $category?->id,
                'code'               => $category?->name ?? '—',
                'label'              => $category?->label ?? 'Sans catégorie',
                'color'              => $category?->color ?? '#9ca3af',
                'sort'               => $category?->sort_order ?? PHP_INT_MAX,
                'amount_per_member'  => $category
                    ? ($eventAmounts[$category->id] ?? 0.0)
                    : 0.0,
                'members_count'      => 0,
                'female_count'       => 0,
                'male_count'         => 0,
                'paid_members_count' => 0,
                'total_due'          => 0.0,
                'total_collected'    => 0.0,
                'remaining'          => 0.0,
            ];

            $b    = &$buckets[$key];
            $due  = $b['amount_per_member'];
            $paid = $paidByMember[$member->id] ?? 0.0;

            $b['members_count']++;
            $member->gender === 'female' ? $b['female_count']++ : $b['male_count']++;
            $b['total_due']       += $due;
            $b['total_collected'] += $paid;
            $b['remaining']       += max(0.0, $due - $paid);
            if ($due > 0 && $paid >= $due) {
                $b['paid_members_count']++;
            }
            unset($b);
        }

        $rows = collect($buckets)->sortBy('sort')->map(function ($b) {
            unset($b['sort']);
            return $b;
        })->values();

        return [
            'event_id'        => $event->id,
            'members_count'   => $rows->sum('members_count'),
            'total_due'       => $rows->sum('total_due'),
            'total_collected' => $rows->sum('total_collected'),
            'remaining'       => $rows->sum('remaining'),
            'categories'      => $rows->all(),
        ];
    }
}
