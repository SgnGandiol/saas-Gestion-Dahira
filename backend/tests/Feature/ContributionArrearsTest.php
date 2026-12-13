<?php

namespace Tests\Feature;

use App\Models\Dahira;
use App\Models\Member;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Cotisations hebdomadaires : un différé (« en attente ») est réglé, pas dupliqué.
 */
class ContributionArrearsTest extends TestCase
{
    use RefreshDatabase;

    private Dahira $dahira;
    private int $awa;
    private User $tresorier;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['super_admin', 'admin', 'tresorier', 'membre'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dahira = Dahira::create(['name' => 'MJ', 'slug' => 'mj', 'is_active' => true]);
        $this->awa = $this->member($this->dahira, 'Awa');
        $this->tresorier = User::factory()->create(['dahira_id' => $this->dahira->id]);
        $this->tresorier->assignRole('tresorier');
    }

    public function test_paying_an_arrear_settles_the_pending_week(): void
    {
        // Clôture du tour du 6 : Awa n'a pas payé → différé
        $this->record(400, '2026-12-06', '2026-12-06', 'pending');
        // Tour du 13 : Awa paie la semaine du 13 + l'arriéré du 6 (« payer avec arriérés »)
        $this->record(400, '2026-12-13', '2026-12-13', 'paid');
        $r = $this->record(400, '2026-12-13', '2026-12-06', 'paid');

        $this->assertNull($r->json('errors'));
        $this->assertSame(2, $this->rows()->count());                        // pas de 3e ligne
        $this->assertSame(0, $this->rows()->where('status', 'pending')->count());

        $week6 = $this->rows()->firstWhere('period', '2026-12-06');
        $this->assertSame('paid', $week6->status);
        $this->assertSame('2026-12-13', substr($week6->paid_at, 0, 10));     // date réelle du paiement
    }

    public function test_deferred_member_paying_later_on_the_same_tour(): void
    {
        $this->record(400, '2026-12-06', '2026-12-06', 'pending');
        $this->record(250, '2026-12-06', '2026-12-06', 'partial');

        $this->assertSame(1, $this->rows()->count());
        $this->assertSame('partial', $this->rows()->first()->status);
        $this->assertEquals(250, $this->rows()->first()->amount);
    }

    public function test_other_contributions_are_still_created(): void
    {
        $this->record(400, '2026-12-06', '2026-12-06', 'pending');

        $this->record(400, '2026-12-13', '2026-12-13', 'paid');                // autre semaine
        $this->record(1000, '2026-12-13', '2026-12-06', 'paid', 'don');        // pas une cotisation
        $this->record(5000, '2026-12-13', null, 'paid');                       // sans semaine (bouton général sans période)

        $this->assertSame(4, $this->rows()->count());
        $this->assertSame(1, $this->rows()->where('status', 'pending')->count());
    }

    public function test_member_of_another_dahira_is_refused(): void
    {
        $other = Dahira::create(['name' => 'Autre', 'slug' => 'autre', 'is_active' => true]);
        $intrus = $this->member($other, 'Intrus');

        $r = $this->gql($this->mutation($intrus, 400, '2026-12-13', '2026-12-13', 'paid'));

        $this->assertNotEmpty($r->json('errors'));
        $this->assertSame(0, DB::table('contributions')->count());
    }

    // ── helpers ──────────────────────────────────────────────────

    private function member(Dahira $d, string $first): int
    {
        return Member::withoutGlobalScopes()->create([
            'dahira_id' => $d->id, 'first_name' => $first, 'last_name' => 'Test', 'gender' => 'female', 'is_active' => true,
        ])->id;
    }

    private function rows()
    {
        return DB::table('contributions')->where('member_id', $this->awa)->get();
    }

    private function record(float $amount, string $paidAt, ?string $period, string $status, string $type = 'cotisation'): TestResponse
    {
        $r = $this->gql($this->mutation($this->awa, $amount, $paidAt, $period, $status, $type));
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));

        return $r;
    }

    private function mutation(int $memberId, float $amount, string $paidAt, ?string $period, string $status, string $type = 'cotisation'): string
    {
        $periodArg = $period ? "period: \"$period\"," : '';

        return "mutation { recordContribution(input: {
            dahira_id: {$this->dahira->id}, member_id: $memberId, type: $type, amount: $amount,
            paid_at: \"$paidAt\", $periodArg status: $status
        }) { id status amount period } }";
    }

    private function gql(string $query): TestResponse
    {
        Auth::forgetGuards();
        app(TenantManager::class)->clear();

        return $this->postJson('/graphql', ['query' => $query],
            ['Authorization' => 'Bearer '.$this->tresorier->createToken('t')->plainTextToken]);
    }
}
