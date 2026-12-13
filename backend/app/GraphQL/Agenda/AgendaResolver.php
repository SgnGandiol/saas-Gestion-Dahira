<?php

namespace App\GraphQL\Agenda;

use App\Models\AgendaEntry;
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
        $estimated = ReligiousCalendar::estimate($args['feast'], (int) $args['hijri_year']);
        $date = CarbonImmutable::parse($args['date']);
        if (abs($estimated->diffInDays($date, false)) > 3) {
            throw ValidationException::withMessages(['date' => 'Date trop éloignée de la date estimée ('.$estimated->format('d/m/Y').').']);
        }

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

        // Rendez-vous du bureau
        $entries = AgendaEntry::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $dahira->id)
            ->whereBetween('starts_on', [$f, $t])
            ->get();
        foreach ($entries as $e) {
            $items[] = $this->item('entry', $e->id, $e->starts_on, $e->title, [
                'time' => $e->start_time, 'location' => $e->location, 'description' => $e->description,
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
        $estimated = ReligiousCalendar::estimate($feast, $year);
        $found = ReligiousCalendar::between($estimated->subDays(5), $estimated->addDays(5), $this->confirmed($dahiraId));
        foreach ($found as $f) {
            if ($f['feast'] === $feast && $f['hijri_year'] === $year) {
                return $this->feastToItem($f);
            }
        }
        throw new Error('Fête introuvable.');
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

        return [
            'title'       => trim($input['title']),
            'starts_on'   => $input['starts_on'],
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
