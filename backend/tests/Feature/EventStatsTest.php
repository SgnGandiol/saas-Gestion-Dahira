<?php

namespace Tests\Feature;

use App\Models\Dahira;
use App\Models\Member;
use App\Models\MemberCategory;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EventStatsTest extends TestCase
{
    use RefreshDatabase;

    private Dahira $dahira;
    private int $eventId;
    private array $cat = [];
    private array $m = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['super_admin', 'admin', 'tresorier', 'membre'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dahira = Dahira::create(['name' => 'Mafatihul Jinan', 'slug' => 'mafatihul-jinan', 'is_active' => true]);

        foreach ([['X', 'Petit', 100, 1], ['L', 'Moyen', 200, 2], ['XL', 'Adulte', 400, 3]] as [$code, $label, $weekly, $order]) {
            $this->cat[$code] = MemberCategory::withoutGlobalScopes()->create([
                'dahira_id' => $this->dahira->id, 'name' => $code, 'label' => $label,
                'weekly_amount' => $weekly, 'sort_order' => $order,
            ])->id;
        }

        // XL : 3 adultes (2 femmes, 1 homme) · L : 2 · X : 1 · 1 sans catégorie · 1 inactif (ignoré)
        $this->m['awa']    = $this->member('Awa', 'female', 'XL');
        $this->m['fatou']  = $this->member('Fatou', 'female', 'XL');
        $this->m['modou']  = $this->member('Modou', 'male', 'XL');
        $this->m['binta']  = $this->member('Binta', 'female', 'L');
        $this->m['ameth']  = $this->member('Ameth', 'male', 'L');
        $this->m['baye']   = $this->member('Baye', 'male', 'X');
        $this->m['amsa']   = $this->member('Amsa', 'male', null);
        $this->member('Ancien', 'male', 'XL', false);

        // Événement : montant fixé pour XL (5 000) seulement ; L et X ne doivent rien (pas de repli hebdomadaire)
        $this->eventId = DB::table('events')->insertGetId([
            'dahira_id' => $this->dahira->id, 'name' => 'Ziar Touba', 'type' => 'ziar',
            'status' => 'active', 'color' => '#10b981', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('event_category_amounts')->insert([
            'event_id' => $this->eventId, 'member_category_id' => $this->cat['XL'], 'amount' => 5000,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->pay('awa', 5000, 'paid');
        $this->pay('fatou', 2000, 'partial');
        $this->pay('modou', 6000, 'paid');     // trop-perçu : ne compense pas Fatou
        $this->pay('binta', 200, 'paid');
        $this->pay('baye', 50, 'pending');     // en attente : non compté
        DB::table('contributions')->insert([      // transport : a ses propres statistiques, non compté ici
            'dahira_id' => $this->dahira->id, 'member_id' => $this->m['awa'], 'event_id' => $this->eventId,
            'type' => 'transport', 'amount' => 3000, 'paid_at' => now()->toDateString(), 'status' => 'paid',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_stats_per_category_for_a_ziar(): void
    {
        $stats = $this->asRole('tresorier')->json('data.eventStats');

        $xl = collect($stats['categories'])->firstWhere('code', 'XL');
        $this->assertSame(3, $xl['members_count']);
        $this->assertSame(2, $xl['female_count']);
        $this->assertSame(1, $xl['male_count']);
        $this->assertEquals(5000, $xl['amount_per_member']);
        $this->assertEquals(15000, $xl['total_due']);
        $this->assertEquals(13000, $xl['total_collected']);
        $this->assertEquals(3000, $xl['remaining']);          // seule Fatou doit encore 3 000
        $this->assertSame(2, $xl['paid_members_count']);

        $l = collect($stats['categories'])->firstWhere('code', 'L');
        $this->assertEquals(0, $l['amount_per_member']);      // pas de montant fixé : rien de dû
        $this->assertEquals(0, $l['total_due']);
        $this->assertEquals(200, $l['total_collected']);      // un versement reste compté
        $this->assertEquals(0, $l['remaining']);

        $x = collect($stats['categories'])->firstWhere('code', 'X');
        $this->assertEquals(0, $x['total_collected']);        // paiement « pending » ignoré
        $this->assertEquals(0, $x['remaining']);

        $none = collect($stats['categories'])->firstWhere('code', '—');
        $this->assertSame(1, $none['members_count']);
        $this->assertEquals(0, $none['total_due']);

        $this->assertSame(['X', 'L', 'XL', '—'], array_column($stats['categories'], 'code'));
        $this->assertSame(7, $stats['members_count']);        // membre inactif exclu
        $this->assertEquals(15000, $stats['total_due']);
        $this->assertEquals(3000, $stats['remaining']);
    }

    public function test_simple_members_and_other_dahiras_are_refused(): void
    {
        $this->assertNotEmpty($this->asRole('membre')->json('errors'));

        $other = Dahira::create(['name' => 'Autre', 'slug' => 'autre', 'is_active' => true]);
        $this->assertNotEmpty($this->asRole('admin', $other)->json('errors'));
    }

    // ── helpers ──────────────────────────────────────────────────

    private function member(string $first, string $gender, ?string $cat, bool $active = true): int
    {
        return Member::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'first_name' => $first, 'last_name' => 'Test',
            'gender' => $gender, 'is_active' => $active,
            'member_category_id' => $cat ? $this->cat[$cat] : null,
        ])->id;
    }

    private function pay(string $who, float $amount, string $status): void
    {
        DB::table('contributions')->insert([
            'dahira_id' => $this->dahira->id, 'member_id' => $this->m[$who], 'event_id' => $this->eventId,
            'type' => 'cotisation', 'amount' => $amount, 'paid_at' => now()->toDateString(), 'status' => $status,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function asRole(string $role, ?Dahira $dahira = null): TestResponse
    {
        Auth::forgetGuards();
        app(TenantManager::class)->clear();

        $user = User::factory()->create(['dahira_id' => ($dahira ?? $this->dahira)->id]);
        $user->assignRole($role);
        $token = $user->createToken('t')->plainTextToken;

        $query = 'query($e: ID!) { eventStats(event_id: $e) {
            members_count total_due total_collected remaining
            categories { code label amount_per_member members_count female_count male_count paid_members_count total_due total_collected remaining }
        } }';

        return $this->postJson('/graphql', ['query' => $query, 'variables' => ['e' => $this->eventId]], ['Authorization' => "Bearer {$token}"]);
    }
}
