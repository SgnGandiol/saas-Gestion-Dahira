<?php

namespace App\GraphQL\Agenda;

use App\Models\AgendaEntry;
use App\Models\Contribution;
use App\Models\Dahira;
use App\Models\DahiraEvent;
use App\Models\Member;
use App\Models\ReligiousDate;
use App\Models\Rotation;
use App\Models\Scopes\TenantScope;
use App\Models\User;
use App\Services\ReligiousCalendar;
use Carbon\CarbonImmutable;
use GraphQL\Error\Error;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Agenda du dahira : tours, événements, Ziar, fêtes religieuses (estimées ou confirmées)
 * et rendez-vous du bureau. Les écritures passent par MutationAccessDirective
 * (rôles du bureau, dahira_id = dahira du compte) ; les lectures par id par TenantScope.
 */
final class AgendaResolver
{
    private const MAX_DAYS = 400;

    private const COLORS = [
        'tour' => '#2563eb', 'ziar' => '#d97706', 'ziar_start' => '#f59e0b',
        'feast' => '#059669', 'entry' => '#7c3aed', 'event' => '#db2777',
    ];

    // ── Lectures ─────────────────────────────────────────────────

    /** Agenda du tableau de bord (tout compte du dahira). */
    public function agenda(null $root, array $args): array
    {
        $user = Auth::guard('sanctum')->user();
        $dahiraId = (int) $args['dahira_id'];
        if (! $user instanceof User || (! $user->hasRole('super_admin') && (int) $user->dahira_id !== $dahiraId)) {
            throw new Error('Accès refusé à ce dahira.');
        }

        return $this->items(Dahira::findOrFail($dahiraId), ...$this->range($args), viewer: null);
    }

    /** Agenda de l'espace membre : sans données internes, adresse des seuls tours qui le concernent. */
    public function myAgenda(null $root, array $args): array
    {
        /** @var Member $member garanti par @guard(with: ["member"]) */
        $member = Auth::guard('member')->user();

        return $this->items($member->dahira()->firstOrFail(), ...$this->range($args), viewer: $member);
    }

    // ── Rendez-vous du bureau ────────────────────────────────────

    public function createEntry(null $root, array $args): AgendaEntry
    {
        $input = $args['input'];

        return AgendaEntry::create([
            ...$this->entryData($input),
            'dahira_id'  => (int) $input['dahira_id'],
            'created_by' => Auth::guard('sanctum')->id(),
        ]);
    }

    public function updateEntry(null $root, array $args): AgendaEntry
    {
        $entry = AgendaEntry::findOrFail($args['id']);       // TenantScope
        $entry->update($this->entryData($args['input']));

        return $entry;
    }

    public function deleteEntry(null $root, array $args): bool
    {
        return (bool) AgendaEntry::findOrFail($args['id'])->delete();
    }

    // ── Fêtes : confirmation par le bureau ───────────────────────

    public function confirmFeast(null $root, array $args): array
    {
        $this->assertFeast($args['feast']);
        $date = CarbonImmutable::parse($args['date']);

        // Toute date est acceptée : l'annonce officielle prime sur le calcul
        ReligiousDate::updateOrCreate(
            ['dahira_id' => (int) $args['dahira_id'], 'feast' => $args['feast'], 'hijri_year' => (int) $args['hijri_year']],
            ['date' => $date->toDateString(), 'confirmed_by' => Auth::guard('sanctum')->id()],
        );

        return $this->feastItem((int) $args['dahira_id'], $args['feast'], (int) $args['hijri_year']);
    }

    public function resetFeast(null $root, array $args): array
    {
        $this->assertFeast($args['feast']);
        ReligiousDate::where('dahira_id', (int) $args['dahira_id'])
            ->where('feast', $args['feast'])->where('hijri_year', (int) $args['hijri_year'])->delete();

        return $this->feastItem((int) $args['dahira_id'], $args['feast'], (int) $args['hijri_year']);
    }

    // ── Changer la date d'un élément ─────────────────────────────

    /**
     * Déplace un élément de l'agenda à une autre date, selon son type :
     * rendez-vous (durée conservée), événement (date limite), tour (sauf s'il est fait ;
     * ses cotisations suivent la nouvelle date), Ziar / démarrage, fête (date confirmée).
     */
    public function move(null $root, array $args): bool
    {
        $dahiraId = (int) $args['dahira_id'];
        $date     = CarbonImmutable::parse($args['date'])->startOfDay();
        $parts    = explode(':', (string) $args['id']);
        $kind     = $parts[0] ?? '';
        $ref      = $parts[1] ?? '';

        switch ($kind) {
            case 'entry':
                $e = $this->owned(AgendaEntry::findOrFail($ref), $dahiraId);
                $shift = $e->starts_on->diffInDays($date, false);
                $e->update([
                    'starts_on' => $date->toDateString(),
                    'ends_on'   => $e->ends_on ? $e->ends_on->copy()->addDays($shift)->toDateString() : null,
                ]);
                break;

            case 'event':
                $this->owned(DahiraEvent::findOrFail($ref), $dahiraId)->update(['deadline' => $date->toDateString()]);
                break;

            case 'tour':
                $this->moveTour($this->owned(Rotation::findOrFail($ref), $dahiraId), $date);
                break;

            case 'ziar':
            case 'ziar_start':
                $d = Dahira::findOrFail($dahiraId);
                $start = $kind === 'ziar_start' ? $date : $d->ziar_start_date;
                $end   = $kind === 'ziar' ? $date : $d->ziar_date;
                if ($start && $end && CarbonImmutable::parse($start)->gt(CarbonImmutable::parse($end))) {
                    throw ValidationException::withMessages(['date' => 'Le début des cotisations doit précéder le Ziar.']);
                }
                $d->update([$kind === 'ziar' ? 'ziar_date' : 'ziar_start_date' => $date->toDateString()]);
                break;

            case 'feast':
                $this->confirmFeast(null, ['dahira_id' => $dahiraId, 'feast' => $ref, 'hijri_year' => (int) ($parts[2] ?? 0), 'date' => $date->toDateString()]);
                break;

            default:
                throw new Error('Élément inconnu.');
        }

        return true;
    }

