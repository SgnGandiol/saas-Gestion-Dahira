<?php

namespace Tests\Feature;

use App\Auth\MemberDeviceAuthenticator;
use App\Models\Dahira;
use App\Models\Member;
use App\Models\MemberDevice;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MemberAccessAdminTest extends TestCase
{
    use RefreshDatabase;

    private Dahira $dahiraA;
    private Dahira $dahiraB;
    private Member $awa;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['super_admin', 'admin', 'secretaire', 'tresorier', 'membre'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dahiraA = Dahira::create(['name' => 'Mafatihul Jinan', 'slug' => 'mafatihul-jinan', 'is_active' => true]);
        $this->dahiraB = Dahira::create(['name' => 'Autre', 'slug' => 'autre', 'is_active' => true]);

        $this->awa = Member::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahiraA->id, 'first_name' => 'Awa', 'last_name' => 'Loum',
            'gender' => 'female', 'is_active' => true,
        ]);
    }

    public function test_admin_generates_a_link_and_code_that_log_the_member_in(): void
    {
        $data = $this->asUser($this->user('admin'), $this->generateQuery(), ['m' => $this->awa->id])
            ->json('data.generateMemberLoginLink');

        $this->assertMatchesRegularExpression('#/l/[a-f0-9]{48}$#', $data['url']);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $data['code']);

        $redeem = $this->anonymous('mutation($c: String!) { redeemLoginCode(code: $c) { profile { member_id } } }', ['c' => $data['code']]);
        $redeem->assertJsonPath('data.redeemLoginCode.profile.member_id', (string) $this->awa->id);
    }

    public function test_secretary_can_generate_but_treasurer_and_member_cannot(): void
    {
        $this->asUser($this->user('secretaire'), $this->generateQuery(), ['m' => $this->awa->id])
            ->assertJsonPath('data.generateMemberLoginLink.member_id', (string) $this->awa->id);

        foreach (['tresorier', 'membre'] as $role) {
            $errors = $this->asUser($this->user($role), $this->generateQuery(), ['m' => $this->awa->id])->json('errors');
            $this->assertNotEmpty($errors, "Le rôle {$role} ne doit pas générer de lien");
        }
    }

    public function test_admin_of_another_dahira_is_refused_even_with_spoofed_tenant_header(): void
    {
        $outsider = $this->user('admin', $this->dahiraB);

        $response = $this->asUser($outsider, $this->generateQuery(), ['m' => $this->awa->id],
            ['X-Tenant-ID' => (string) $this->dahiraA->id]);

        $this->assertNotEmpty($response->json('errors'));
        $this->assertNull($response->json('data.generateMemberLoginLink'));
    }

    public function test_admin_lists_and_revokes_member_devices(): void
    {
        $secret = MemberDeviceAuthenticator::newSecret();
        $device = MemberDevice::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahiraA->id, 'member_id' => $this->awa->id,
            'device_hash' => MemberDeviceAuthenticator::hash($secret),
            'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)',
            'last_used_at' => now(),
        ]);
        $admin = $this->user('admin');

        $list = $this->asUser($admin, 'query($m: ID!) { memberDevices(member_id: $m) { id user_agent revoked_at } }', ['m' => $this->awa->id])
            ->json('data.memberDevices');
        $this->assertCount(1, $list);
        $this->assertNull($list[0]['revoked_at']);

        $this->asUser($admin, 'mutation($id: ID!) { revokeMemberDevice(id: $id) { revoked_at } }', ['id' => $device->id])
            ->assertJsonPath('data.revokeMemberDevice.revoked_at', fn ($v) => $v !== null);

        // Le membre est déconnecté de cet appareil
        $me = $this->anonymous('{ memberMe { id } }', [], $secret, $this->awa->id);
        $this->assertSame('Unauthenticated.', $me->json('errors.0.message'));
    }

    // ── helpers ──────────────────────────────────────────────────

    private function generateQuery(): string
    {
        return 'mutation($m: ID!) { generateMemberLoginLink(member_id: $m) { member_id url code expires_at } }';
    }

    private function user(string $role, ?Dahira $dahira = null): User
    {
        $user = User::factory()->create(['dahira_id' => ($dahira ?? $this->dahiraA)->id]);
        $user->assignRole($role);

        return $user;
    }

    private function asUser(User $user, string $query, array $variables = [], array $headers = []): TestResponse
    {
        $this->resetState();
        $token = $user->createToken('test')->plainTextToken;

        return $this->postJson('/graphql', ['query' => $query, 'variables' => $variables],
            $headers + ['Authorization' => "Bearer {$token}"]);
    }

    private function anonymous(string $query, array $variables = [], ?string $secret = null, ?int $profile = null): TestResponse
    {
        $this->resetState();
        $request = $secret ? $this->withCredentials()->withUnencryptedCookie(MemberDeviceAuthenticator::COOKIE, $secret) : $this;
        $headers = $profile ? [MemberDeviceAuthenticator::PROFILE_HEADER => (string) $profile] : [];

        return $request->postJson('/graphql', ['query' => $query, 'variables' => $variables], $headers);
    }

    private function resetState(): void
    {
        Auth::forgetGuards();
        app(TenantManager::class)->clear();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->withCredentials = false;
    }
}
