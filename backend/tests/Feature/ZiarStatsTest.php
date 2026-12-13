<?php

namespace Tests\Feature;

use App\GraphQL\Queries\ZiarStatsQuery;
use App\Models\Dahira;
use App\Models\Member;
use App\Models\MemberCategory;
use App\Models\User;
use App\Services\TenantManager;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ZiarStatsTest extends TestCase
{
    use RefreshDatabase;

    private Dahira $dahira;
    private array $cat = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['super_admin', 'admin', 'tresorier', 'membre'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        // Tour le vendredi (5) · période du vendredi 2 janvier au vendredi 27 mars 2026 = 13 vendredis
        $this->dahira = Dahira::create([
            'name' => 'Mafatihul Jinan', 'slug' => 'mj', 'is_active' => true, 'tour_day' => 5,
            'ziar_start_date' => '2026-01-02', 'ziar_date' => '2026-03-27',
        ]);

        foreach ([['X', 'Petit', 100, 1], ['XL', 'Adulte', 400, 3]] as [$code, $label, $weekly, $order]) {
            $this->cat[$code] = MemberCategory::withoutGlobalScopes()->create([
                'dahira_id' => $this->dahira->id, 'name' => $code, 'label' => $label,
                'weekly_amount' => $weekly, 'sort_order' => $order,
            ])->id;
        }

        Carbon::setTestNow('2026-01-30');   // 5e vendredi : 5 semaines écoulées
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_stats_per_category_over_the_ziar_period(): void
    {
        $awa   = $this->member('Awa', 'female', 'XL');
        $modou = $this->member('Modou', 'male', 'XL');
        $this->member('Baye', 'male', 'X');
        $this->member('Ancien', 'male', 'XL', false);

        $this->pay($awa, 2000, '2026-01-30');                 // 5 semaines : à jour
        $this->pay($modou, 1200, '2026-01-16');               // 3 semaines : 800 de retard
        $this->pay($modou, 400, '2025-12-20');                // avant la période : ignoré
        $this->pay($modou, 400, '2026-01-23', 'pending');     // en attente : ignoré
        $this->pay($awa, 5000, '2026-01-10', 'paid', $this->event());  // cotisation d'événement : ignorée

        $s = $this->asRole('tresorier')->json('data.ziarStats');

        $this->assertTrue($s['configured']);
        $this->assertSame(13, $s['weeks_total']);
        $this->assertSame(5, $s['weeks_elapsed']);
        $this->assertSame(56, $s['days_until_ziar']);

        $xl = collect($s['categories'])->firstWhere('code', 'XL');
        $this->assertSame(2, $xl['members_count']);              // inactif exclu
        $this->assertSame(1, $xl['female_count']);
        $this->assertEquals(400, $xl['weekly_amount']);
        $this->assertEquals(10400, $xl['total_due']);            // 400 × 13 × 2
        $this->assertEquals(4000, $xl['due_to_date']);           // 400 × 5 × 2
        $this->assertEquals(3200, $xl['total_collected']);
        $this->assertEquals(7200, $xl['remaining']);             // 3 200 + 4 000
        $this->assertEquals(800, $xl['late']);
        $this->assertSame(1, $xl['up_to_date_count']);

        $x = collect($s['categories'])->firstWhere('code', 'X');
        $this->assertEquals(1300, $x['total_due']);
        $this->assertEquals(500, $x['late']);

        $this->assertSame(['X', 'XL'], array_column($s['categories'], 'code'));
        $this->assertEquals(11700, $s['total_due']);
        $this->assertEquals(3200, $s['total_collected']);
        $this->assertEquals(8500, $s['remaining']);
        $this->assertEquals(1300, $s['late']);
    }

    public function test_not_configured_until_both_dates_are_set(): void
    {
        $this->dahira->update(['ziar_date' => null]);
        $this->member('Awa', 'female', 'XL');

        $s = $this->asRole('admin')->json('data.ziarStats');
        $this->assertFalse($s['configured']);
        $this->assertSame(0, $s['weeks_total']);
        $this->assertEquals(0, $s['total_due']);
        $this->assertSame(1, $s['members_count']);
    }

    public function test_admin_sets_the_period_from_update_dahira(): void
    {
        $r = $this->asRole('admin', "mutation { updateDahira(id: {$this->dahira->id}, input: { ziar_start_date: \"2026-02-06\", ziar_date: \"2026-12-25\" }) { ziar_start_date ziar_date } }");

        $this->assertSame(['ziar_start_date' => '2026-02-06', 'ziar_date' => '2026-12-25'], $r->json('data.updateDahira'));
    }

    public function test_access_is_restricted(): void
    {
        $this->assertNotEmpty($this->asRole('membre')->json('errors'));

        $other = Dahira::create(['name' => 'Autre', 'slug' => 'autre', 'is_active' => true]);
        $u = User::factory()->create(['dahira_id' => $other->id]);
        $u->assignRole('admin');
        $this->assertNotEmpty($this->gql($u, $this->statsQuery())->json('errors'));
    }

    public function test_week_counting(): void
    {
        $d = fn (string $s) => CarbonImmutable::parse($s);

        $this->assertSame(13, ZiarStatsQuery::weeks($d('2026-01-02'), $d('2026-03-27'), 5));
        $this->assertSame(12, ZiarStatsQuery::weeks($d('2026-01-03'), $d('2026-03-27'), 5));  // démarre un samedi
        $this->assertSame(0, ZiarStatsQuery::weeks($d('2026-01-03'), $d('2026-01-08'), 5));   // aucun vendredi
        $this->assertSame(2, ZiarStatsQuery::weeks($d('2026-01-01'), $d('2026-01-14'), null)); // sans jour de tour
        $this->assertSame(0, ZiarStatsQuery::weeks($d('2026-02-01'), $d('2026-01-01'), 5));
    }

    // ── helpers ──────────────────────────────────────────────────

    private function member(string $first, string $gender, string $cat, bool $active = true): int
    {
        return Member::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'first_name' => $first, 'last_name' => 'Test',
            'gender' => $gender, 'is_active' => $active, 'member_category_id' => $this->cat[$cat],
        ])->id;
    }

    private function event(): int
    {
        return DB::table('events')->insertGetId([
            'dahira_id' => $this->dahira->id, 'name' => 'Thiant', 'type' => 'thiant', 'status' => 'active',
            'color' => '#000', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function pay(int $memberId, float $amount, string $date, string $status = 'paid', ?int $eventId = null): void
    {
        DB::table('contributions')->insert([
            'dahira_id' => $this->dahira->id, 'member_id' => $memberId, 'event_id' => $eventId,
            'type' => 'cotisation', 'amount' => $amount, 'paid_at' => $date, 'period' => $date, 'status' => $status,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function statsQuery(): string
    {
        return "{ ziarStats(dahira_id: {$this->dahira->id}) {
            configured start_date ziar_date weeks_total weeks_elapsed days_until_ziar
            members_count total_due due_to_date total_collected remaining late
            categories { code label weekly_amount members_count female_count male_count up_to_date_count
                         total_due due_to_date total_collected remaining late }
        } }";
    }

    private function asRole(string $role, ?string $query = null): TestResponse
    {
        $u = User::factory()->create(['dahira_id' => $this->dahira->id]);
        $u->assignRole($role);

        return $this->gql($u, $query ?? $this->statsQuery());
    }

    private function gql(User $u, string $query): TestResponse
    {
        Auth::forgetGuards();
        app(TenantManager::class)->clear();

        return $this->postJson('/graphql', ['query' => $query], ['Authorization' => 'Bearer '.$u->createToken('t')->plainTextToken]);
    }
}
