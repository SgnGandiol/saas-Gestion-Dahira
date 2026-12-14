<?php

namespace App\GraphQL\Member;

use App\Models\MemberDevice;
use App\Auth\MemberDeviceAuthenticator;
use App\Models\Contribution;
use App\Models\DahiraEvent;
use App\Models\EventCategoryAmount;
use App\Models\EventNonTraveler;
use App\Models\Member;
use App\Models\Scopes\TenantScope;
use App\GraphQL\Queries\ZiarStatsQuery;
use Carbon\CarbonImmutable;
use App\Models\Rotation;
use App\Services\MemberLoginService;
use App\Services\MemberProfileService;
use Illuminate\Support\Facades\Auth;

/**
 * Espace membre (@guard(with: ["member"])).
 *
 * Les réponses sont des tableaux construits ici, avec des types GraphQL dédiés :
 * un membre ne peut pas remonter vers les autres membres (téléphones, notes…)
 * via les relations des types admin.
 */
class MemberSpaceResolver
{
    public function me(): array
    {
        $m = $this->member()->loadMissing(['category', 'house', 'dahira']);

        return [
            'id'         => $m->id,
            'first_name' => $m->first_name,
            'last_name'  => $m->last_name,
            'full_name'  => trim("{$m->first_name} {$m->last_name}"),
            'phone'      => $m->phone,
            'email'      => $m->email,
            'profession' => $m->profession,
            'gender'     => $m->gender,
            'photo_url'  => $m->photo_url,
            'joined_at'  => $m->joined_at,
            'profile_completion' => MemberProfileService::completion($m)['percent'],
            'profile_missing'    => MemberProfileService::completion($m)['missing'],
            'is_collector' => (bool) $m->is_collector,
            // Compte du bureau rattaché (bouton « Espace administrateur »)
            'staff_user_id' => $m->user_id,
            'category'   => $m->category ? [
                'label'         => $m->category->label,
                'weekly_amount' => (float) $m->category->weekly_amount,
                'color'         => $m->category->color,
            ] : null,
            'house'  => $m->house ? self::house($m->house) : null,
            'dahira' => [
                'id'                => $m->dahira->id,
                'name'              => $m->dahira->name,
                'city'              => $m->dahira->city,
                'logo'              => $m->dahira->logo,
                'tour_day'          => $m->dahira->tour_day,
                'default_tour_time' => $m->dahira->default_tour_time,
            ],
        ];
    }

    /** Tours qui concernent le membre : chez lui, dont il est responsable, ou où il a une tâche. */
    public function tours(null $root, array $args): array
    {
        $m        = $this->member();
        $upcoming = $args['upcoming'] ?? true;
        $limit    = max(1, min((int) ($args['limit'] ?? 20), 100));
        $today    = now()->toDateString();

        $rotations = Rotation::query()
            ->where('dahira_id', $m->dahira_id)
            ->where(function ($q) use ($m) {
                $q->where('member_id', $m->id)
                  ->orWhereHas('assignments', fn ($a) => $a->where('member_id', $m->id));
                if ($m->house_id) {
                    $q->orWhere('house_id', $m->house_id);
                }
            })
            ->when($upcoming,
                fn ($q) => $q->whereDate('scheduled_date', '>=', $today)->orderBy('scheduled_date'),
                fn ($q) => $q->whereDate('scheduled_date', '<', $today)->orderByDesc('scheduled_date'))
            ->with(['house', 'assignments' => fn ($a) => $a->where('member_id', $m->id)])
            ->limit($limit)
            ->get();

        return $rotations->map(fn (Rotation $r) => [
            'id'             => $r->id,
            'scheduled_date' => $r->scheduled_date,
            'status'         => $r->status,
            'is_my_house'    => $m->house_id !== null && $r->house_id === $m->house_id,
            'is_responsible' => $r->member_id === $m->id,
            'house'          => $r->house ? self::house($r->house) : null,
            'my_tasks'       => $r->assignments->pluck('task')->values()->all(),
        ])->all();
    }

