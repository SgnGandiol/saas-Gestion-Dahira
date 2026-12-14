<?php

namespace Tests\Feature;

use App\Models\Dahira;
use App\Models\Member;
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

    public function test_admin_makes_a_member_a_treasurer_who_logs_in_with_his_phone(): void
    {
        $awa = $this->member('Awa', '77 123 45 67');
        $r = $this->gql($this->admin, self::CREATE, ['i' => [
            'member_id' => $awa->id, 'password' => 'secret123',
            'role' => 'tresorier', 'permissions' => [Permissions::FINANCE_RECORD, Permissions::HOUSES_MANAGE],
        ]]);
        $this->assertNull($r->json('errors'), $r->getContent());
        $u = $r->json('data.createStaffUser');

        $this->assertSame(['tresorier'], $u['roles']);
        // finance.record vient du rôle : seule la maison est individuelle
        $this->assertSame([Permissions::HOUSES_MANAGE], $u['direct_permissions']);
        $account = User::find($u['id']);
        $this->assertSame(['Awa Loum', '+221771234567', null], [$account->name, $account->phone, $account->email]);
        $this->assertSame($account->id, $awa->fresh()->user_id);

        // Connexion par téléphone, quel que soit le format saisi
        Auth::forgetGuards();
        $login = $this->postJson('/graphql', ['query' => 'mutation { login(identifier: "+221 77 123 45 67", password: "secret123") { user { id } } }']);
        $this->assertSame((string) $account->id, (string) $login->json('data.login.user.id'), $login->getContent());

        // Changement de rôle : permissions individuelles remplacées
        $r = $this->gql($this->admin, self::UPDATE, ['id' => $u['id'], 'r' => 'secretaire', 'p' => [Permissions::FINANCE_RECORD]]);
        $this->assertSame([['secretaire'], [Permissions::FINANCE_RECORD]], [$r->json('data.updateStaffUser.roles'), $r->json('data.updateStaffUser.direct_permissions')]);

        $catalog = collect($this->gql($this->admin, '{ permissionCatalog { code roles } }')->json('data.permissionCatalog'))->keyBy('code');
        $this->assertSame(['admin', 'tresorier'], $catalog[Permissions::FINANCE_RECORD]['roles']);
    }

    public function test_guards(): void
    {
        $awa = $this->member('Awa', '771234567');
        $base = ['member_id' => $awa->id, 'password' => 'secret123'];

        // Pas de super_admin, permission inconnue, sans users.manage
        $this->assertNotEmpty($this->gql($this->admin, self::CREATE, ['i' => $base + ['role' => 'super_admin']])->json('errors'));
        $this->assertNotEmpty($this->gql($this->admin, self::CREATE, ['i' => $base + ['role' => 'tresorier', 'permissions' => ['tout.faire']]])->json('errors'));
        $this->assertStringContainsString('permission', json_encode($this->gql($this->staff('secretaire'), self::CREATE, ['i' => $base + ['role' => 'tresorier']])->json('errors'), JSON_UNESCAPED_UNICODE));

        // Membre sans téléphone, membre déjà dans l'équipe
        $sans = $this->member('Modou', null);
        $this->assertStringContainsString('téléphone', json_encode($this->gql($this->admin, self::CREATE, ['i' => ['member_id' => $sans->id, 'password' => 'secret123', 'role' => 'tresorier']])->json('errors'), JSON_UNESCAPED_UNICODE));
        $this->assertNull($this->gql($this->admin, self::CREATE, ['i' => $base + ['role' => 'tresorier']])->json('errors'));
        $this->assertStringContainsString('déjà un compte', json_encode($this->gql($this->admin, self::CREATE, ['i' => $base + ['role' => 'secretaire']])->json('errors'), JSON_UNESCAPED_UNICODE));

        // Membre d'un autre dahira : refusé
        $other = Dahira::create(['name' => 'B', 'slug' => 'b', 'is_active' => true]);
        $intrus = Member::withoutGlobalScopes()->create(['dahira_id' => $other->id, 'first_name' => 'In', 'last_name' => 'Trus', 'gender' => 'male', 'is_active' => true, 'phone' => '781112233']);
        $this->assertNotEmpty($this->gql($this->admin, self::CREATE, ['i' => ['member_id' => $intrus->id, 'password' => 'secret123', 'role' => 'tresorier']])->json('errors'));
        $foreign = User::factory()->create(['dahira_id' => $other->id]);
        $foreign->assignRole('tresorier');
        $this->assertNotEmpty($this->gql($this->admin, self::UPDATE, ['id' => $foreign->id, 'r' => 'secretaire', 'p' => []])->json('errors'));

        // L'admin ne se rétrograde pas lui-même ; le super admin n'est pas modifiable ici
        $this->assertStringContainsString('propre rôle', json_encode($this->gql($this->admin, self::UPDATE, ['id' => $this->admin->id, 'r' => 'secretaire', 'p' => []])->json('errors'), JSON_UNESCAPED_UNICODE));
        $super = User::factory()->create(['dahira_id' => null]);
        $super->assignRole('super_admin');
        $this->assertNotEmpty($this->gql($this->admin, self::UPDATE, ['id' => $super->id, 'r' => 'secretaire', 'p' => []])->json('errors'));
    }

    public function test_no_team_account_without_a_member_record(): void
    {
        $awa = $this->member('Awa', '771234567');
        $id = $this->gql($this->admin, self::CREATE, ['i' => ['member_id' => $awa->id, 'password' => 'secret123', 'role' => 'tresorier']])->json('data.createStaffUser.id');
        $account = User::find($id);
        $token = $account->createToken('t')->plainTextToken;

        // Détacher la fiche d'un compte actif de l'équipe : refusé
        $unlink = $this->gql($this->admin, 'mutation($m: ID!) { linkMemberUser(member_id: $m, user_id: null) { id } }', ['m' => $awa->id]);
        $this->assertStringContainsString('désactivez', json_encode($unlink->json('errors'), JSON_UNESCAPED_UNICODE));

        // Archiver le membre désactive son compte du bureau
        $this->gql($this->admin, "mutation { deleteMember(id: {$awa->id}) { id } }");
        $this->assertNotNull($account->fresh()->deactivated_at);
        Auth::forgetGuards();
        $this->assertSame('Unauthenticated.', $this->postJson('/graphql', ['query' => '{ me { id } }'], ['Authorization' => "Bearer $token"])->json('errors.0.message'));
    }

    public function test_deactivated_account_cannot_log_in_and_loses_its_session(): void
    {
        $active = 'mutation($id: ID!, $a: Boolean!) { setStaffUserActive(id: $id, active: $a) { id deactivated_at } }';
        $tresorier = $this->staff('tresorier');
        $token = $tresorier->createToken('t')->plainTextToken;

        $r = $this->gql($this->admin, $active, ['id' => $tresorier->id, 'a' => false]);
        $this->assertNotNull($r->json('data.setStaffUserActive.deactivated_at'), $r->getContent());

        // Session coupée, connexion refusée
        Auth::forgetGuards();
        $this->assertSame('Unauthenticated.', $this->postJson('/graphql', ['query' => '{ me { id } }'], ['Authorization' => "Bearer $token"])->json('errors.0.message'));
        $login = $this->postJson('/graphql', ['query' => "mutation { login(email: \"{$tresorier->email}\", password: \"password\") { token } }"]);
        $this->assertStringContainsString('désactivé', json_encode($login->json('errors'), JSON_UNESCAPED_UNICODE));

        // Réactivation
        $this->gql($this->admin, $active, ['id' => $tresorier->id, 'a' => true]);
        Auth::forgetGuards();
        $this->assertNotNull($this->postJson('/graphql', ['query' => "mutation { login(email: \"{$tresorier->email}\", password: \"password\") { token } }"])->json('data.login.token'));

        // Pas soi-même, pas le dernier admin, pas sans users.manage
        $this->assertStringContainsString('propre compte', json_encode($this->gql($this->admin, $active, ['id' => $this->admin->id, 'a' => false])->json('errors'), JSON_UNESCAPED_UNICODE));
        $other = $this->staff('admin');
        $this->assertNull($this->gql($other, $active, ['id' => $this->admin->id, 'a' => false])->json('errors'));
        // $other est désormais le seul admin actif : même le super admin ne peut pas le désactiver
        $super = User::factory()->create(['dahira_id' => null]);
        $super->assignRole('super_admin');
        $this->assertStringContainsString('dernier administrateur', json_encode($this->gql($super, $active, ['id' => $other->id, 'a' => false])->json('errors'), JSON_UNESCAPED_UNICODE));
        $this->assertNotEmpty($this->gql($this->staff('secretaire'), $active, ['id' => $tresorier->id, 'a' => false])->json('errors'));
    }

    public function test_account_phone_follows_the_member_record_when_free(): void
    {
        $awa = $this->member('Awa', '771234567');
        $id = $this->gql($this->admin, self::CREATE, ['i' => ['member_id' => $awa->id, 'password' => 'secret123', 'role' => 'tresorier']])->json('data.createStaffUser.id');

        // Le membre change de numéro : le compte suit
        $awa->fresh()->update(['phone' => '78 555 44 33']);
        $this->assertSame('+221785554433', User::find($id)->phone);

        // Numéro déjà pris par un autre compte : inchangé
        User::factory()->create(['dahira_id' => $this->dahira->id, 'phone' => '+221709998877']);
        $awa->fresh()->update(['phone' => '709998877']);
        $this->assertSame('+221785554433', User::find($id)->phone);

        // Compte existant sans téléphone rattaché à une fiche : reçoit celui de la fiche
        $this->admin->forceFill(['phone' => null])->save();
        $this->member('Admin', '761112233')->update(['user_id' => $this->admin->id]);
        $this->assertSame('+221761112233', $this->admin->fresh()->phone);
    }

    public function test_login_returns_permissions(): void
    {
        $u = $this->staff('organisateur');
        $r = $this->postJson('/graphql', ['query' => "mutation { login(email: \"{$u->email}\", password: \"password\") { user { roles permissions } } }"]);
        $this->assertEqualsCanonicalizing(Permissions::forRole('organisateur'), $r->json('data.login.user.permissions'));
    }

    private function member(string $first, ?string $phone): Member
    {
        return Member::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'first_name' => $first, 'last_name' => 'Loum', 'gender' => 'female', 'is_active' => true, 'phone' => $phone,
        ]);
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
