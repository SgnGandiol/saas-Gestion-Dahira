<?php

namespace Tests\Feature;

use App\GraphQL\Directives\MutationAccessDirective;
use App\Models\Dahira;
use App\Models\User;
use App\Services\TenantManager;
use App\Support\Permissions;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Nuwave\Lighthouse\Schema\SchemaBuilder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Permissions du bureau : grille par défaut des rôles + permissions individuelles. */
class PermissionsTest extends TestCase
{
    use RefreshDatabase;

    private Dahira $dahira;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dahira = Dahira::create(['name' => 'MJ', 'slug' => 'mj', 'is_active' => true]);
    }

    public function test_every_mutation_is_classified(): void
    {
        $fields = array_keys(app(SchemaBuilder::class)->schema()->getMutationType()->getFields());
        $classified = array_merge(
            MutationAccessDirective::PUBLIC, MutationAccessDirective::MEMBER,
            MutationAccessDirective::ANY_ACCOUNT, MutationAccessDirective::SUPER_ADMIN,
            array_keys(Permissions::MUTATIONS),
        );

        $this->assertSame([], array_values(array_diff($fields, $classified)), 'Mutations sans permission : ajoutez-les à Permissions::MUTATIONS.');
        foreach (Permissions::MUTATIONS as $mutation => $permission) {
            $this->assertArrayHasKey($permission, Permissions::CATALOG, $mutation);
        }
    }

    public function test_seeder_is_idempotent_and_applies_the_default_grid(): void
    {
        (new RolesAndPermissionsSeeder())->run();
        (new RolesAndPermissionsSeeder())->run();

        $this->assertSame(count(Permissions::CATALOG), Permission::count());
        $this->assertSame(count(Permissions::CATALOG), Role::findByName('admin')->permissions()->count());
        $this->assertEqualsCanonicalizing(Permissions::forRole('tresorier'), Role::findByName('tresorier')->permissions->pluck('name')->all());
        $this->assertSame(0, Role::findByName('membre')->permissions()->count());
    }

    public function test_roles_follow_the_grid(): void
    {
        $cotisation = 'mutation($d: ID!, $m: ID!) { recordContribution(input: { dahira_id: $d, member_id: $m, amount: 100, type: cotisation, status: paid, paid_at: "2026-12-14" }) { id } }';
        $member = $this->memberId();

        $secretaire = $this->staff('secretaire');
        $this->assertDenied($this->gql($secretaire, $cotisation, ['d' => $this->dahira->id, 'm' => $member]));
        $this->assertAllowed($this->gql($secretaire, $this->createHouse()));

        $tresorier = $this->staff('tresorier');
        $this->assertAllowed($this->gql($tresorier, $cotisation, ['d' => $this->dahira->id, 'm' => $member]));
        $this->assertAllowed($this->gql($tresorier, $this->createMember('Fatou')));
        $this->assertDenied($this->gql($tresorier, $this->createHouse()));

        $organisateur = $this->staff('organisateur');
        $this->assertDenied($this->gql($organisateur, $this->createMember('Aliou')));

        $membre = $this->staff('membre');
        $this->assertDenied($this->gql($membre, $this->createMember('Ibou')));

        $admin = $this->staff('admin');
        $this->assertAllowed($this->gql($admin, $this->createHouse()));
    }

    public function test_individual_permission_extends_the_role(): void
    {
        $secretaire = $this->staff('secretaire');
        $cotisation = 'mutation($d: ID!, $m: ID!) { recordContribution(input: { dahira_id: $d, member_id: $m, amount: 100, type: cotisation, status: paid, paid_at: "2026-12-14" }) { id } }';
        $vars = ['d' => $this->dahira->id, 'm' => $this->memberId()];

        $this->assertDenied($this->gql($secretaire, $cotisation, $vars));
        $secretaire->givePermissionTo(Permissions::FINANCE_RECORD);
        $this->assertAllowed($this->gql($secretaire->fresh(), $cotisation, $vars));
    }

    // ── helpers ──────────────────────────────────────────────────

    private function createHouse(): string
    {
        return "mutation { createHouse(input: { dahira_id: {$this->dahira->id}, address: \"Thiès\" }) { id } }";
    }

    private function createMember(string $first): string
    {
        return "mutation { createMember(input: { dahira_id: {$this->dahira->id}, first_name: \"$first\", last_name: \"Fall\", gender: female }) { id } }";
    }

    private function memberId(): int
    {
        return \App\Models\Member::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'first_name' => 'Awa', 'last_name' => 'Loum', 'gender' => 'female', 'is_active' => true,
        ])->id;
    }

    private function staff(string $role): User
    {
        $u = User::factory()->create(['dahira_id' => $this->dahira->id]);
        $u->assignRole($role);

        return $u;
    }

    private function gql(User $user, string $query, array $variables = []): TestResponse
    {
        Auth::forgetGuards();
        app(TenantManager::class)->clear();
        $token = $user->createToken('t')->plainTextToken;

        return $this->postJson('/graphql', ['query' => $query, 'variables' => $variables], ['Authorization' => "Bearer $token"]);
    }

    private function assertDenied(TestResponse $r): void
    {
        $this->assertStringContainsString('permission', json_encode($r->json('errors'), JSON_UNESCAPED_UNICODE), $r->getContent());
    }

    private function assertAllowed(TestResponse $r): void
    {
        $this->assertNull($r->json('errors'), $r->getContent());
    }
}