    public function contributions(null $root, array $args): array
    {
        $m    = $this->member()->loadMissing('category');
        $year = (int) ($args['year'] ?? now()->year);

        $items = Contribution::query()
            ->where('dahira_id', $m->dahira_id)
            ->where('member_id', $m->id)
            ->whereYear('paid_at', $year)
            ->with('event')
            ->orderByDesc('paid_at')
            ->get();

        return [
            'year'          => $year,
            'weekly_amount' => $m->category ? (float) $m->category->weekly_amount : null,
            'total_paid'    => (float) $items->whereIn('status', ['paid', 'partial'])->sum('amount'),
            'items'         => $items->map(fn (Contribution $c) => [
                'id'         => $c->id,
                'type'       => $c->type,
                'amount'     => (float) $c->amount,
                'paid_at'    => $c->paid_at,
                'period'     => $c->period,
                'status'     => $c->status,
                'event_name' => $c->event?->name,
            ])->all(),
        ];
    }

    /**
     * Situation Ziar du membre, mêmes règles que les statistiques du bureau (ZiarStatsQuery) :
     * cotisations hebdomadaires (hors événements) payées entre le démarrage et le Ziar.
     */
    public function ziar(): array
    {
        $m = $this->member()->loadMissing(['category', 'dahira']);
        $d = $m->dahira;
        $start = $d->ziar_start_date ? CarbonImmutable::parse($d->ziar_start_date)->startOfDay() : null;
        $end   = $d->ziar_date ? CarbonImmutable::parse($d->ziar_date)->startOfDay() : null;
        $today = CarbonImmutable::today();
        $configured = $start && $end && $end->gte($start);

        $weekly       = $m->category ? (float) $m->category->weekly_amount : 0.0;
        $weeksTotal   = $configured ? ZiarStatsQuery::weeks($start, $end, $d->tour_day) : 0;
        $weeksElapsed = ($configured && $today->gte($start)) ? ZiarStatsQuery::weeks($start, $today->min($end), $d->tour_day) : 0;

        $paid = $configured
            ? (float) Contribution::withoutGlobalScope(TenantScope::class)
                ->where('dahira_id', $m->dahira_id)
                ->where('member_id', $m->id)
                ->where('type', 'cotisation')
                ->whereNull('event_id')
                ->whereIn('status', ['paid', 'partial'])
                ->whereBetween('paid_at', [$start->toDateString(), $end->toDateString()])
                ->sum('amount')
            : 0.0;

        $due   = $weekly * $weeksTotal;
        $dueNow = $weekly * $weeksElapsed;

        return [
            'configured'      => (bool) $configured,
            'start_date'      => $start?->toDateString(),
            'ziar_date'       => $end?->toDateString(),
            'days_until_ziar' => $end ? (int) $today->diffInDays($end, false) : null,
            'weekly_amount'   => $weekly,
            'weeks_total'     => $weeksTotal,
            'weeks_elapsed'   => $weeksElapsed,
            'total_due'       => $due,
            'due_to_date'     => $dueNow,
            'paid'            => $paid,
            'remaining'       => max(0.0, $due - $paid),
            'late'            => max(0.0, $dueNow - $paid),
        ];
    }

    /**
     * Transports des événements en cours qui concernent le membre :
     * montant de sa catégorie s'il voyage (rien s'il ne voyage pas), versé, reste.
     * Uniquement les chiffres du membre : jamais la liste des autres voyageurs.
     */
    public function transports(): array
    {
        $m = $this->member()->loadMissing('dahira');

        $events = DahiraEvent::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $m->dahira_id)
            ->where('status', 'active')
            ->whereHas('transportAmounts')
            ->orderByRaw('deadline IS NULL')->orderBy('deadline')
            ->get();

        if ($events->isEmpty()) {
            return [];
        }
        $ids = $events->pluck('id');

