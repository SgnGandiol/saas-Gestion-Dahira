<?php

namespace Tests\Feature;

use App\Auth\MemberDeviceAuthenticator;
use App\Models\Dahira;
use App\Models\Member;
use App\Models\MemberCategory;
use App\Models\MemberDevice;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EventTransportTest extends TestCase
{
    use RefreshDatabase;

    private Dahira $dahira;
    private User $tresorier;
    private array $cat = [];
    private array $m = [];
    private int $eventId;

    private const STATS = 'event_id has_transport reviewed_at members_count travelers_count non_travelers_count
        total_due total_collected remaining
        categories { code amount_per_member members_count travelers_count female_travelers male_travelers paid_count total_due total_collected remaining }
        members { member_id full_name category_code travels due paid remaining }';

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['super_admin', 'admin', 'tresorier', 'membre'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dahira = Dahira::create(['name' => 'MJ', 'slug' => 'mj', 'is_active' => true, 'ziar_date' => '2027-03-26']);
        foreach ([['X', 100, 1], ['XL', 400, 3]] as [$code, $weekly, $order]) {
            $this->cat[$code] = MemberCategory::withoutGlobalScopes()->create([
                'dahira_id' => $this->dahira->id, 'name' => $code, 'label' => $code, 'weekly_amount' => $weekly, 'sort_order' => $order,
            ])->id;
        }
        $this->m['awa']   = $this->member('Awa', 'female', 'XL');
        $this->m['fatou'] = $this->member('Fatou', 'female', 'XL');
        $this->m['modou'] = $this->member('Modou', 'male', 'XL');
        $this->m['baye']  = $this->member('Baye', 'male', 'X');
        $this->member('Ancien', 'male', 'XL', false);

        $this->tresorier = $this->user('tresorier');

        // Événement : cotisation XL 5 000 · transport XL 3 000, X 1 000
        $r = $this->gql("mutation { createEvent(input: {
            dahira_id: {$this->dahira->id}, name: \"Magal\", type: gamou,
            category_amounts: [{ member_category_id: {$this->cat['XL']}, amount: 5000 }],
            transport_amounts: [{ member_category_id: {$this->cat['XL']}, amount: 3000 }, { member_category_id: {$this->cat['X']}, amount: 1000 }]
        }) { id category_amounts { amount } transport_amounts { amount } } }");
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));
        $this->eventId = (int) $r->json('data.createEvent.id');
        $this->assertCount(1, $r->json('data.createEvent.category_amounts'));
        $this->assertCount(2, $r->json('data.createEvent.transport_amounts'));
    }

    public function test_everyone_travels_by_default(): void
    {
        $s = $this->stats();

        $this->assertTrue($s['has_transport']);
        $this->assertNull($s['reviewed_at']);
        $this->assertSame(4, $s['travelers_count']);                 // membre inactif exclu
        $this->assertSame(0, $s['non_travelers_count']);
        $this->assertEquals(10000, $s['total_due']);                 // 3 × 3 000 + 1 000
    }

    public function test_non_travelers_owe_nothing_and_payments_are_tracked_per_member(): void
    {
        $s = $this->gql("mutation { setEventTravelers(event_id: {$this->eventId}, member_ids: [{$this->m['modou']}], travels: false) { ".self::STATS." } }")
            ->json('data.setEventTravelers');
        $this->assertNotNull($s['reviewed_at']);
        $this->assertSame(3, $s['travelers_count']);
        $this->assertEquals(7000, $s['total_due']);

        $this->pay('awa', 3000, 'paid');
        $this->pay('fatou', 1000, 'partial');
        $this->pay('modou', 500, 'paid');                           // ne voyage pas, mais a versé
        $this->pay('baye', 1000, 'pending');                        // en attente : ignoré

        $s = $this->stats();
        $xl = collect($s['categories'])->firstWhere('code', 'XL');
        $this->assertSame(3, $xl['members_count']);
        $this->assertSame(2, $xl['travelers_count']);
        $this->assertSame(2, $xl['female_travelers']);
        $this->assertSame(0, $xl['male_travelers']);
        $this->assertEquals(6000, $xl['total_due']);
        $this->assertEquals(4500, $xl['total_collected']);
        $this->assertEquals(2000, $xl['remaining']);                // Fatou seulement
        $this->assertSame(1, $xl['paid_count']);
        $this->assertEquals(1000, collect($s['categories'])->firstWhere('code', 'X')['remaining']);
        $this->assertEquals(3000, $s['remaining']);

        $modou = collect($s['members'])->firstWhere('full_name', 'Modou Test');
        $this->assertFalse($modou['travels']);
        $this->assertEquals(0, $modou['due']);

        // Le transport ne se mélange pas à la cotisation de l'événement
        $ev = $this->gql("{ eventStats(event_id: {$this->eventId}) { total_collected } }")->json('data.eventStats');
        $this->assertEquals(0, $ev['total_collected']);

        // Retour en voyageur
        $s = $this->gql("mutation { setEventTravelers(event_id: {$this->eventId}, member_ids: [{$this->m['modou']}], travels: true) { travelers_count } }")
            ->json('data.setEventTravelers');
        $this->assertSame(4, $s['travelers_count']);
    }

    public function test_transport_payment_requires_an_event_of_the_dahira(): void
    {
        $r = $this->gql("mutation { recordContribution(input: { dahira_id: {$this->dahira->id}, member_id: {$this->m['awa']},
            type: transport, amount: 3000, paid_at: \"2026-12-13\", status: paid }) { id } }");
        $this->assertNotEmpty($r->json('errors'));

        $other = Dahira::create(['name' => 'Autre', 'slug' => 'autre', 'is_active' => true]);
        $foreign = DB::table('events')->insertGetId(['dahira_id' => $other->id, 'name' => 'X', 'type' => 'autre', 'status' => 'active', 'color' => '#000', 'created_at' => now(), 'updated_at' => now()]);
        $r = $this->gql("mutation { recordContribution(input: { dahira_id: {$this->dahira->id}, member_id: {$this->m['awa']}, event_id: $foreign,
            type: transport, amount: 3000, paid_at: \"2026-12-13\", status: paid }) { id } }");
        $this->assertNotEmpty($r->json('errors'));
        $this->assertSame(0, DB::table('contributions')->count());
    }

    public function test_update_event_replaces_only_the_given_grid(): void
    {
        $this->gql("mutation { updateEvent(id: {$this->eventId}, input: { transport_amounts: [{ member_category_id: {$this->cat['XL']}, amount: 2500 }] }) { id } }");

        $this->assertSame(1, DB::table('event_category_amounts')->where('event_id', $this->eventId)->where('kind', 'cotisation')->count());
        $this->assertEquals(2500, DB::table('event_category_amounts')->where('event_id', $this->eventId)->where('kind', 'transport')->value('amount'));
        $this->assertEquals(7500, $this->stats()['total_due']);    // 3 × 2 500, X n'a plus de transport
    }

    public function test_update_event_fixes_fields_and_can_clear_optional_ones(): void
    {
        $this->gql("mutation { updateEvent(id: {$this->eventId}, input: { target_amount: 90000, deadline: \"2027-01-10\" }) { id } }");
        $r = $this->gql("mutation { updateEvent(id: {$this->eventId}, input: {
            name: \"Magal Touba\", target_amount: null, deadline: null,
            category_amounts: [{ member_category_id: {$this->cat['XL']}, amount: 6000 }, { member_category_id: {$this->cat['X']}, amount: 2000 }]
        }) { name target_amount deadline category_amounts { amount } transport_amounts { amount } } }");

        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));
        $e = $r->json('data.updateEvent');
        $this->assertSame('Magal Touba', $e['name']);
        $this->assertNull($e['target_amount']);
        $this->assertNull($e['deadline']);
        $this->assertCount(2, $e['category_amounts']);
        $this->assertCount(2, $e['transport_amounts']);      // grille transport inchangée
    }

    public function test_ziar_transport_event_is_created_once_then_updated(): void
    {
        $q = fn (int $amount) => "mutation { configureZiarTransport(dahira_id: {$this->dahira->id},
            transport_amounts: [{ member_category_id: {$this->cat['XL']}, amount: $amount }]) { id name type deadline transport_amounts { amount } } }";

        $first = $this->gql($q(4000))->json('data.configureZiarTransport');
        $this->assertSame('Transport Ziar 2027', $first['name']);
        $this->assertSame('ziar', $first['type']);
        $this->assertSame('2027-03-26', $first['deadline']);

        $second = $this->gql($q(4500))->json('data.configureZiarTransport');
        $this->assertSame($first['id'], $second['id']);
        $this->assertEquals(4500, $second['transport_amounts'][0]['amount']);
        $this->assertSame((int) $first['id'], (int) Dahira::find($this->dahira->id)->ziar_transport_event_id);
        $this->assertSame(2, DB::table('events')->where('dahira_id', $this->dahira->id)->count());   // Magal + Transport Ziar
    }

    public function test_access_is_restricted(): void
    {
        $r = $this->gql("{ eventTransport(event_id: {$this->eventId}) { travelers_count } }", $this->user('membre'));
        $this->assertNotEmpty($r->json('errors'));

        $other = Dahira::create(['name' => 'Autre', 'slug' => 'autre', 'is_active' => true]);
        $intrus = Member::withoutGlobalScopes()->create(['dahira_id' => $other->id, 'first_name' => 'In', 'last_name' => 'Trus', 'is_active' => true]);
        $r = $this->gql("mutation { setEventTravelers(event_id: {$this->eventId}, member_ids: [{$intrus->id}], travels: false) { travelers_count } }");
        $this->assertNotEmpty($r->json('errors'));
        $this->assertSame(0, DB::table('event_non_travelers')->count());
    }

    public function test_member_sees_only_his_own_transport(): void
    {
        $this->pay('awa', 1000, 'partial');
        $this->gql("mutation { setEventTravelers(event_id: {$this->eventId}, member_ids: [{$this->m['modou']}], travels: false) { travelers_count } }");
        $q = '{ myTransports { event_id event_name is_ziar travels amount due paid remaining } }';

        $awa = $this->asMember('awa', $q)->json('data.myTransports');
        $this->assertCount(1, $awa);
        $this->assertSame(['Magal', false, true], [$awa[0]['event_name'], $awa[0]['is_ziar'], $awa[0]['travels']]);
        $this->assertEquals([3000, 3000, 1000, 2000], [$awa[0]['amount'], $awa[0]['due'], $awa[0]['paid'], $awa[0]['remaining']]);

        // Retiré de la liste : ne doit rien
        $modou = $this->asMember('modou', $q)->json('data.myTransports.0');
        $this->assertFalse($modou['travels']);
        $this->assertEquals([0, 0], [$modou['due'], $modou['remaining']]);

        // Événement clôturé : n'apparaît plus
        DB::table('events')->where('id', $this->eventId)->update(['status' => 'closed']);
        $this->assertSame([], $this->asMember('awa', $q)->json('data.myTransports'));

        // Sans session membre : refusé
        Auth::forgetGuards();
        $this->assertSame('Unauthenticated.', $this->postJson('/graphql', ['query' => $q])->json('errors.0.message'));
    }

    // ── helpers ──────────────────────────────────────────────────

    private function asMember(string $who, string $query): TestResponse
    {
        $secret = MemberDeviceAuthenticator::newSecret();
        MemberDevice::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'member_id' => $this->m[$who],
            'device_hash' => MemberDeviceAuthenticator::hash($secret), 'last_used_at' => now(),
        ]);
        Auth::forgetGuards();
        app(TenantManager::class)->clear();

        $r = $this->withCredentials()->withUnencryptedCookie(MemberDeviceAuthenticator::COOKIE, $secret)
            ->postJson('/graphql', ['query' => $query], [MemberDeviceAuthenticator::PROFILE_HEADER => (string) $this->m[$who]]);
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->withCredentials = false;

        return $r;
    }

    private function stats(): array
    {
        $r = $this->gql("{ eventTransport(event_id: {$this->eventId}) { ".self::STATS.' } }');
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));

        return $r->json('data.eventTransport');
    }

    private function pay(string $who, float $amount, string $status): void
    {
        $r = $this->gql("mutation { recordContribution(input: { dahira_id: {$this->dahira->id}, member_id: {$this->m[$who]}, event_id: {$this->eventId},
            type: transport, amount: $amount, paid_at: \"2026-12-13\", status: $status }) { id } }");
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));
    }

    private function member(string $first, string $gender, string $cat, bool $active = true): int
    {
        return Member::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'first_name' => $first, 'last_name' => 'Test',
            'gender' => $gender, 'is_active' => $active, 'member_category_id' => $this->cat[$cat],
        ])->id;
    }

    private function user(string $role): User
    {
        $u = User::factory()->create(['dahira_id' => $this->dahira->id]);
        $u->assignRole($role);

        return $u;
    }

    private function gql(string $query, ?User $as = null): TestResponse
    {
        Auth::forgetGuards();
        app(TenantManager::class)->clear();

        return $this->postJson('/graphql', ['query' => $query],
            ['Authorization' => 'Bearer '.($as ?? $this->tresorier)->createToken('t')->plainTextToken]);
    }
}
