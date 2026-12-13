<?php

namespace App\GraphQL\Member;

use App\GraphQL\Mutations\ContributionMutation;
use App\Models\Contribution;
use App\Models\ContributionAudit;
use App\Models\DahiraEvent;
use App\Models\EventCategoryAmount;
use App\Models\EventNonTraveler;
use App\Models\Member;
use App\Models\Rotation;
use App\Models\Scopes\TenantScope;
use GraphQL\Error\Error;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Encaissement par un membre financier, depuis son espace (guard « member »).
 *
 * - Cotisation Ziar (hebdomadaire, rattachée à la date d'un tour), paiement
 *   d'événement ou de transport, pour un membre de son dahira.
 * - Il corrige ou annule ses propres saisies pendant 24 h ; ensuite seul le bureau corrige.
 * - L'auteur et le journal sont enregistrés par ContributionObserver.
 */
final class CollectorResolver
{
    public const EDIT_WINDOW_HOURS = 24;

    /** Membres du dahira (actifs), pour la recherche. */
    public function members(): array
    {
        $me = $this->collector();

        return Member::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $me->dahira_id)
            ->where('is_active', true)
            ->with('category')
            ->orderBy('first_name')->orderBy('last_name')
            ->get()
            ->map(fn (Member $m) => [
                'id'             => $m->id,
                'full_name'      => trim("{$m->first_name} {$m->last_name}"),
                'category_label' => $m->category?->label,
                'category_color' => $m->category?->color,
                'weekly_amount'  => $m->category ? (float) $m->category->weekly_amount : null,
            ])
            ->all();
    }

    /** Situation d'un membre : semaines récentes du Ziar et événements en cours (cotisation / transport). */
    public function member(null $root, array $args): array
    {
        $me = $this->collector();
        $m  = $this->target($me, $args['member_id']);
        $weekly = $m->category ? (float) $m->category->weekly_amount : 0.0;

        // Semaines : 4 derniers tours (date du tour = période), sinon la date du jour
        $periods = Rotation::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $me->dahira_id)
            ->where('status', '!=', 'cancelled')
            ->whereDate('scheduled_date', '<=', now()->toDateString())
            ->orderByDesc('scheduled_date')
            ->limit(4)
            ->pluck('scheduled_date')
            ->map(fn ($d) => substr((string) $d, 0, 10))
            ->unique()->values();
        if ($periods->isEmpty()) {
            $periods = collect([now()->toDateString()]);
        }

        $weekRows = Contribution::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $me->dahira_id)
            ->where('member_id', $m->id)
            ->where('type', 'cotisation')
            ->whereNull('event_id')
            ->whereIn('period', $periods->all())
            ->get()
            ->groupBy('period');

        $weeks = $periods->map(function (string $p) use ($weekRows, $weekly) {
            $rows = $weekRows->get($p, collect());
            $paid = (float) $rows->whereIn('status', ['paid', 'partial'])->sum('amount');

            return [
                'period'    => $p,
                'due'       => $weekly,
                'paid'      => $paid,
                'remaining' => max(0.0, $weekly - $paid),
                'pending'   => $rows->contains('status', 'pending'),
            ];
        })->all();

        return [
            'member_id'      => $m->id,
            'full_name'      => trim("{$m->first_name} {$m->last_name}"),
            'category_label' => $m->category?->label,
            'weekly_amount'  => $weekly,
            'weeks'          => $weeks,
            'events'         => $this->eventLines($m),
        ];
    }

    /** Saisies du financier (y compris annulées), les plus récentes d'abord. */
    public function mine(null $root, array $args): array
    {
        $me    = $this->collector();
        $limit = max(1, min((int) ($args['limit'] ?? 50), 200));

        $rows = Contribution::withoutGlobalScopes()
            ->where('dahira_id', $me->dahira_id)
            ->where('recorded_by_member_id', $me->id)
            ->with(['member' => fn ($q) => $q->withoutGlobalScopes(), 'event' => fn ($q) => $q->withoutGlobalScopes()])
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->limit($limit)
            ->get();

        $recordedAt = $this->recordedAt($me, $rows->pluck('id'));

        return $rows->map(fn (Contribution $c) => $this->entry($c, $recordedAt[$c->id] ?? null))->all();
    }

    public function record(null $root, array $args): array
    {
        $me = $this->collector();
        $in = $args['input'];
        $m  = $this->target($me, $in['member_id']);
        $amount = (float) $in['amount'];
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Le montant doit être positif.']);
        }

        $base = [
            'dahira_id' => $me->dahira_id,
            'member_id' => $m->id,
            'amount'    => $amount,
            'paid_at'   => now()->toDateString(),
            'notes'     => $in['notes'] ?? null,
        ];

        if ($in['kind'] === 'cotisation') {
            $weekly = $m->category ? (float) $m->category->weekly_amount : 0.0;
            $args2 = [...$base, 'type' => 'cotisation', 'period' => $in['period'] ?? now()->toDateString(),
                'status' => $weekly > 0 && $amount < $weekly ? 'partial' : 'paid'];
        } else {
            $event = $this->activeEvent($me, $in['event_id'] ?? null);
            $line  = collect($this->eventLines($m))->first(fn ($l) => (int) $l['event_id'] === $event->id && $l['kind'] === $in['kind']);
            if (! $line || ($in['kind'] === 'transport' && ! $line['travels'])) {
                throw ValidationException::withMessages(['event_id' => $in['kind'] === 'transport'
                    ? 'Ce membre n\'est pas concerné par ce transport.'
                    : 'Ce membre n\'est pas concerné par cet événement.']);
            }
            $args2 = [...$base, 'event_id' => $event->id, 'type' => $in['kind'] === 'transport' ? 'transport' : 'autre',
                'status' => $line['paid'] + $amount >= $line['due'] ? 'paid' : 'partial'];
        }

        $c = app(ContributionMutation::class)->record(null, $args2);

        return $this->entry($c->fresh(['member', 'event']), now());
    }

    public function update(null $root, array $args): array
    {
        $me = $this->collector();
        $c  = $this->editable($me, $args['id']);

        $data = [];
        if (array_key_exists('amount', $args) && $args['amount'] !== null) {
            if ((float) $args['amount'] <= 0) {
                throw ValidationException::withMessages(['amount' => 'Le montant doit être positif.']);
            }
            $data['amount'] = (float) $args['amount'];
        }
        if (array_key_exists('notes', $args)) {
            $data['notes'] = $args['notes'];
        }
        $c->update($data);

        return $this->entry($c->fresh(['member', 'event']), $this->recordedAt($me, collect([$c->id]))[$c->id] ?? null);
    }

    public function cancel(null $root, array $args): array
    {
        $me = $this->collector();
        $c  = $this->editable($me, $args['id']);
        $c->update(['cancelled_at' => now(), 'cancel_reason' => $args['reason'] ?? null]);

        return $this->entry($c->fresh(['member', 'event']), $this->recordedAt($me, collect([$c->id]))[$c->id] ?? null);
    }

    // ── internes ─────────────────────────────────────────────────

    private function collector(): Member
    {
        /** @var Member $me garanti par @guard(with: ["member"]) */
        $me = Auth::guard('member')->user();
        if (! $me->is_collector || ! $me->is_active) {
            throw new Error('Vous n\'êtes pas autorisé à encaisser.');
        }

        return $me;
    }

    private function target(Member $me, $memberId): Member
    {
        $m = Member::withoutGlobalScope(TenantScope::class)->with('category')->find($memberId);
        if (! $m || (int) $m->dahira_id !== (int) $me->dahira_id) {
            throw new Error('Membre introuvable.');
        }

        return $m;
    }

    private function activeEvent(Member $me, $eventId): DahiraEvent
    {
        $e = $eventId ? DahiraEvent::withoutGlobalScope(TenantScope::class)->find($eventId) : null;
        if (! $e || (int) $e->dahira_id !== (int) $me->dahira_id || $e->status !== 'active') {
            throw new Error('Événement introuvable ou clôturé.');
        }

        return $e;
    }

    /** Lignes dues par le membre sur les événements en cours : cotisation et transport. */
    private function eventLines(Member $m): array
    {
        $events = DahiraEvent::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $m->dahira_id)
            ->where('status', 'active')
            ->orderByRaw('deadline IS NULL')->orderBy('deadline')
            ->get();
        if ($events->isEmpty() || ! $m->member_category_id) {
            return [];
        }
        $ids = $events->pluck('id');

        $amounts = EventCategoryAmount::whereIn('event_id', $ids)
            ->where('member_category_id', $m->member_category_id)
            ->get()
            ->keyBy(fn ($a) => $a->event_id.':'.$a->kind);
        $out = EventNonTraveler::whereIn('event_id', $ids)->where('member_id', $m->id)->pluck('event_id')->flip();
        $paid = Contribution::withoutGlobalScope(TenantScope::class)
            ->where('member_id', $m->id)
            ->whereIn('event_id', $ids)
            ->whereIn('status', ['paid', 'partial'])
            ->get()
            ->groupBy(fn ($c) => $c->event_id.':'.($c->type === 'transport' ? 'transport' : 'cotisation'))
            ->map(fn ($g) => (float) $g->sum('amount'));

        $lines = [];
        foreach ($events as $e) {
            foreach ([EventCategoryAmount::KIND_COTISATION => 'event', EventCategoryAmount::KIND_TRANSPORT => 'transport'] as $kind => $label) {
                $a = $amounts->get("{$e->id}:$kind");
                if (! $a || (float) $a->amount <= 0) {
                    continue;
                }
                $travels = $kind !== EventCategoryAmount::KIND_TRANSPORT || ! $out->has($e->id);
                $due  = $travels ? (float) $a->amount : 0.0;
                $p    = $paid->get("{$e->id}:$kind", 0.0);
                $lines[] = [
                    'event_id'   => $e->id,
                    'event_name' => $e->name,
                    'color'      => $e->color,
                    'kind'       => $label,
                    'travels'    => $travels,
                    'due'        => $due,
                    'paid'       => $p,
                    'remaining'  => max(0.0, $due - $p),
                ];
            }
        }

        return $lines;
    }

    /** Saisie du financier, encore modifiable (24 h après l'encaissement, non annulée). */
    private function editable(Member $me, $id): Contribution
    {
        $c = Contribution::withoutGlobalScopes()->find($id);
        if (! $c || (int) $c->recorded_by_member_id !== (int) $me->id) {
            throw new Error('Saisie introuvable.');
        }
        if ($c->cancelled_at !== null) {
            throw new Error('Cette saisie est déjà annulée.');
        }
        $at = $this->recordedAt($me, collect([$c->id]))[$c->id] ?? null;
        if (! $at || $at->lt(now()->subHours(self::EDIT_WINDOW_HOURS))) {
            throw new Error('Délai de '.self::EDIT_WINDOW_HOURS.' h dépassé : demandez la correction au bureau.');
        }

        return $c;
    }

    /** Heure d'encaissement par ce financier (journal « created »). @return array<int, \Carbon\Carbon> */
    private function recordedAt(Member $me, Collection $ids): array
    {
        return ContributionAudit::whereIn('contribution_id', $ids)
            ->where('action', ContributionAudit::CREATED)
            ->where('actor_member_id', $me->id)
            ->get()
            ->groupBy('contribution_id')
            ->map(fn ($g) => $g->max('created_at'))
            ->all();
    }

    private function entry(Contribution $c, $recordedAt): array
    {
        $editable = $c->cancelled_at === null && $recordedAt !== null
            && $recordedAt->gte(now()->subHours(self::EDIT_WINDOW_HOURS));

        return [
            'id'             => $c->id,
            'member_name'    => $c->member ? trim("{$c->member->first_name} {$c->member->last_name}") : '—',
            'kind'           => $c->type === 'transport' ? 'transport' : ($c->event_id ? 'event' : ($c->type === 'cotisation' ? 'cotisation' : 'autre')),
            'event_name'     => $c->event?->name,
            'period'         => $c->period,
            'amount'         => (float) $c->amount,
            'status'         => $c->status,
            'notes'          => $c->notes,
            'recorded_at'    => $recordedAt,
            'cancelled'      => $c->cancelled_at !== null,
            'editable'       => $editable,
            'editable_until' => $editable ? $recordedAt->copy()->addHours(self::EDIT_WINDOW_HOURS) : null,
        ];
    }
}