        $amounts = $m->member_category_id
            ? EventCategoryAmount::whereIn('event_id', $ids)
                ->where('kind', EventCategoryAmount::KIND_TRANSPORT)
                ->where('member_category_id', $m->member_category_id)
                ->pluck('amount', 'event_id')
            : collect();

        $notTraveling = EventNonTraveler::whereIn('event_id', $ids)->where('member_id', $m->id)->pluck('event_id')->flip();

        $paid = Contribution::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $m->dahira_id)
            ->where('member_id', $m->id)
            ->where('type', 'transport')
            ->whereIn('event_id', $ids)
            ->whereIn('status', ['paid', 'partial'])
            ->groupBy('event_id')
            ->selectRaw('event_id, SUM(amount) as total')
            ->pluck('total', 'event_id');

        return $events->map(function (DahiraEvent $e) use ($m, $amounts, $notTraveling, $paid) {
            $amount  = (float) ($amounts[$e->id] ?? 0);
            $travels = ! $notTraveling->has($e->id);
            $due     = $travels ? $amount : 0.0;
            $p       = (float) ($paid[$e->id] ?? 0);

            return [
                'event_id'   => $e->id,
                'event_name' => $e->name,
                'deadline'   => $e->deadline,
                'is_ziar'    => (int) $m->dahira->ziar_transport_event_id === (int) $e->id,
                'travels'    => $travels,
                'amount'     => $amount,
                'due'        => $due,
                'paid'       => $p,
                'remaining'  => max(0.0, $due - $p),
            ];
        })
            // Ni concerné par sa catégorie, ni paiement : rien à montrer
            ->filter(fn ($t) => $t['amount'] > 0 || $t['paid'] > 0)
            ->values()
            ->all();
    }

    /**
     * Le membre connecté génère un code à usage unique (15 min) pour connecter un
     * autre appareil (ordinateur, tablette, application installée sur iPhone).
     * Son lien permanent n'est pas touché.
     */
    public function transferCode(): array
    {
        $issued = app(MemberLoginService::class)->issueTransfer($this->member());

        return [
            'code'       => $issued['code'],
            'expires_at' => $issued['link']->expires_at,
        ];
    }

    /** Le membre complète ou corrige son profil (appliqué directement, journalisé). */
    public function updateProfile(null $root, array $args): array
    {
        app(MemberProfileService::class)->update($this->member(), $args['input']);

        return $this->me();
    }

    /** Appareils connectés du membre : celui-ci d'abord, puis du plus récent au plus ancien. */
    public function devices(): array
    {
        $m = $this->member();
        $secret = request()->cookie(MemberDeviceAuthenticator::COOKIE);
        $current = MemberDeviceAuthenticator::isWellFormed($secret) ? MemberDeviceAuthenticator::hash($secret) : null;

        return MemberDevice::withoutGlobalScope(TenantScope::class)
            ->where('member_id', $m->id)
            ->active()
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (MemberDevice $d) => [
                'id'           => $d->id,
                'label'        => MemberDevice::label($d->user_agent),
                'last_used_at' => $d->last_used_at,
                'created_at'   => $d->created_at,
                'current'      => $current !== null && hash_equals($d->device_hash, $current),
            ])
            ->sortByDesc('current')                    // l'appareil utilisé en premier
            ->values()
            ->all();
    }

    /** Le membre déconnecte l'un de ses appareils (y compris celui-ci). */
    public function revokeDevice(null $root, array $args): array
    {
        $device = MemberDevice::withoutGlobalScope(TenantScope::class)
            ->where('member_id', $this->member()->id)
            ->find($args['id']);
        if (! $device) {
            throw new \GraphQL\Error\Error('Appareil introuvable.');
        }
        $device->revoke('member');

        return $this->devices();
    }

    private function member(): Member
    {
        /** @var Member $member garanti par @guard(with: ["member"]) */
        $member = Auth::guard('member')->user();

        return $member;
    }

    private static function house($house): array
    {
        return [
            'id'           => $house->id,
            'label'        => $house->label,
            'address'      => $house->address,
            'neighborhood' => $house->neighborhood,
        ];
    }
}
