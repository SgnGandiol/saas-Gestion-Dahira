<?php

namespace App\GraphQL\Queries;

use App\GraphQL\Directives\MutationAccessDirective;
use App\Models\Contribution;
use App\Models\Dahira;
use App\Models\Member;
use App\Models\MemberCategory;
use App\Models\Scopes\TenantScope;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;

/**
 * Ziar annuel : financé par les cotisations hebdomadaires, de la date de
 * démarrage (dahiras.ziar_start_date) jusqu'au Ziar prévu (dahiras.ziar_date).
 *
 * Par catégorie :
 *   à cotiser  = montant hebdomadaire × semaines de la période × membres actifs
 *   dû à ce jour = montant hebdomadaire × semaines écoulées × membres actifs
 *   collecté   = cotisations hebdomadaires (hors événements) payées dans la période
 *   restant / retard : calculés membre par membre (un trop-perçu ne compense
 *   pas la dette d'un autre membre).
 *
 * Semaines : nombre de jours de tour (dahiras.tour_day, 0 = dimanche) dans la
 * période ; sans jour de tour, une semaine commencée compte.
 */
class ZiarStatsQuery
{
    public function stats(null $root, array $args): array
    {
        $user = Auth::guard('sanctum')->user();
        if (! $user instanceof User || ! $user->hasAnyRole(MutationAccessDirective::STAFF_ROLES)) {
            throw new AuthorizationException('Statistiques réservées aux responsables du dahira.');
        }
        if (! $user->hasRole('super_admin') && (int) $user->dahira_id !== (int) $args['dahira_id']) {
            throw new AuthorizationException('Ce dahira n\'est pas le vôtre.');
        }

        $dahira = Dahira::findOrFail($args['dahira_id']);
        $start  = $dahira->ziar_start_date ? CarbonImmutable::parse($dahira->ziar_start_date)->startOfDay() : null;
        $end    = $dahira->ziar_date ? CarbonImmutable::parse($dahira->ziar_date)->startOfDay() : null;
        $today  = CarbonImmutable::today();

        $configured   = $start && $end && $end->gte($start);
        $weeksTotal   = $configured ? self::weeks($start, $end, $dahira->tour_day) : 0;
        $weeksElapsed = ($configured && $today->gte($start))
            ? self::weeks($start, $today->min($end), $dahira->tour_day)
            : 0;

        $categories = MemberCategory::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $dahira->id)
            ->orderBy('sort_order')
            ->get()
            ->keyBy('id');

        $members = Member::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $dahira->id)
            ->where('is_active', true)
            ->get(['id', 'gender', 'member_category_id']);

        $paidByMember = $configured
            ? Contribution::withoutGlobalScope(TenantScope::class)
                ->where('dahira_id', $dahira->id)
                ->where('type', 'cotisation')
                ->whereNull('event_id')
                ->whereIn('status', ['paid', 'partial'])
                ->whereBetween('paid_at', [$start->toDateString(), $end->toDateString()])
                ->groupBy('member_id')
                ->selectRaw('member_id, SUM(amount) as total')
                ->pluck('total', 'member_id')
                ->map(fn ($t) => (float) $t)
            : collect();

        $rows = [];
        foreach ($members as $member) {
            $category = $categories->get($member->member_category_id);
            $key      = $category?->id ?? 'none';
            $weekly   = (float) ($category?->weekly_amount ?? 0);

            $rows[$key] ??= [
                'category_id'         => $category?->id,
                'code'                => $category?->name ?? '—',
                'label'               => $category?->label ?? 'Sans catégorie',
                'color'               => $category?->color ?? '#9ca3af',
                'sort'                => $category?->sort_order ?? PHP_INT_MAX,
                'weekly_amount'       => $weekly,
                'members_count'       => 0,
                'female_count'        => 0,
                'male_count'          => 0,
                'up_to_date_count'    => 0,
                'total_due'           => 0.0,
                'due_to_date'         => 0.0,
                'total_collected'     => 0.0,
                'remaining'           => 0.0,
                'late'                => 0.0,
            ];

            $r      = &$rows[$key];
            $due    = $weekly * $weeksTotal;
            $dueNow = $weekly * $weeksElapsed;
            $paid   = $paidByMember[$member->id] ?? 0.0;

            $r['members_count']++;
            $member->gender === 'female' ? $r['female_count']++ : $r['male_count']++;
            $r['total_due']       += $due;
            $r['due_to_date']     += $dueNow;
            $r['total_collected'] += $paid;
            $r['remaining']       += max(0.0, $due - $paid);
            $r['late']            += max(0.0, $dueNow - $paid);
            if ($paid >= $dueNow) {
                $r['up_to_date_count']++;
            }
            unset($r);
        }

        $rows = collect($rows)->sortBy('sort')->map(function ($r) {
            unset($r['sort']);
            return $r;
        })->values();

        return [
            'configured'      => (bool) $configured,
            'start_date'      => $start?->toDateString(),
            'ziar_date'       => $end?->toDateString(),
            'weeks_total'     => $weeksTotal,
            'weeks_elapsed'   => $weeksElapsed,
            'days_until_ziar' => $end ? (int) $today->diffInDays($end, false) : null,
            'members_count'   => $rows->sum('members_count'),
            'total_due'       => $rows->sum('total_due'),
            'due_to_date'     => $rows->sum('due_to_date'),
            'total_collected' => $rows->sum('total_collected'),
            'remaining'       => $rows->sum('remaining'),
            'late'            => $rows->sum('late'),
            'categories'      => $rows->all(),
        ];
    }

    /** Semaines de cotisation entre deux dates incluses. */
    public static function weeks(CarbonImmutable $from, CarbonImmutable $to, ?int $tourDay): int
    {
        if ($to->lt($from)) {
            return 0;
        }

        if ($tourDay === null) {
            return intdiv((int) $from->diffInDays($to), 7) + 1;
        }

        // Premier jour de tour à partir de $from, puis un tous les 7 jours
        $first = $from->addDays(($tourDay - $from->dayOfWeek + 7) % 7);

        return $first->gt($to) ? 0 : intdiv((int) $first->diffInDays($to), 7) + 1;
    }
}
