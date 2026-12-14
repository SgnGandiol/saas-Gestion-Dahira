<?php

namespace Tests\Feature;

use App\Models\Contribution;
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

/** Traçabilité des paiements : auteur, journal, corrections, annulations, financiers. */
class ContributionAuditTest extends TestCase
{
    use RefreshDatabase;

    private Dahira $dahira;
    private User $admin;
    private User $tresorier;
    private int $awa;
    private int $modou;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['super_admin', 'admin', 'secretaire', 'tresorier', 'membre'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dahira = Dahira::create(['name' => 'MJ', 'slug' => 'mj', 'is_active' => true]);
        $cat = MemberCategory::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'name' => 'XL', 'label' => 'XL', 'weekly_amount' => 400, 'sort_order' => 1,
        ])->id;
        $this->awa   = $this->member('Awa', $cat);
        $this->modou = $this->member('Modou', $cat);

        $this->admin     = $this->user('admin', 'Admin Principal');
        $this->tresorier = $this->user('tresorier', 'Trésorier Fall');
    }

    public function test_each_payment_records_its_author_and_a_created_entry(): void
    {
        $id = $this->record($this->tresorier, $this->awa, 400);

        $c = Contribution::withoutGlobalScopes()->find($id);
        $this->assertSame($this->tresorier->id, $c->recorded_by_user_id);
        $this->assertNull($c->recorded_by_member_id);

        $h = $this->history($this->admin);
        $this->assertSame(1, $h['total']);
        $this->assertSame(['created', 'user', 'Trésorier Fall', 'Awa Test', 400.0],
            [$h['entries'][0]['action'], $h['entries'][0]['actor_kind'], $h['entries'][0]['actor_name'], $h['entries'][0]['member_name'], (float) $h['entries'][0]['amount']]);
    }

    public function test_settling_a_pending_week_is_attributed_to_who_collects(): void
    {
        // Ligne « en attente » créée automatiquement (tour clôturé sans paiement) : pas un encaissement
        Contribution::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'member_id' => $this->awa, 'type' => 'cotisation',
            'amount' => 400, 'paid_at' => '2026-12-06', 'period' => '2026-12-06', 'status' => 'pending',
        ]);
        $this->assertSame(0, DB::table('contribution_audits')->count());

        $this->record($this->tresorier, $this->awa, 400, '2026-12-06');

        $this->assertSame(1, Contribution::withoutGlobalScopes()->count());   // réglée, pas dupliquée
        $this->assertSame($this->tresorier->id, Contribution::withoutGlobalScopes()->first()->recorded_by_user_id);
        $entry = $this->history($this->admin)['entries'][0];
        $this->assertSame('created', $entry['action']);
        $this->assertContains(['field' => 'status', 'before' => 'pending', 'after' => 'paid'], $entry['changes']);
    }

    public function test_correction_is_logged_with_before_and_after(): void
    {
        $id = $this->record($this->tresorier, $this->awa, 4000);

        $r = $this->gql($this->admin, "mutation { updateContribution(id: $id, input: { amount: 400 }) { amount } }");
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));
        $this->assertEquals(400, $r->json('data.updateContribution.amount'));

        $entry = $this->history($this->admin, 'action: updated')['entries'][0];
        $this->assertSame('Admin Principal', $entry['actor_name']);
        $this->assertSame([['field' => 'amount', 'before' => '4000', 'after' => '400']], $entry['changes']);
    }

    public function test_cancelled_payment_leaves_totals_but_stays_in_history(): void
    {
        $id = $this->record($this->tresorier, $this->awa, 400);
        $this->record($this->tresorier, $this->modou, 400);

        $r = $this->gql($this->admin, "mutation { cancelContribution(id: $id, reason: \"Doublon\") { id } }");
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));

        // Sort des listes et des totaux…
        $list = $this->gql($this->admin, "{ contributions(dahira_id: {$this->dahira->id}, first: 50) { data { id } } }")->json('data.contributions.data');
        $this->assertSame([(string) ($id + 1)], array_column($list, 'id'));

        // …mais reste dans l'historique, marqué annulé
        $h = $this->history($this->admin);
        $this->assertSame(3, $h['total']);
        $cancel = $h['entries'][0];
        $this->assertSame(['cancelled', true], [$cancel['action'], $cancel['cancelled']]);
        $this->assertSame([['field' => 'cancel_reason', 'before' => null, 'after' => 'Doublon']], $cancel['changes']);

        // Synthèse : le trésorier a saisi 2 paiements, dont 400 F encore valables ; l'admin a annulé 1
        $by = collect($h['authors'])->keyBy('actor_name');
        $this->assertSame([2, 400.0], [$by['Trésorier Fall']['created_count'], (float) $by['Trésorier Fall']['created_amount']]);
        $this->assertSame(1, $by['Admin Principal']['cancelled_count']);

        // Filtre par auteur
        $this->assertSame(2, $this->history($this->admin, "author: \"user:{$this->tresorier->id}\"")['total']);

        // Une seconde annulation est refusée
        $again = $this->gql($this->admin, "mutation { cancelContribution(id: $id) { id } }");
        $this->assertStringContainsString('déjà annulé', $again->json('errors.0.message'));
    }

    public function test_admin_designates_collectors(): void
    {
        $q = fn (int $id, string $v) => "mutation { setMemberCollector(member_id: $id, is_collector: $v) { id is_collector } }";

        $r = $this->gql($this->admin, $q($this->awa, 'true'));
        $this->assertTrue($r->json('data.setMemberCollector.is_collector'));
        $this->assertTrue((bool) DB::table('members')->where('id', $this->awa)->value('is_collector'));

        // Grille des permissions : le trésorier désigne aussi les financiers, pas le secrétaire
        $this->assertNull($this->gql($this->tresorier, $q($this->modou, 'true'))->json('errors'));
        $this->assertNotEmpty($this->gql($this->user('secretaire', 'Sec'), $q($this->modou, 'false'))->json('errors'));

        // Un membre d'un autre dahira est introuvable
        $other = Dahira::create(['name' => 'Autre', 'slug' => 'autre', 'is_active' => true]);
        $intrus = Member::withoutGlobalScopes()->create(['dahira_id' => $other->id, 'first_name' => 'In', 'last_name' => 'Trus', 'is_active' => true]);
        $this->assertNotEmpty($this->gql($this->admin, $q($intrus->id, 'true'))->json('errors'));
        $this->assertFalse((bool) DB::table('members')->where('id', $intrus->id)->value('is_collector'));
    }

    public function test_history_and_corrections_are_restricted(): void
    {
        $id = $this->record($this->tresorier, $this->awa, 400);
        $secretaire = $this->user('secretaire', 'Sec');

        $this->assertNotEmpty($this->gql($secretaire, "{ contributionHistory(dahira_id: {$this->dahira->id}) { total } }")->json('errors'));
        $this->assertNotEmpty($this->gql($secretaire, "mutation { cancelContribution(id: $id) { id } }")->json('errors'));
        $this->assertNotEmpty($this->gql($secretaire, "mutation { updateContribution(id: $id, input: { amount: 1 }) { id } }")->json('errors'));

        // Admin d'un autre dahira : ni l'historique, ni le paiement
        $other = Dahira::create(['name' => 'Autre', 'slug' => 'autre', 'is_active' => true]);
        $outsider = User::factory()->create(['dahira_id' => $other->id]);
        $outsider->assignRole('admin');
        $this->assertNotEmpty($this->gql($outsider, "{ contributionHistory(dahira_id: {$this->dahira->id}) { total } }")->json('errors'));
        $this->assertNotEmpty($this->gql($outsider, "mutation { cancelContribution(id: $id) { id } }")->json('errors'));
        $this->assertNull(Contribution::withoutGlobalScopes()->find($id)->cancelled_at);
    }

    // ── helpers ──────────────────────────────────────────────────

    private function record(User $as, int $memberId, float $amount, ?string $period = null): int
    {
        $p = $period ? "period: \"$period\"," : '';
        $r = $this->gql($as, "mutation { recordContribution(input: { dahira_id: {$this->dahira->id}, member_id: $memberId,
            type: cotisation, amount: $amount, paid_at: \"2026-12-13\", $p status: paid }) { id } }");
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));

        return (int) $r->json('data.recordContribution.id');
    }

    private function history(User $as, string $filters = ''): array
    {
        $r = $this->gql($as, "{ contributionHistory(dahira_id: {$this->dahira->id} $filters) {
            total
            entries { action actor_kind actor_name member_name amount cancelled changes { field before after } }
            authors { key actor_name created_count created_amount updated_count cancelled_count }
        } }");
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));

        return $r->json('data.contributionHistory');
    }

    private function member(string $first, int $cat): int
    {
        return Member::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'first_name' => $first, 'last_name' => 'Test',
            'is_active' => true, 'member_category_id' => $cat,
        ])->id;
    }

    private function user(string $role, string $name): User
    {
        $u = User::factory()->create(['dahira_id' => $this->dahira->id, 'name' => $name]);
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
}
