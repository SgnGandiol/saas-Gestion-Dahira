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
 * Isolation entre dahiras et contrôle des rôles sur les mutations
 * (ResolveTenantMiddleware + MutationAccessDirective).
 */
class CrossTenantWriteTest extends TestCase
{
    use RefreshDatabase;

    private Dahira $a;
    private Dahira $b;
    private int $memberB;
    private int $eventA;
    private int $eventB;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['super_admin', 'admin', 'secretaire', 'tresorier', 'organisateur', 'membre'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->a = Dahira::create(['name' => 'A', 'slug' => 'a', 'is_active' => true]);
        $this->b = Dahira::create(['name' => 'B', 'slug' => 'b', 'is_active' => true]);

        $this->memberB = Member::withoutGlobalScopes()->create([
            'dahira_id' => $this->b->id, 'first_name' => 'Awa', 'last_name' => 'B', 'gender' => 'female', 'is_active' => true,
        ])->id;
        $this->eventA = $this->event($this->a, 'Ziar A');
        $this->eventB = $this->event($this->b, 'Ziar B');
    }

    // ── Verrou X-Tenant-ID ───────────────────────────────────────

    public function test_admin_cannot_update_a_member_of_another_dahira_via_header(): void
    {
        $r = $this->gql($this->user('admin', $this->a),
            "mutation { updateMember(id: {$this->memberB}, input: { first_name: \"PIRATE\" }) { id } }",
            ['X-Tenant-ID' => (string) $this->b->id]);

        $this->assertNotEmpty($r->json('errors'));
        $this->assertSame('Awa', Member::withoutGlobalScopes()->find($this->memberB)->first_name);
    }

    public function test_admin_cannot_delete_an_event_of_another_dahira_via_header(): void
    {
        $r = $this->gql($this->user('admin', $this->a),
            "mutation { deleteEvent(id: {$this->eventB}) { id } }",
            ['X-Tenant-ID' => (string) $this->b->id]);

        $this->assertNotEmpty($r->json('errors'));
        $this->assertTrue(DB::table('events')->where('id', $this->eventB)->exists());
    }

    public function test_admin_cannot_read_members_of_another_dahira_via_header(): void
    {
        $r = $this->gql($this->user('admin', $this->a),
            "{ members(dahira_id: {$this->b->id}, first: 50) { data { id } } }",
            ['X-Tenant-ID' => (string) $this->b->id]);

        $this->assertNull($r->json('errors'));
        $this->assertSame([], $r->json('data.members.data'));
    }

    public function test_stale_header_does_not_lock_out_a_legit_admin(): void
    {
        $r = $this->gql($this->user('admin', $this->a),
            "mutation { deleteEvent(id: {$this->eventA}) { id } }",
            ['X-Tenant-ID' => (string) $this->b->id]);

        $this->assertNull($r->json('errors'));
        $this->assertFalse(DB::table('events')->where('id', $this->eventA)->exists());
    }

    public function test_super_admin_can_target_any_dahira(): void
    {
        $r = $this->gql($this->user('super_admin', $this->a),
            "mutation { deleteEvent(id: {$this->eventB}) { id } }",
            ['X-Tenant-ID' => (string) $this->b->id]);

        $this->assertNull($r->json('errors'));
        $this->assertFalse(DB::table('events')->where('id', $this->eventB)->exists());
    }

    // ── Rôles sur les mutations ─────────────────────────────────

    public function test_simple_member_account_cannot_write(): void
    {
        $u = $this->user('membre', $this->a);

        $r = $this->gql($u, "mutation { deleteEvent(id: {$this->eventA}) { id } }");
        $this->assertStringContainsString('permission', $r->json('errors.0.message'));
        $this->assertTrue(DB::table('events')->where('id', $this->eventA)->exists());

        $r = $this->gql($u, "mutation { createMember(input: { dahira_id: {$this->a->id}, first_name: \"Xa\", last_name: \"Yo\" }) { id } }");
        $this->assertStringContainsString('permission', $r->json('errors.0.message'));
        $this->assertSame(0, Member::withoutGlobalScopes()->where('first_name', 'Xa')->count());
    }

    public function test_dahira_id_argument_must_be_the_users_dahira(): void
    {
        $r = $this->gql($this->user('admin', $this->a),
            "mutation { createMember(input: { dahira_id: {$this->b->id}, first_name: \"Intrus\", last_name: \"Yo\" }) { id } }");

        $this->assertStringContainsString('pas le vôtre', $r->json('errors.0.message'));
        $this->assertSame(0, Member::withoutGlobalScopes()->where('first_name', 'Intrus')->count());
    }

    public function test_admin_can_only_update_their_own_dahira(): void
    {
        $admin = $this->user('admin', $this->a);

        $r = $this->gql($admin, "mutation { updateDahira(id: {$this->b->id}, input: { name: \"Volé\" }) { id } }");
        $this->assertNotEmpty($r->json('errors'));
        $this->assertSame('B', Dahira::find($this->b->id)->name);

        $r = $this->gql($admin, "mutation { updateDahira(id: {$this->a->id}, input: { name: \"A bis\" }) { id name } }");
        $this->assertSame('A bis', $r->json('data.updateDahira.name'));
    }

    public function test_dahira_creation_and_deletion_are_super_admin_only(): void
    {
        $r = $this->gql($this->user('admin', $this->a), "mutation { deleteDahira(id: {$this->a->id}) { id } }");
        $this->assertStringContainsString('super administrateur', $r->json('errors.0.message'));
        $this->assertNotNull(Dahira::find($this->a->id));
    }

    public function test_staff_roles_keep_write_access(): void
    {
        // Grille des permissions : membres gérés par admin, secrétaire, trésorier ; pas l'organisateur
        foreach (['admin', 'secretaire', 'tresorier'] as $i => $role) {
            $r = $this->gql($this->user($role, $this->a),
                "mutation { createMember(input: { dahira_id: {$this->a->id}, first_name: \"Staff{$i}\", last_name: \"Ok\" }) { id } }");
            $this->assertNull($r->json('errors'), $role.' : '.json_encode($r->json('errors')));
        }
        $r = $this->gql($this->user('organisateur', $this->a),
            "mutation { createMember(input: { dahira_id: {$this->a->id}, first_name: \"Orga\", last_name: \"No\" }) { id } }");
        $this->assertStringContainsString('permission', $r->json('errors.0.message'));
    }

    public function test_public_mutations_stay_reachable_without_account(): void
    {
        Auth::forgetGuards();
        app(TenantManager::class)->clear();

        $r = $this->postJson('/graphql', ['query' => 'mutation { redeemLoginCode(code: "000000") { member_id } }']);
        $this->assertStringNotContainsString('responsables', (string) $r->json('errors.0.message'));
    }

    // ── helpers ──────────────────────────────────────────────────

    private function event(Dahira $d, string $name): int
    {
        return DB::table('events')->insertGetId([
            'dahira_id' => $d->id, 'name' => $name, 'type' => 'ziar', 'status' => 'active',
            'color' => '#10b981', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function user(string $role, Dahira $d): User
    {
        $u = User::factory()->create(['dahira_id' => $d->id]);
        $u->assignRole($role);

        return $u;
    }

    private function gql(User $u, string $query, array $headers = []): TestResponse
    {
        Auth::forgetGuards();
        app(TenantManager::class)->clear();

        return $this->postJson('/graphql', ['query' => $query],
            $headers + ['Authorization' => 'Bearer '.$u->createToken('t')->plainTextToken]);
    }
}
