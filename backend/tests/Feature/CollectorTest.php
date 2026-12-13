<?php

namespace Tests\Feature;

use App\Auth\MemberDeviceAuthenticator;
use App\Models\Contribution;
use App\Models\Dahira;
use App\Models\DahiraEvent;
use App\Models\EventCategoryAmount;
use App\Models\EventNonTraveler;
use App\Models\House;
use App\Models\Member;
use App\Models\MemberCategory;
use App\Models\MemberDevice;
use App\Models\Rotation;
use App\Models\User;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Encaissement par un membre financier depuis son espace. */
class CollectorTest extends TestCase
{
    use RefreshDatabase;

    private Dahira $dahira;
    private array $m = [];
    private int $eventId;

    private const ENTRY = 'id member_name kind event_name period amount status cancelled editable';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-13 10:00:00');
        foreach (['admin', 'tresorier'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dahira = Dahira::create(['name' => 'MJ', 'slug' => 'mj', 'is_active' => true]);
        $xl = MemberCategory::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'name' => 'XL', 'label' => 'XL', 'weekly_amount' => 400, 'sort_order' => 1,
        ])->id;
        $this->m['awa']   = $this->member('Awa', $xl, collector: true);
        $this->m['modou'] = $this->member('Modou', $xl);
        $this->m['fatou'] = $this->member('Fatou', $xl);

        $house = House::withoutGlobalScopes()->create(['dahira_id' => $this->dahira->id, 'label' => 'Maison', 'address' => 'Rue 1']);
        Rotation::withoutGlobalScopes()->create(['dahira_id' => $this->dahira->id, 'house_id' => $house->id, 'scheduled_date' => '2026-12-06', 'status' => 'completed']);
        Rotation::withoutGlobalScopes()->create(['dahira_id' => $this->dahira->id, 'house_id' => $house->id, 'scheduled_date' => '2026-12-20', 'status' => 'planned']);