    private function moveTour(Rotation $r, CarbonImmutable $date): void
    {
        if ($r->status === 'completed') {
            throw new Error('Un tour déjà fait ne peut pas être déplacé.');
        }
        if ($r->status === 'cancelled') {
            throw new Error('Ce tour est annulé.');
        }
        $old = $r->scheduled_date->toDateString();
        $new = $date->toDateString();
        if ($old === $new) {
            return;
        }
        $taken = Rotation::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $r->dahira_id)
            ->whereDate('scheduled_date', $new)
            ->where('status', '!=', 'cancelled')
            ->where('id', '!=', $r->id)
            ->exists();
        if ($taken) {
            throw new Error('Un tour est déjà prévu à cette date.');
        }

        DB::transaction(function () use ($r, $old, $new) {
            $r->update(['scheduled_date' => $new]);

            // Les cotisations de la semaine de ce tour suivent sa nouvelle date (journalisé)
            Contribution::withoutGlobalScope(TenantScope::class)
                ->where('dahira_id', $r->dahira_id)
                ->where('type', 'cotisation')
                ->whereNull('event_id')
                ->where('period', $old)
                ->get()
                ->each(fn (Contribution $c) => $c->update(['period' => $new]));
        });
    }

    /** L'élément trouvé (TenantScope) doit appartenir au dahira indiqué. */
    private function owned($model, int $dahiraId)
    {
        if ((int) $model->dahira_id !== $dahiraId) {
            throw new Error('Élément introuvable.');
        }

        return $model;
    }

    // ── internes ─────────────────────────────────────────────────

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function range(array $args): array
    {
        $from = CarbonImmutable::parse($args['from'])->startOfDay();
        $to   = CarbonImmutable::parse($args['to'])->startOfDay();
        if ($to->lt($from) || $from->diffInDays($to) > self::MAX_DAYS) {
            throw new Error('Période invalide (maximum '.self::MAX_DAYS.' jours).');
        }

        return [$from, $to];
    }

    private function items(Dahira $dahira, CarbonImmutable $from, CarbonImmutable $to, ?Member $viewer): array
    {
        $f = $from->toDateString();
        $t = $to->toDateString();
        $tourTime = $dahira->default_tour_time ? substr((string) $dahira->default_tour_time, 0, 5) : null;
        $items = [];

        // Tours
        $rotations = Rotation::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $dahira->id)
            ->whereBetween('scheduled_date', [$f, $t])
            ->where('status', '!=', 'cancelled')
            ->with('house')
            ->get();
        foreach ($rotations as $r) {
            $house = $r->house;
            $mine  = $viewer !== null && (($viewer->house_id && $r->house_id === $viewer->house_id) || $r->member_id === $viewer->id);
            $name  = $house?->label ?: ($viewer ? ($house?->neighborhood ?: 'maison') : $house?->address);
            $items[] = $this->item('tour', $r->id, $r->scheduled_date, 'Tour — '.($name ?? 'maison'), [
                'subtitle' => $r->status === 'completed' ? 'Tour fait' : null,
                'movable'  => $r->status !== 'completed',
                'time'     => $tourTime,
                'location' => ($viewer === null || $mine) ? $house?->address : null,
                'mine'     => $mine,
            ]);
        }

        // Événements (à leur date limite)
        $events = DahiraEvent::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $dahira->id)
            ->whereBetween('deadline', [$f, $t])
            ->get();
        foreach ($events as $e) {
            $items[] = $this->item('event', $e->id, $e->deadline, $e->name, [
                'subtitle'    => $e->status === 'closed' ? 'Clôturé' : null,
                'description' => $e->description,
                'color'       => $e->color ?: self::COLORS['event'],
            ]);
        }

        // Ziar
        if ($dahira->ziar_date && $dahira->ziar_date->betweenIncluded($f, $t)) {
            $items[] = $this->item('ziar', $dahira->id, $dahira->ziar_date, 'Ziar annuel');
        }
        if ($dahira->ziar_start_date && $dahira->ziar_start_date->betweenIncluded($f, $t)) {
            $items[] = $this->item('ziar_start', $dahira->id, $dahira->ziar_start_date, 'Début des cotisations du Ziar');
        }

        // Rendez-vous du bureau (y compris ceux sur plusieurs jours qui chevauchent la période)
        $entries = AgendaEntry::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $dahira->id)
            ->where('starts_on', '<=', $t)
            ->where(fn ($q) => $q->where('starts_on', '>=', $f)->orWhere('ends_on', '>=', $f))
            ->get();
        foreach ($entries as $e) {
            $items[] = $this->item('entry', $e->id, $e->starts_on, $e->title, [
                'end_date'    => $e->ends_on?->toDateString(),
                'entry_type'  => $e->entry_type,
                'time'        => $e->start_time,
                'location'    => $e->location,
                'description' => $e->description,
                'color'       => $e->color ?: self::COLORS['entry'],
            ]);
        }

        // Fêtes religieuses
        foreach (ReligiousCalendar::between($from, $to, $this->confirmed($dahira->id)) as $feast) {
            $items[] = $this->feastToItem($feast);
        }

        usort($items, fn ($a, $b) => [$a['date'], $a['time'] ?? '99:99'] <=> [$b['date'], $b['time'] ?? '99:99']);

        return $items;
    }

    private function item(string $kind, int $refId, $date, string $title, array $extra = []): array
    {
        return [
            'id'             => "$kind:$refId",
            'kind'           => $kind,
            'ref_id'         => $refId,
            'date'           => CarbonImmutable::parse($date)->toDateString(),
            'time'           => null,
            'title'          => $title,
            'subtitle'       => null,
            'location'       => null,
            'description'    => null,
            'color'          => self::COLORS[$kind],
            'estimated'      => false,
            'mine'           => false,
            'feast'          => null,
            'hijri_year'     => null,
            'estimated_date' => null,
            'end_date'       => null,
            'entry_type'     => null,
            'movable'        => true,
            ...$extra,
        ];
    }

    private function feastToItem(array $feast): array
    {
        return [
            ...$this->item('feast', 0, $feast['date'], $feast['label'], [
                'subtitle'       => $feast['estimated'] ? 'Date estimée' : 'Date confirmée',
                'description'    => $feast['details'],
                'estimated'      => $feast['estimated'],
                'feast'          => $feast['feast'],
                'hijri_year'     => $feast['hijri_year'],
                'estimated_date' => $feast['estimated_date'],
            ]),
            'id' => "feast:{$feast['feast']}:{$feast['hijri_year']}",
        ];
    }

    private function feastItem(int $dahiraId, string $feast, int $year): array
    {
        [$label, , , $details] = ReligiousCalendar::FEASTS[$feast];
        $estimated = ReligiousCalendar::estimate($feast, $year)->toDateString();
        $confirmed = $this->confirmed($dahiraId)["$feast:$year"] ?? null;

        return $this->feastToItem([
            'feast' => $feast, 'label' => $label, 'details' => $details, 'hijri_year' => $year,
            'date' => $confirmed ?? $estimated, 'estimated' => $confirmed === null, 'estimated_date' => $estimated,
        ]);
    }

    /** @return array<string, string> « clé:année » => date confirmée */
    private function confirmed(int $dahiraId): array
    {
        return ReligiousDate::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $dahiraId)
            ->get()
            ->mapWithKeys(fn (ReligiousDate $d) => ["{$d->feast}:{$d->hijri_year}" => $d->date->toDateString()])
            ->all();
    }

    private function entryData(array $input): array
    {
        $time = $input['start_time'] ?? null;
        if ($time !== null && $time !== '' && ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            throw ValidationException::withMessages(['start_time' => 'Heure invalide (format HH:MM).']);
        }

        $type = $input['entry_type'] ?? 'autre';
        if (! in_array($type, AgendaEntry::TYPES, true)) {
            throw ValidationException::withMessages(['entry_type' => 'Type de rendez-vous inconnu.']);
        }
        $color = $input['color'] ?? null;
        if ($color !== null && $color !== '' && ! preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            throw ValidationException::withMessages(['color' => 'Couleur invalide (#RRGGBB).']);
        }
        $ends = $input['ends_on'] ?? null;
        if ($ends && $ends < $input['starts_on']) {
            throw ValidationException::withMessages(['ends_on' => 'La date de fin doit être après la date de début.']);
        }

        return [
            'title'       => trim($input['title']),
            'entry_type'  => $type,
            'color'       => $color ?: null,
            'starts_on'   => $input['starts_on'],
            'ends_on'     => $ends && $ends !== $input['starts_on'] ? $ends : null,
            'start_time'  => $time ?: null,
            'location'    => isset($input['location']) && trim($input['location']) !== '' ? trim($input['location']) : null,
            'description' => isset($input['description']) && trim($input['description']) !== '' ? trim($input['description']) : null,
        ];
    }

    private function assertFeast(string $feast): void
    {
        if (! ReligiousCalendar::isFeast($feast)) {
            throw ValidationException::withMessages(['feast' => 'Fête inconnue.']);
        }
    }
}
