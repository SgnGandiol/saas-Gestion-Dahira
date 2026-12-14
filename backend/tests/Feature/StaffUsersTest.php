<?php

namespace Tests\Feature;

use App\Models\Dahira;
use App\Models\User;
use App\Services\TenantManager;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Comptes de l'équipe du bureau : création, rôle, permissions individuelles. */
class StaffUsersTest extends TestCase
{
    use RefreshDatabase;

    private const CREATE = 'mutation($i: CreateStaffUserInput!) { createStaffUser(input: $i) { id roles permissions direct_permissions } }';
    private const UPDATE = 'mutation($id: ID!, $r: String!, $p: [String!]!) { updateStaffUser(id: $id, role: $r, permissions: $p) { id roles direct_permissions } }';

    private Dahira $dahira;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dahira = Dahira::create(['name' => 'MJ', 'slug' => 'mj', 'is_active' => true]);
        $this->admin = $this->staff('admin');
    }

    public function test_admin_creates_a_treasurer_with_an_extra_permission(): void
    {
        $r = $this->gql($this->admin, self::CREATE, ['i' => [
            'dahira_id' => $this->dahira->id, 'name' => 'Trésorier', 'email' => 'Tresor@Example.com', 'password' => 'secret123',
            'role' => 'tresorier', 'permissions' => [Permissions::FINANCE_RECORD, Permissions::HOUSES_MANAGE],
        ]]);
        $this->assertNull($r->json('errors'), $r->getContent());
        $u = $r->json('data.createStaffUser');

        $this->assertSame(['tresorier'], $u['roles']);
        // finance.record vient du rôle : seule la maison est individuelle
        $this->assertSame([Permissions::HOUSES_MANAGE], $u['direct_permissions']);
        $this->assertContains(Permissions::HOUSES_MANAGE, $u['permissions']);
        $this->assertSame('tresor@example.com', User::find($u['id'])->email);

        // Changement de rôle : permissions individuelles remplacées
        $r = $this->gql($this->admin, self::UPDATE, ['id' => $u['id'], 'r' => 'secretaire', 'p' => [Permissions::FINANCE_RECORD]]);
        $this->assertSame([['secretaire'], [Permissions::FINANCE_RECORD]], [$r->json('data.updateStaffUser.roles'), $r->json('data.updateStaffUser.direct_permissions')]);

        // Le catalogue est exposé avec les rôles par défaut
        $catalog = collect($this->gql($this->admin, '{ permissionCatalog { code roles } }')->json('data.permissionCatalog'))->keyBy('code');
        $this->assertSame(['admin', 'tresorier'], $catalog[Permissions::FINANCE_RECORD]['roles']);
    }

    public function test_guards(): void
    {
        $base = ['dahira_id' => $this->dahira->id, 'name' => 'Xavier', 'email' => 'x@example.com', 'password' => 'secret123'];

        // Pas de super_admin, rôle inconnu, permission inconnue
        $this->assertNotEmpty($this->gql($this->admin, self::CREATE, ['i' => $base + ['role' => 'super_admin']])->json('errors'));
        $this->assertNotEmpty($this->gql($this->admin, self::CREATE, ['i' => $base + ['role' => 'tresorier', 'permissions' => ['tout.faire']]])->json('errors'));

        // Sans users.manage : refusé
        $this->assertStringContainsString('permission', json_encode($this->gql($this->staff('secretaire'), self::CREATE, ['i' => $base + ['role' => 'tresorier']])->json('errors'), JSON_UNESCAPED_UNICODE));

        // Autre dahira : refusé
        $other = Dahira::create(['name' => 'B', 'slug' => 'b', 'is_active' => true]);
        $this->assertNotEmpty($this->gql($this->admin, self::CREATE, ['i' => ['dahira_id' => $other->id] + $base + ['role' => 'tresorier']])->json('errors'));
        $foreign = User::factory()->create(['dahira_id' => $other->id]);
        $foreign->assignRole('tresorier');
        $this->assertNotEmpty($this->gql($this->admin, self::UPDATE, ['id' => $foreign->id, 'r' => 'secretaire', 'p' => []])->json('errors'));

        // L'admin ne se rétrograde pas lui-même ; le super admin n'est pas modifiable ici
        $this->assertStringContainsString('propre rôle', json_encode($this->gql($this->admin, self::UPDATE, ['id' => $this->admin->id, 'r' => 'secretaire', 'p' => []])->json('errors'), JSON_UNESCAPED_UNICODE));
        $super = User::factory()->create(['dahira_id' => null]);
        $super->assignRole('super_admin');
        $this->assertNotEmpty($this->gql($this->admin, self::UPDATE, ['id' => $super->id, 'r' => 'secretaire', 'p' => []])->json('errors'));
        $this->assertSame(0, User::where('email', 'x@example.com')->count());
    }

    public function test_login_returns_permissions(): void
    {
        $u = $this->staff('organisateur');
        $r = $this->postJson('/graphql', ['query' => "mutation { login(email: \"{$u->email}\", password: \"password\") { user { roles permissions } } }"]);
        $this->assertEqualsCanonicalizing(Permissions::forRole('organisateur'), $r->json('data.login.user.permissions'));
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
}
