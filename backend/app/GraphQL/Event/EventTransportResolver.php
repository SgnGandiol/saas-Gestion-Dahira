<?php

namespace App\GraphQL\Event;

use App\GraphQL\Directives\MutationAccessDirective;
use App\Models\Contribution;
use App\Models\Dahira;
use App\Models\DahiraEvent;
use App\Models\EventCategoryAmount;
use App\Models\EventNonTraveler;
use App\Models\Member;
use App\Models\MemberCategory;
use App\Models\Scopes\TenantScope;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transport d'un événement (ou du Ziar annuel, via son événement porteur).
 *
 * - Par défaut, tout membre actif voyage ; les exceptions sont dans event_non_travelers.
 * - Dû par voyageur = montant transport de sa catégorie (0 si la catégorie n'en a pas).
 * - Collecté = cotisations de type « transport » rattachées à l'événement.
 * - Restant calculé membre par membre (un trop-perçu ne compense pas un autre membre).
 */
class EventTransportResolver
{
    public const MAX_BATCH = 500;

    // ── Lecture ───────────────────────────────────────────────────

    public function stats(null $root, array $args): array
    {
        return $this->compute($this->event($args['event_id']));
    }

    // ── Mutations ────────────────────────────────────────────────

    /** Déclare des membres voyageurs (travels: true) ou non (false). */
    public function setTravelers(null $root, array $args): array
    {
        $event = $this->event($args['event_id']);
        $ids   = array_values(array_unique(array_map('intval', $args['member_ids'])));

        $found = Member::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $event->dahira_id)
            ->whereIn('id', $ids)
            ->pluck('id')
            ->all();
        if (count($found) !== count($ids)) {
            throw ValidationException::withMessages(['member_ids' => 'Un des membres n\'appartient pas à ce dahira.']);
        }

        DB::transaction(function () use ($event, $ids, $args) {
            if ($args['travels']) {
                EventNonTraveler::where('event_id', $event->id)->whereIn('member_id', $ids)->delete();
            } else {
                $existing = EventNonTraveler::where('event_id', $event->id)->whereIn('member_id', $ids)->pluck('member_id')->all();
                foreach (array_diff($ids, $existing) as $memberId) {
                    EventNonTraveler::create([
                        'event_id' => $event->id, 'member_id' => $memberId, 'created_by' => Auth::guard('sanctum')->id(),
                    ]);
                }
            }
            $event->forceFill(['travelers_reviewed_at' => now()])->save();
        });

        return $this->compute($event->fresh());
    }

    /** « La liste des voyageurs est vérifiée », sans rien changer. */
    public function markReviewed(null $root, array $args): array
    {
        $event = $this->event($args['event_id']);
        $event->forceFill(['travelers_reviewed_at' => now()])->save();

        return $this->compute($event);
    }

    /**
     * Transport du Ziar annuel : crée (ou met à jour) l'événement porteur
     * « Transport Ziar <année> » et ses montants transport par catégorie.
     */
    public function configureZiarTransport(null $root, array $args): DahiraEvent
    {
        // dahira_id déjà limité au dahira du compte par MutationAccessDirective
        $dahira = Dahira::findOrFail($args['dahira_id']);

        return DB::transaction(function () use ($dahira, $args) {
            $event = $dahira->ziar_transport_event_id
                ? DahiraEvent::withoutGlobalScope(TenantScope::class)->find($dahira->ziar_transport_event_id)
                : null;

            $year = $dahira->ziar_date ? substr((string) $dahira->ziar_date->format('Y'), 0, 4) : now()->format('Y');
            if (! $event) {
                $event = DahiraEvent::create([
                    'dahira_id'   => $dahira->id,
                    'name'        => "Transport Ziar $year",
                    'type'        => 'ziar',
                    'deadline'    => $dahira->ziar_date,
                    'color'       => '#10b981',
                    'description' => 'Transport du Ziar annuel (les cotisations hebdomadaires sont suivies à part).',
                    'status'      => 'active',
                ]);
                $dahira->forceFill(['ziar_transport_event_id' => $event->id])->save();
            } elseif ($dahira->ziar_date) {
                $event->update(['deadline' => $dahira->ziar_date]);
            }

            $this->replaceAmounts($event, $args['transport_amounts'], EventCategoryAmount::KIND_TRANSPORT);

            return $event->fresh(['transportAmounts.category']);
        });
    }

    /** Remplace une grille de montants (cotisation ou transport) d'un événement. */
    public static function replaceAmounts(DahiraEvent $event, array $amounts, string $kind): void
    {
        $categoryIds = MemberCategory::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $event->dahira_id)
            ->pluck('id')
            ->all();

        EventCategoryAmount::where('event_id', $event->id)->where('kind', $kind)->delete();

        foreach ($amounts as $a) {
            if (! in_array((int) $a['member_category_id'], $categoryIds, true)) {
                throw ValidationException::withMessages(['member_category_id' => 'Catégorie inconnue pour ce dahira.']);
            }
            if ((float) $a['amount'] <= 0) {
                continue;
            }
            EventCategoryAmount::create([
                'event_id'           => $event->id,
                'member_category_id' => $a['member_category_id'],
                'kind'               => $kind,
                'amount'             => $a['amount'],
            ]);
        }
    }

    // ── Interne ───────────────────────────────────────────────────

    private function event(int|string $eventId): DahiraEvent
    {
        $user = Auth::guard('sanctum')->user();
        if (! $user instanceof User || ! $user->hasAnyRole(MutationAccessDirective::STAFF_ROLES)) {
            throw new AuthorizationException('Réservé aux responsables du dahira.');
        }

        $event = DahiraEvent::withoutGlobalScope(TenantScope::class)->findOrFail($eventId);
        if (! $user->hasRole('super_admin') && (int) $user->dahira_id !== (int) $event->dahira_id) {
            throw new AuthorizationException('Cet événement n\'appartient pas à votre dahira.');
        }

        return $event;
    }

    private function compute(DahiraEvent $event): array
    {
        $amounts = EventCategoryAmount::where('event_id', $event->id)
            ->where('kind', EventCategoryAmount::KIND_TRANSPORT)
            ->pluck('amount', 'member_category_id')
            ->map(fn ($a) => (float) $a);

        $categories = MemberCategory::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $event->dahira_id)
            ->orderBy('sort_order')
            ->get()
            ->keyBy('id');

        $members = Member::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $event->dahira_id)
            ->where('is_active', true)
            ->orderBy('first_name')->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'gender', 'member_category_id']);

        $nonTravelers = EventNonTraveler::where('event_id', $event->id)->pluck('member_id')->flip();

        $paidByMember = Contribution::withoutGlobalScope(TenantScope::class)
            ->where('event_id', $event->id)
            ->where('type', 'transport')
            ->whereIn('status', ['paid', 'partial'])
            ->groupBy('member_id')
            ->selectRaw('member_id, SUM(amount) as total')
            ->pluck('total', 'member_id')
            ->map(fn ($t) => (float) $t);

        $rows = [];
        $lines = [];
        foreach ($members as $member) {
            $category = $categories->get($member->member_category_id);
            $key      = $category?->id ?? 'none';
            $amount   = $category ? ($amounts[$category->id] ?? 0.0) : 0.0;
            $travels  = ! $nonTravelers->has($member->id);
            $due      = $travels ? $amount : 0.0;
            $paid     = $paidByMember[$member->id] ?? 0.0;

            $rows[$key] ??= [
                'category_id'       => $category?->id,
                'code'              => $category?->name ?? '—',
                'label'             => $category?->label ?? 'Sans catégorie',
                'color'             => $category?->color ?? '#9ca3af',
                'sort'              => $category?->sort_order ?? PHP_INT_MAX,
                'amount_per_member' => $amount,
                'members_count'     => 0,
                'travelers_count'   => 0,
                'female_travelers'  => 0,
                'male_travelers'    => 0,
                'paid_count'        => 0,
                'total_due'         => 0.0,
                'total_collected'   => 0.0,
                'remaining'         => 0.0,
            ];

            $r = &$rows[$key];
            $r['members_count']++;
            if ($travels) {
                $r['travelers_count']++;
                $member->gender === 'female' ? $r['female_travelers']++ : $r['male_travelers']++;
                if ($due > 0 && $paid >= $due) {
                    $r['paid_count']++;
                }
            }
            $r['total_due']       += $due;
            $r['total_collected'] += $paid;
            $r['remaining']       += max(0.0, $due - $paid);
            unset($r);

            $lines[] = [
                'member_id'     => $member->id,
                'full_name'     => trim($member->first_name.' '.$member->last_name),
                'category_code' => $category?->name,
                'travels'       => $travels,
                'due'           => $due,
                'paid'          => $paid,
                'remaining'     => max(0.0, $due - $paid),
            ];
        }

        $rows = collect($rows)->sortBy('sort')->map(function ($r) {
            unset($r['sort']);
            return $r;
        })->values();

        return [
            'event_id'            => $event->id,
            'has_transport'       => $amounts->filter(fn ($a) => $a > 0)->isNotEmpty(),
            'reviewed_at'         => $event->travelers_reviewed_at,
            'members_count'       => $members->count(),
            'travelers_count'     => $rows->sum('travelers_count'),
            'non_travelers_count' => $members->count() - $rows->sum('travelers_count'),
            'total_due'           => $rows->sum('total_due'),
            'total_collected'     => $rows->sum('total_collected'),
            'remaining'           => $rows->sum('remaining'),
            'categories'          => $rows->all(),
            'members'             => $lines,
        ];
    }
}
