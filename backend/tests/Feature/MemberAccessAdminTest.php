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
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{8}$/', $data['code']);
        $this->assertNull($data['expires_at']);                           // permanent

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

    public function test_bulk_generation_returns_one_usable_line_per_member(): void
    {
        $fallou = Member::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahiraA->id, 'first_name' => 'Fallou', 'last_name' => 'Loum',
            'gender' => 'male', 'is_active' => true, 'phone' => '+221771234567',
        ]);
        $foreign = Member::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahiraB->id, 'first_name' => 'Fatou', 'last_name' => 'Sow',
            'gender' => 'female', 'is_active' => true,
        ]);
        $admin = $this->user('admin');
        $query = 'mutation($ids: [ID!]!) { generateMemberLoginLinks(member_ids: $ids) { member_id full_name phone url code } }';

        $rows = $this->asUser($admin, $query, ['ids' => [$fallou->id, $this->awa->id]])->json('data.generateMemberLoginLinks');
        $this->assertSame(['Awa Loum', 'Fallou Loum'], array_column($rows, 'full_name'));
        $this->assertSame('+221771234567', $rows[1]['phone']);
        $this->assertCount(2, array_unique(array_column($rows, 'code')));

        // Chaque code connecte bien son membre
        $this->anonymous('mutation($c: String!) { redeemLoginCode(code: $c) { profile { member_id } } }', ['c' => $rows[1]['code']])
            ->assertJsonPath('data.redeemLoginCode.profile.member_id', (string) $fallou->id);

        // Un membre d'un autre dahira dans le lot : tout est refusé
        $mixed = $this->asUser($admin, $query, ['ids' => [$this->awa->id, $foreign->id]]);
        $this->assertNotEmpty($mixed->json('errors'));
        $this->assertNull($mixed->json('data'));
    }

    public function test_access_overview_reports_devices_and_links(): void
    {
        $admin = $this->user('admin');
        $this->asUser($admin, $this->generateQuery(), ['m' => $this->awa->id]);

        $rows = $this->asUser($admin, 'query($d: ID!) { memberAccessOverview(dahira_id: $d) { full_name active_devices pending_link_expires_at link_created_at } }',
            ['d' => $this->dahiraA->id])->json('data.memberAccessOverview');

        $this->assertSame('Awa Loum', $rows[0]['full_name']);
        $this->assertSame(0, $rows[0]['active_devices']);
        $this->assertNull($rows[0]['pending_link_expires_at']);
        $this->assertNotNull($rows[0]['link_created_at']);

        $other = $this->asUser($this->user('admin', $this->dahiraB), 'query($d: ID!) { memberAccessOverview(dahira_id: $d) { full_name } }',
            ['d' => $this->dahiraA->id]);
        $this->assertNotEmpty($other->json('errors'));
    }

    public function test_admin_lists_every_link_with_its_code(): void
    {
        $admin = $this->user('admin');
        $issued = $this->asUser($admin, $this->generateQuery(), ['m' => $this->awa->id])->json('data.generateMemberLoginLink');
        $this->anonymous('mutation($c: String!) { redeemLoginCode(code: $c) { profile { member_id } } }', ['c' => $issued['code']]);

        $query = 'query($d: ID!) { memberLoginLinks(dahira_id: $d) { full_name url code uses_count active_devices created_at } }';
        $rows = collect($this->asUser($admin, $query, ['d' => $this->dahiraA->id])->json('data.memberLoginLinks'))->keyBy('full_name');

        $awa = $rows['Awa Loum'];
        $this->assertSame([$issued['url'], $issued['code'], 1, 1], [$awa['url'], $awa['code'], $awa['uses_count'], $awa['active_devices']]);

        // Réaffichage : toujours le même lien tant qu'il n'est pas régénéré
        $again = collect($this->asUser($admin, $query, ['d' => $this->dahiraA->id])->json('data.memberLoginLinks'))->keyBy('full_name');
        $this->assertSame($issued['code'], $again['Awa Loum']['code']);

        // Trésorier, autre dahira : refusé
        $this->assertNotEmpty($this->asUser($this->user('tresorier'), $query, ['d' => $this->dahiraA->id])->json('errors'));
        $this->assertNotEmpty($this->asUser($this->user('admin', $this->dahiraB), $query, ['d' => $this->dahiraA->id])->json('errors'));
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
