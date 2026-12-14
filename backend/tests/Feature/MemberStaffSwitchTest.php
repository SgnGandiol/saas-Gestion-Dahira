<?php

namespace Tests\Feature;

use App\Auth\MemberDeviceAuthenticator;
use App\Models\Dahira;
use App\Models\Member;
use App\Models\MemberDevice;
use App\Models\MemberProfileChange;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Bascule entre le compte du bureau et l'espace membre du même responsable. */
class MemberStaffSwitchTest extends TestCase
{
    use RefreshDatabase;

    private const LINK = 'mutation($m: ID!, $u: ID) { linkMemberUser(member_id: $m, user_id: $u) { id } }';
    private const SWITCH = 'mutation { switchToMemberSpace { profile { member_id } } }';

    private Dahira $dahira;
    private Member $moussa;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dahira = Dahira::create(['name' => 'MJ', 'slug' => 'mj', 'is_active' => true]);
        $this->moussa = $this->member('Moussa');
        $this->admin = $this->staff('admin');
    }

    public function test_admin_links_his_account_then_switches_to_his_member_space(): void
    {
        $this->assertNull($this->asUser($this->admin, self::LINK, ['m' => $this->moussa->id, 'u' => $this->admin->id])->json('errors'));
        $this->assertSame($this->admin->id, $this->moussa->fresh()->user_id);

        // Journalisé comme action du bureau
        $log = MemberProfileChange::withoutGlobalScopes()->sole();
        $this->assertSame(['user_id', null, $this->admin->email, $this->admin->id], [$log->field, $log->before, $log->after, $log->actor_user_id]);
        $this->assertTrue($this->asUser($this->admin, "{ memberProfileChanges(member_id: {$this->moussa->id}) { by_office } }")->json('data.memberProfileChanges.0.by_office'));

        // Bascule : cookie d'appareil posé, sans lien
        $r = $this->asUser($this->admin, self::SWITCH);
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));
        $this->assertSame((string) $this->moussa->id, (string) $r->json('data.switchToMemberSpace.profile.member_id'));
        $cookie = $r->getCookie(MemberDeviceAuthenticator::COOKIE, false)->getValue();
        $this->assertSame(1, MemberDevice::withoutGlobalScopes()->where('member_id', $this->moussa->id)->count());

        // L'espace membre connaît le compte rattaché (bouton « Espace administrateur »)
        Auth::forgetGuards();
        app(TenantManager::class)->clear();
        $me = $this->withCredentials()->withUnencryptedCookie(MemberDeviceAuthenticator::COOKIE, $cookie)
            ->postJson('/graphql', ['query' => '{ memberMe { first_name staff_user_id } }'], [MemberDeviceAuthenticator::PROFILE_HEADER => (string) $this->moussa->id]);
        $this->assertSame(['Moussa', (string) $this->admin->id], [$me->json('data.memberMe.first_name'), (string) $me->json('data.memberMe.staff_user_id')]);
    }

    public function test_linking_rules(): void
    {
        $other = $this->member('Fatou');
        $tresorier = $this->staff('tresorier');

        // Secrétaire / trésorier : refusé
        $this->assertNotEmpty($this->asUser($this->staff('secretaire'), self::LINK, ['m' => $this->moussa->id, 'u' => $tresorier->id])->json('errors'));

        // Compte d'un autre dahira : refusé
        $foreign = User::factory()->create(['dahira_id' => Dahira::create(['name' => 'B', 'slug' => 'b', 'is_active' => true])->id]);
        $this->assertStringContainsString('dahira', json_encode($this->asUser($this->admin, self::LINK, ['m' => $this->moussa->id, 'u' => $foreign->id])->json('errors'), JSON_UNESCAPED_UNICODE));

        // Un compte = une fiche
        $this->asUser($this->admin, self::LINK, ['m' => $this->moussa->id, 'u' => $tresorier->id]);
        $this->assertStringContainsString('Moussa', json_encode($this->asUser($this->admin, self::LINK, ['m' => $other->id, 'u' => $tresorier->id])->json('errors'), JSON_UNESCAPED_UNICODE));

        // Détacher : refusé tant que le compte de l'équipe est actif (pas d'équipe sans fiche)
        $this->assertNotEmpty($this->asUser($this->admin, self::LINK, ['m' => $this->moussa->id, 'u' => null])->json('errors'));
        $this->assertSame($tresorier->id, $this->moussa->fresh()->user_id);

        // Compte désactivé : la fiche peut être détachée
        $tresorier->forceFill(['deactivated_at' => now()])->save();
        $this->asUser($this->admin, self::LINK, ['m' => $this->moussa->id, 'u' => null]);
        $this->assertNull($this->moussa->fresh()->user_id);
        $this->assertSame(2, MemberProfileChange::withoutGlobalScopes()->count());
    }

    public function test_super_admin_without_dahira_links_his_own_account(): void
    {
        $super = $this->staff('super_admin');
        $super->forceFill(['dahira_id' => null])->save();

        // Un administrateur du dahira ne peut pas rattacher le compte du super administrateur
        $this->assertNotEmpty($this->asUser($this->admin, self::LINK, ['m' => $this->moussa->id, 'u' => $super->id])->json('errors'));

        // Le super administrateur rattache son propre compte, puis bascule
        $r = $this->asUser($super, self::LINK, ['m' => $this->moussa->id, 'u' => $super->id], $this->dahira->id);
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));
        $this->assertSame($super->id, $this->moussa->fresh()->user_id);
        $this->assertSame((string) $this->moussa->id, (string) $this->asUser($super, self::SWITCH)->json('data.switchToMemberSpace.profile.member_id'));
    }

    public function test_switch_is_refused_without_an_active_linked_member(): void
    {
        $this->assertStringContainsString('Aucune fiche', json_encode($this->asUser($this->admin, self::SWITCH)->json('errors'), JSON_UNESCAPED_UNICODE));

        $this->moussa->forceFill(['user_id' => $this->admin->id, 'is_active' => false])->save();
        $this->assertStringContainsString('inactive', json_encode($this->asUser($this->admin, self::SWITCH)->json('errors'), JSON_UNESCAPED_UNICODE));

        // Sans session du bureau : refusé
        Auth::forgetGuards();
        $this->assertNotEmpty($this->postJson('/graphql', ['query' => self::SWITCH])->json('errors'));
        $this->assertSame(0, MemberDevice::withoutGlobalScopes()->count());
    }

    // ── helpers ──────────────────────────────────────────────────

    private function member(string $first): Member
    {
        return Member::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'first_name' => $first, 'last_name' => 'Ndiaye', 'gender' => 'male', 'is_active' => true,
        ]);
    }

    private function staff(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $u = User::factory()->create(['dahira_id' => $this->dahira->id]);
        $u->assignRole($role);

        return $u;
    }

    private function asUser(User $user, string $query, array $variables = [], ?int $tenant = null): TestResponse
    {
        Auth::forgetGuards();
        app(TenantManager::class)->clear();
        $token = $user->createToken('t')->plainTextToken;
        $headers = ['Authorization' => "Bearer $token"] + ($tenant ? ['X-Tenant-ID' => (string) $tenant] : []);

        return $this->postJson('/graphql', ['query' => $query, 'variables' => $variables], $headers);
    }
}