        $this->eventId = DahiraEvent::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'name' => 'Magal', 'type' => 'autre', 'color' => '#111111', 'status' => 'active',
        ])->id;
        EventCategoryAmount::create(['event_id' => $this->eventId, 'member_category_id' => $xl, 'amount' => 5000, 'kind' => 'cotisation']);
        EventCategoryAmount::create(['event_id' => $this->eventId, 'member_category_id' => $xl, 'amount' => 3000, 'kind' => 'transport']);
        EventNonTraveler::create(['event_id' => $this->eventId, 'member_id' => $this->m['modou']]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_only_collectors_can_collect(): void
    {
        $this->assertTrue($this->as('awa', '{ memberMe { is_collector } }')->json('data.memberMe.is_collector'));
        $this->assertFalse($this->as('modou', '{ memberMe { is_collector } }')->json('data.memberMe.is_collector'));

        $this->assertStringContainsString('pas autorisé', $this->as('modou', '{ collectorMembers { id } }')->json('errors.0.message'));
        $r = $this->as('modou', $this->recordQ('fatou', 'cotisation', 400));
        $this->assertStringContainsString('pas autorisé', $r->json('errors.0.message'));
        $this->assertSame(0, Contribution::withoutGlobalScopes()->count());

        $this->assertCount(3, $this->ok('awa', '{ collectorMembers { id full_name weekly_amount } }')->json('data.collectorMembers'));
    }

    public function test_weekly_cotisation_goes_to_the_last_tour_and_is_attributed(): void
    {
        $weeks = $this->ok('awa', "{ collectorMember(member_id: {$this->m['fatou']}) { weekly_amount weeks { period remaining } } }")->json('data.collectorMember');
        $this->assertSame('2026-12-06', $weeks['weeks'][0]['period']);           // dernier tour passé (pas le 20/12)

        $e = $this->ok('awa', $this->recordQ('fatou', 'cotisation', 300, '2026-12-06'))->json('data.collectorRecord');
        $this->assertSame(['cotisation', '2026-12-06', 'partial', true], [$e['kind'], $e['period'], $e['status'], $e['editable']]);

        $c = Contribution::withoutGlobalScopes()->first();
        $this->assertSame([$this->m['awa'], null], [$c->recorded_by_member_id, $c->recorded_by_user_id]);
        $this->assertSame($this->m['awa'], (int) DB::table('contribution_audits')->value('actor_member_id'));

        $weeks = $this->ok('awa', "{ collectorMember(member_id: {$this->m['fatou']}) { weeks { period paid remaining } } }")->json('data.collectorMember.weeks');
        $this->assertEquals([300, 100], [$weeks[0]['paid'], $weeks[0]['remaining']]);
    }

    public function test_settles_a_deferred_week_instead_of_duplicating(): void
    {
        Contribution::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'member_id' => $this->m['modou'], 'type' => 'cotisation',
            'amount' => 400, 'paid_at' => '2026-12-06', 'period' => '2026-12-06', 'status' => 'pending',
        ]);
        $this->assertTrue($this->ok('awa', "{ collectorMember(member_id: {$this->m['modou']}) { weeks { pending } } }")->json('data.collectorMember.weeks.0.pending'));

        $this->ok('awa', $this->recordQ('modou', 'cotisation', 400, '2026-12-06'));

        $this->assertSame(1, Contribution::withoutGlobalScopes()->count());
        $c = Contribution::withoutGlobalScopes()->first();
        $this->assertSame(['paid', $this->m['awa']], [$c->status, $c->recorded_by_member_id]);
    }

    public function test_event_and_transport_payments_follow_the_member_situation(): void
    {
        $lines = $this->ok('awa', "{ collectorMember(member_id: {$this->m['modou']}) { events { kind travels due remaining } } }")->json('data.collectorMember.events');
        $this->assertSame([['kind' => 'event', 'travels' => true, 'due' => 5000, 'remaining' => 5000], ['kind' => 'transport', 'travels' => false, 'due' => 0, 'remaining' => 0]], $lines);

        $e = $this->ok('awa', $this->recordQ('fatou', 'event', 2000, null, $this->eventId))->json('data.collectorRecord');
        $this->assertSame(['event', 'Magal', 'partial'], [$e['kind'], $e['event_name'], $e['status']]);
        $e = $this->ok('awa', $this->recordQ('fatou', 'transport', 3000, null, $this->eventId))->json('data.collectorRecord');
        $this->assertSame(['transport', 'paid'], [$e['kind'], $e['status']]);
        $this->assertSame(['autre', 'transport'], Contribution::withoutGlobalScopes()->orderBy('id')->pluck('type')->all());

        // Modou ne voyage pas ; un membre d'un autre dahira ; un événement clôturé
        $this->assertStringContainsString('pas concerné', $this->as('awa', $this->recordQ('modou', 'transport', 3000, null, $this->eventId))->json('errors.0.message'));
        $other = Dahira::create(['name' => 'Autre', 'slug' => 'autre', 'is_active' => true]);
        $intrus = Member::withoutGlobalScopes()->create(['dahira_id' => $other->id, 'first_name' => 'In', 'last_name' => 'Trus', 'is_active' => true]);
        $this->m['intrus'] = $intrus->id;
        $this->assertStringContainsString('introuvable', $this->as('awa', $this->recordQ('intrus', 'cotisation', 400))->json('errors.0.message'));
        DahiraEvent::withoutGlobalScopes()->whereKey($this->eventId)->update(['status' => 'closed']);
        $this->assertStringContainsString('clôturé', $this->as('awa', $this->recordQ('fatou', 'event', 1000, null, $this->eventId))->json('errors.0.message'));
        $this->assertSame(2, Contribution::withoutGlobalScopes()->count());
    }

    public function test_own_entries_can_be_fixed_or_cancelled_for_24_hours_only(): void
    {
        $id = $this->ok('awa', $this->recordQ('fatou', 'cotisation', 4000, '2026-12-06'))->json('data.collectorRecord.id');

        $e = $this->ok('awa', "mutation { collectorUpdate(id: $id, amount: 400) { ".self::ENTRY.' } }')->json('data.collectorUpdate');
        $this->assertEquals(400, $e['amount']);

        // Saisie du bureau : pas touchable par le financier
        $tresorier = User::factory()->create(['dahira_id' => $this->dahira->id]);
        $staff = Contribution::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'member_id' => $this->m['modou'], 'type' => 'don', 'amount' => 1000, 'paid_at' => '2026-12-13', 'status' => 'paid',
            'recorded_by_user_id' => $tresorier->id,
        ]);
        $this->assertStringContainsString('introuvable', $this->as('awa', "mutation { collectorCancel(id: {$staff->id}) { id } }")->json('errors.0.message'));

        // Annulation : sort des totaux, reste dans « mes saisies »
        $e = $this->ok('awa', "mutation { collectorCancel(id: $id, reason: \"Erreur de membre\") { ".self::ENTRY.' } }')->json('data.collectorCancel');
        $this->assertSame([true, false], [$e['cancelled'], $e['editable']]);
        $this->assertEquals(0, $this->ok('awa', "{ collectorMember(member_id: {$this->m['fatou']}) { weeks { paid } } }")->json('data.collectorMember.weeks.0.paid'));
        $mine = $this->ok('awa', '{ myCollections { id cancelled } }')->json('data.myCollections');
        $this->assertSame([[(string) $id, true]], array_map(fn ($x) => [$x['id'], $x['cancelled']], $mine));
        $this->assertSame(['created', 'updated', 'cancelled'], DB::table('contribution_audits')->where('contribution_id', $id)->orderBy('id')->pluck('action')->all());
        $this->assertSame([$this->m['awa']], DB::table('contribution_audits')->where('contribution_id', $id)->distinct()->pluck('actor_member_id')->map(fn ($v) => (int) $v)->all());

        // Après 24 h : plus modifiable
        $id2 = $this->ok('awa', $this->recordQ('modou', 'cotisation', 400, '2026-12-06'))->json('data.collectorRecord.id');
        Carbon::setTestNow('2026-12-14 10:30:00');
        $this->assertStringContainsString('Délai', $this->as('awa', "mutation { collectorUpdate(id: $id2, amount: 100) { id } }")->json('errors.0.message'));
        $this->assertFalse($this->ok('awa', '{ myCollections { id editable } }')->json('data.myCollections.0.editable'));
    }

    // ── helpers ──────────────────────────────────────────────────

    private function recordQ(string $who, string $kind, float $amount, ?string $period = null, ?int $eventId = null): string
    {
        $p = $period ? "period: \"$period\"," : '';
        $e = $eventId ? "event_id: $eventId," : '';

        return "mutation { collectorRecord(input: { member_id: {$this->m[$who]}, kind: $kind, $p $e amount: $amount }) { ".self::ENTRY.' } }';
    }

    private function member(string $first, int $cat, bool $collector = false): int
    {
        return Member::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'first_name' => $first, 'last_name' => 'Test',
            'is_active' => true, 'member_category_id' => $cat, 'is_collector' => $collector,
        ])->id;
    }

    private function ok(string $who, string $query): TestResponse
    {
        $r = $this->as($who, $query);
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));

        return $r;
    }

    private function as(string $who, string $query): TestResponse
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
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->withCredentials = false;

        return $r;
    }
}
