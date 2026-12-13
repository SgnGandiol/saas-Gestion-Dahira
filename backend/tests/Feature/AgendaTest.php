<?php

namespace Tests\Feature;

use App\Auth\MemberDeviceAuthenticator;
use App\Models\Contribution;
use App\Models\Dahira;
use App\Models\DahiraEvent;
use App\Models\House;
use App\Models\Member;
use App\Models\MemberDevice;
use App\Models\Rotation;
use App\Models\User;
use App\Services\ReligiousCalendar;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Agenda : tours, événements, Ziar, fêtes religieuses (estimées / confirmées), rendez-vous. */
class AgendaTest extends TestCase
{
    use RefreshDatabase;

    private Dahira $dahira;
    private User $admin;
    private int $awa;
    private int $modou;

    private const FIELDS = 'id kind date time title subtitle location estimated mine feast hijri_year estimated_date';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['super_admin', 'admin', 'secretaire', 'membre'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dahira = Dahira::create([
            'name' => 'MJ', 'slug' => 'mj', 'is_active' => true, 'tour_day' => 0, 'default_tour_time' => '20:00',
            'ziar_start_date' => '2027-07-04', 'ziar_date' => '2027-08-29',
        ]);
        $this->admin = $this->user('admin');

        $chezAwa   = House::withoutGlobalScopes()->create(['dahira_id' => $this->dahira->id, 'label' => 'Maison Loum', 'address' => '12 rue Awa']);
        $chezModou = House::withoutGlobalScopes()->create(['dahira_id' => $this->dahira->id, 'label' => 'Maison Fall', 'address' => '5 rue Modou']);
        $this->awa   = $this->member('Awa', $chezAwa->id);
        $this->modou = $this->member('Modou', $chezModou->id);

        foreach ([['2027-07-11', $chezAwa->id, 'planned'], ['2027-07-18', $chezModou->id, 'planned'], ['2027-07-25', $chezAwa->id, 'cancelled']] as [$d, $h, $s]) {
            Rotation::withoutGlobalScopes()->create(['dahira_id' => $this->dahira->id, 'house_id' => $h, 'scheduled_date' => $d, 'status' => $s]);
        }
        DahiraEvent::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'name' => 'Transport Magal', 'type' => 'autre',
            'color' => '#123456', 'deadline' => '2027-07-20', 'status' => 'active',
        ]);
    }

    public function test_estimates_match_known_senegal_dates(): void
    {
        $this->assertSame('2024-08-23', ReligiousCalendar::estimate('magal_touba', 1446)->toDateString());
        $this->assertSame('2025-08-13', ReligiousCalendar::estimate('magal_touba', 1447)->toDateString());
        $this->assertSame('2025-06-07', ReligiousCalendar::estimate('tabaski', 1446)->toDateString());
        $this->assertSame('2025-03-31', ReligiousCalendar::estimate('korite', 1446)->toDateString());
        $this->assertSame('2027-01-05', ReligiousCalendar::estimate('kazu_rajab', 1448)->toDateString());
    }

    public function test_agenda_merges_everything_in_date_order(): void
    {
        $this->entry('Réunion du bureau', '2027-07-11', '10:00', 'Siège');

        $items = $this->agenda($this->admin, '2027-07-01', '2027-08-31');

        $summary = array_map(fn ($i) => $i['date'].' '.$i['kind'].' '.$i['title'], $items);
        $this->assertSame([
            '2027-07-04 ziar_start Début des cotisations du Ziar',
            '2027-07-11 entry Réunion du bureau',                    // 10:00 avant le tour de 20:00
            '2027-07-11 tour Tour — Maison Loum',
            '2027-07-18 tour Tour — Maison Fall',
            '2027-07-20 event Transport Magal',
            '2027-07-23 feast Grand Magal de Touba',
            '2027-08-15 feast Gamou (Maouloud)',
            '2027-08-29 ziar Ziar annuel',
        ], $summary);                                                 // tour annulé du 25/07 absent

        $tour = $items[2];
        $this->assertSame(['20:00', '12 rue Awa'], [$tour['time'], $tour['location']]);
        $magal = $items[5];
        $this->assertSame(['feast:magal_touba:1449', true, 'Date estimée'], [$magal['id'], $magal['estimated'], $magal['subtitle']]);
    }

    public function test_office_confirms_or_corrects_a_feast_date(): void
    {
        $confirm = fn (string $date, ?User $as = null) => $this->gql($as ?? $this->admin, "mutation { confirmReligiousDate(dahira_id: {$this->dahira->id},
            feast: \"magal_touba\", hijri_year: 1449, date: \"$date\") { ".self::FIELDS.' } }');

        $r = $confirm('2027-07-24');
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));
        $this->assertSame(['2027-07-24', false, '2027-07-23'], [
            $r->json('data.confirmReligiousDate.date'), $r->json('data.confirmReligiousDate.estimated'), $r->json('data.confirmReligiousDate.estimated_date'),
        ]);
        $magal = collect($this->agenda($this->admin, '2027-07-01', '2027-07-31'))->firstWhere('kind', 'feast');
        $this->assertSame(['2027-07-24', 'Date confirmée'], [$magal['date'], $magal['subtitle']]);

        // Toute date est acceptée (annonce officielle) ; garde-fous : fête inconnue, rôle membre, autre dahira
        $this->assertNull($confirm('2027-08-10')->json('errors'));
        $this->assertNull($confirm('2027-07-24')->json('errors'));
        $this->assertNotEmpty($this->gql($this->admin, "mutation { confirmReligiousDate(dahira_id: {$this->dahira->id}, feast: \"noel\", hijri_year: 1449, date: \"2027-07-24\") { id } }")->json('errors'));
        $this->assertNotEmpty($confirm('2027-07-22', $this->user('membre'))->json('errors'));
        $other = Dahira::create(['name' => 'Autre', 'slug' => 'autre', 'is_active' => true]);
        $outsider = User::factory()->create(['dahira_id' => $other->id]);
        $outsider->assignRole('admin');
        $this->assertNotEmpty($confirm('2027-07-22', $outsider)->json('errors'));
        $this->assertSame('2027-07-24', DB::table('religious_dates')->value('date'));

        // Retour à l'estimation
        $r = $this->gql($this->admin, "mutation { resetReligiousDate(dahira_id: {$this->dahira->id}, feast: \"magal_touba\", hijri_year: 1449) { date estimated } }");
        $this->assertSame(['2027-07-23', true], [$r->json('data.resetReligiousDate.date'), $r->json('data.resetReligiousDate.estimated')]);
    }

    public function test_entries_crud_and_validation(): void
    {
        $id = $this->entry('Kourel', '2027-07-10', '21:30', 'Mosquée');

        $r = $this->gql($this->admin, "mutation { updateAgendaEntry(id: $id, input: { title: \"Grand kourel\", starts_on: \"2027-07-12\" }) { title starts_on start_time location } }");
        $this->assertSame(['Grand kourel', '2027-07-12', null, null], array_values($r->json('data.updateAgendaEntry')));

        $bad = $this->gql($this->admin, "mutation { createAgendaEntry(input: { dahira_id: {$this->dahira->id}, title: \"X1\", starts_on: \"2027-07-10\", start_time: \"25:00\" }) { id } }");
        $this->assertNotEmpty($bad->json('errors'));

        // Un admin d'un autre dahira ne voit ni ne modifie
        $other = Dahira::create(['name' => 'Autre', 'slug' => 'autre', 'is_active' => true]);
        $outsider = User::factory()->create(['dahira_id' => $other->id]);
        $outsider->assignRole('admin');
        $this->assertNotEmpty($this->gql($outsider, "mutation { deleteAgendaEntry(id: $id) }")->json('errors'));
        $this->assertNotEmpty($this->gql($outsider, "{ agenda(dahira_id: {$this->dahira->id}, from: \"2027-07-01\", to: \"2027-07-31\") { id } }")->json('errors'));

        $this->assertTrue($this->gql($this->admin, "mutation { deleteAgendaEntry(id: $id) }")->json('data.deleteAgendaEntry'));
        $this->assertSame(0, DB::table('agenda_entries')->count());

        // Période trop longue
        $this->assertNotEmpty($this->gql($this->admin, "{ agenda(dahira_id: {$this->dahira->id}, from: \"2027-01-01\", to: \"2029-01-01\") { id } }")->json('errors'));
    }

    public function test_member_agenda_shows_address_only_for_his_own_tours(): void
    {
        $this->entry('Réunion générale', '2027-07-11', '10:00', 'Siège');

        $items = collect($this->asMember($this->awa, '{ myAgenda(from: "2027-07-01", to: "2027-08-31") { '.self::FIELDS.' } }')->json('data.myAgenda'));
        $tours = $items->where('kind', 'tour')->values();

        $this->assertSame(['Tour — Maison Loum', true, '12 rue Awa'], [$tours[0]['title'], $tours[0]['mine'], $tours[0]['location']]);
        $this->assertSame(['Tour — Maison Fall', false, null], [$tours[1]['title'], $tours[1]['mine'], $tours[1]['location']]);
        $this->assertSame('Siège', $items->firstWhere('kind', 'entry')['location']);
        $this->assertCount(2, $items->where('kind', 'feast'));

        Auth::forgetGuards();
        $this->assertSame('Unauthenticated.', $this->postJson('/graphql', ['query' => '{ myAgenda(from: "2027-07-01", to: "2027-07-31") { id } }'])->json('errors.0.message'));
    }

    public function test_multi_day_entry_with_type_and_color(): void
    {
        $r = $this->gql($this->admin, "mutation { createAgendaEntry(input: { dahira_id: {$this->dahira->id}, title: \"Séminaire\",
            starts_on: \"2027-06-28\", ends_on: \"2027-07-02\", entry_type: \"conference\", color: \"#ff0000\" }) { id entry_type color ends_on } }");
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));
        $this->assertSame(['conference', '#ff0000', '2027-07-02'], [
            $r->json('data.createAgendaEntry.entry_type'), $r->json('data.createAgendaEntry.color'), $r->json('data.createAgendaEntry.ends_on'),
        ]);

        // Commencé avant la période, il apparaît quand même
        $item = collect($this->agenda($this->admin, '2027-07-01', '2027-07-31', 'end_date entry_type color'))->firstWhere('kind', 'entry');
        $this->assertSame(['2027-06-28', '2027-07-02', 'conference', '#ff0000'], [$item['date'], $item['end_date'], $item['entry_type'], $item['color']]);

        foreach (['ends_on: \"2027-06-01\"', 'entry_type: \"fete\"', 'color: \"rouge\"'] as $bad) {
            $this->assertNotEmpty($this->gql($this->admin, "mutation { createAgendaEntry(input: { dahira_id: {$this->dahira->id}, title: \"X1\", starts_on: \"2027-06-28\", $bad }) { id } }")->json('errors'), $bad);
        }
    }

    public function test_move_any_item(): void
    {
        $move = fn (string $id, string $date, ?User $as = null) => $this->gql($as ?? $this->admin,
            "mutation { moveAgendaItem(dahira_id: {$this->dahira->id}, id: \"$id\", date: \"$date\") }");
        $ok = function (string $id, string $date) use ($move) {
            $r = $move($id, $date);
            $this->assertNull($r->json('errors'), "$id → $date : ".json_encode($r->json('errors')));
        };

        // Rendez-vous sur plusieurs jours : la durée est conservée
        $r = $this->gql($this->admin, "mutation { createAgendaEntry(input: { dahira_id: {$this->dahira->id}, title: \"Séminaire\", starts_on: \"2027-07-01\", ends_on: \"2027-07-03\" }) { id } }");
        $entry = $r->json('data.createAgendaEntry.id');
        $ok("entry:$entry", '2027-07-10');
        $this->assertSame(['2027-07-10', '2027-07-12'], [
            substr((string) DB::table('agenda_entries')->value('starts_on'), 0, 10), substr((string) DB::table('agenda_entries')->value('ends_on'), 0, 10),
        ]);

        // Événement : date limite
        $event = DB::table('events')->value('id');
        $ok("event:$event", '2027-07-21');
        $this->assertSame('2027-07-21', substr((string) DB::table('events')->value('deadline'), 0, 10));

        // Tour prévu : déplacé, ses cotisations suivent ; tour fait ou date occupée : refusé
        $tour = DB::table('rotations')->where('scheduled_date', 'like', '2027-07-11%')->value('id');
        Contribution::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'member_id' => $this->awa, 'type' => 'cotisation',
            'amount' => 400, 'paid_at' => '2027-07-05', 'period' => '2027-07-11', 'status' => 'paid',
        ]);
        $this->assertStringContainsString('déjà prévu', $move("tour:$tour", '2027-07-18')->json('errors.0.message'));
        $ok("tour:$tour", '2027-07-12');
        $this->assertSame('2027-07-12', substr((string) DB::table('contributions')->value('period'), 0, 10));
        $this->assertSame(1, DB::table('contribution_audits')->where('action', 'updated')->count());

        DB::table('rotations')->where('id', $tour)->update(['status' => 'completed']);
        $this->assertStringContainsString('déjà fait', $move("tour:$tour", '2027-07-13')->json('errors.0.message'));
        $done = collect($this->agenda($this->admin, '2027-07-01', '2027-07-31', 'movable'))->firstWhere('id', "tour:$tour");
        $this->assertFalse($done['movable']);

        // Ziar et début des cotisations, dans l'ordre
        $ok("ziar_start:{$this->dahira->id}", '2027-07-01');
        $this->assertNotEmpty($move("ziar_start:{$this->dahira->id}", '2027-09-01')->json('errors'));
        $ok("ziar:{$this->dahira->id}", '2027-09-05');
        $this->assertSame(['2027-07-01', '2027-09-05'], [$this->dahira->fresh()->ziar_start_date->toDateString(), $this->dahira->fresh()->ziar_date->toDateString()]);

        // Fête : n'importe quelle date
        $ok('feast:kazu_rajab:1448', '2027-01-05');
        $this->assertSame('2027-01-05', substr((string) DB::table('religious_dates')->value('date'), 0, 10));

        // Membre ou autre dahira : refusé
        $this->assertNotEmpty($move("event:$event", '2027-07-25', $this->user('membre'))->json('errors'));
        $other = Dahira::create(['name' => 'Autre', 'slug' => 'autre', 'is_active' => true]);
        $outsider = User::factory()->create(['dahira_id' => $other->id]);
        $outsider->assignRole('admin');
        $this->assertNotEmpty($move("event:$event", '2027-07-25', $outsider)->json('errors'));
        $this->assertSame('2027-07-21', substr((string) DB::table('events')->value('deadline'), 0, 10));
    }

    // ── helpers ──────────────────────────────────────────────────

    private function entry(string $title, string $date, ?string $time, ?string $location): int
    {
        $t = $time ? "start_time: \"$time\"," : '';
        $r = $this->gql($this->admin, "mutation { createAgendaEntry(input: { dahira_id: {$this->dahira->id}, title: \"$title\",
            starts_on: \"$date\", $t location: \"$location\" }) { id } }");
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));

        return (int) $r->json('data.createAgendaEntry.id');
    }

    private function agenda(User $as, string $from, string $to, string $extra = ''): array
    {
        $r = $this->gql($as, "{ agenda(dahira_id: {$this->dahira->id}, from: \"$from\", to: \"$to\") { ".self::FIELDS." $extra } }");
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));

        return $r->json('data.agenda');
    }

    private function member(string $first, int $houseId): int
    {
        return Member::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'house_id' => $houseId,
            'first_name' => $first, 'last_name' => 'Test', 'is_active' => true,
        ])->id;
    }

    private function user(string $role): User
    {
        $u = User::factory()->create(['dahira_id' => $this->dahira->id]);
        $u->assignRole($role);

        return $u;
    }

    private function gql(User $as, string $query): TestResponse
    {
        Auth::forgetGuards();
        app(TenantManager::class)->clear();

        return $this->postJson('/graphql', ['query' => $query],
            ['Authorization' => 'Bearer '.$as->createToken('t')->plainTextToken]);
    }

    private function asMember(int $memberId, string $query): TestResponse
    {
        $secret = MemberDeviceAuthenticator::newSecret();
        MemberDevice::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'member_id' => $memberId,
            'device_hash' => MemberDeviceAuthenticator::hash($secret), 'last_used_at' => now(),
        ]);
        Auth::forgetGuards();
        app(TenantManager::class)->clear();

        $r = $this->withCredentials()->withUnencryptedCookie(MemberDeviceAuthenticator::COOKIE, $secret)
            ->postJson('/graphql', ['query' => $query], [MemberDeviceAuthenticator::PROFILE_HEADER => (string) $memberId]);
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->withCredentials = false;

        return $r;
    }
}
