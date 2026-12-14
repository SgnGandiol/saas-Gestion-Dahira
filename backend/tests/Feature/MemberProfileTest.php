<?php

namespace Tests\Feature;

use App\Auth\MemberDeviceAuthenticator;
use App\Models\Dahira;
use App\Models\Member;
use App\Models\MemberCategory;
use App\Models\MemberProfileChange;
use App\Models\User;
use App\Services\MemberLoginService;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Le membre complète son profil depuis son espace (appliqué directement, journalisé). */
class MemberProfileTest extends TestCase
{
    use RefreshDatabase;

    private const ME = '{ memberMe { first_name last_name phone email gender profession photo_url profile_completion profile_missing } }';

    private Dahira $dahira;
    private Member $awa;
    private string $device;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dahira = Dahira::create(['name' => 'MJ', 'slug' => 'mj', 'is_active' => true]);
        $cat = MemberCategory::withoutGlobalScopes()->create(['dahira_id' => $this->dahira->id, 'name' => 'XL', 'label' => 'XL', 'weekly_amount' => 400]);
        $this->awa = Member::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'member_category_id' => $cat->id, 'first_name' => 'Awa', 'last_name' => 'Loum',
            'gender' => 'female', 'is_active' => true, 'joined_at' => '2020-01-01',
        ]);
        Member::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'first_name' => 'Modou', 'last_name' => 'Fall', 'gender' => 'male', 'is_active' => true, 'phone' => '+221 77 111 22 33',
        ]);

        $token = app(MemberLoginService::class)->issue($this->awa)['token'];
        $r = $this->gql('mutation($t: String!) { consumeLoginLink(token: $t) { profile { member_id } } }', ['t' => $token], false);
        $this->device = $r->getCookie(MemberDeviceAuthenticator::COOKIE, false)->getValue();
    }

    public function test_member_completes_his_profile_and_changes_are_logged(): void
    {
        $me = $this->gql(self::ME)->json('data.memberMe');
        $this->assertSame([0, ['photo_url', 'phone', 'profession', 'email']], [$me['profile_completion'], $me['profile_missing']]);

        $r = $this->gql('mutation($i: MyProfileInput!) { updateMyProfile(input: $i) { first_name phone email profession profile_completion profile_missing } }',
            ['i' => ['first_name' => ' Aïssatou ', 'phone' => '77 123 45 67', 'email' => 'awa@example.com', 'profession' => 'Couturière']]);
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));
        $this->assertSame(['Aïssatou', '+221771234567', 'awa@example.com', 'Couturière', 60, ['photo_url']], array_values($r->json('data.updateMyProfile')));

        // Champ absent = inchangé ; ce qui relève du bureau n'est pas modifiable
        $this->assertSame('Loum', $this->awa->fresh()->last_name);
        $this->assertNotEmpty($this->gql('mutation { updateMyProfile(input: { member_category_id: 9 }) { id } }')->json('errors'));
        $this->assertSame('2020-01-01', $this->awa->fresh()->joined_at->toDateString());

        $log = MemberProfileChange::withoutGlobalScopes()->orderBy('field')->get(['field', 'before', 'after', 'actor_member_id']);
        $this->assertSame(['email', 'first_name', 'phone', 'profession'], $log->pluck('field')->all());
        $this->assertSame(['Awa', 'Aïssatou'], [$log[1]->before, $log[1]->after]);
        $this->assertSame([$this->awa->id], $log->pluck('actor_member_id')->unique()->values()->all());

        // Le bureau consulte le journal ; un membre ou un autre dahira, non
        $admin = $this->staff('admin');
        $changes = $this->asUser($admin, "{ memberProfileChanges(member_id: {$this->awa->id}) { field before after } }")->json('data.memberProfileChanges');
        $this->assertCount(4, $changes);
    }

    public function test_validation(): void
    {
        $update = fn (array $i) => $this->gql('mutation($i: MyProfileInput!) { updateMyProfile(input: $i) { id } }', ['i' => $i])->json('errors.0.extensions.validation') ?? $this->gql('mutation($i: MyProfileInput!) { updateMyProfile(input: $i) { id } }', ['i' => $i])->json('errors');

        $this->assertNotEmpty($update(['phone' => '12345']));
        $this->assertStringContainsString('autre membre', json_encode($update(['phone' => '0022177 111 22 33']), JSON_UNESCAPED_UNICODE));
        $this->assertNotEmpty($update(['email' => 'pas-un-email']));
        $this->assertNotEmpty($update(['first_name' => 'A']));
        $this->assertNull($this->awa->fresh()->phone);
        $this->assertSame(0, MemberProfileChange::withoutGlobalScopes()->count());

        // Vider un champ facultatif est permis
        $this->gql('mutation($i: MyProfileInput!) { updateMyProfile(input: $i) { id } }', ['i' => ['profession' => 'Tailleur']]);
        $this->gql('mutation($i: MyProfileInput!) { updateMyProfile(input: $i) { id } }', ['i' => ['profession' => '']]);
        $this->assertNull($this->awa->fresh()->profession);
    }

    public function test_member_uploads_his_photo_and_the_old_one_is_deleted(): void
    {
        Storage::fake('public');

        $first = $this->upload(UploadedFile::fake()->create('selfie.jpg', 200, 'image/jpeg'));
        $first->assertOk();
        $url = $first->json('url');
        $this->assertStringContainsString('/storage/uploads/members/', $url);
        Storage::disk('public')->assertExists('uploads/members/'.basename($url));
        $this->assertNotNull($this->awa->fresh()->photo_updated_at);

        $second = $this->upload(UploadedFile::fake()->create('nouvelle.png', 200, 'image/png'))->json('url');
        Storage::disk('public')->assertMissing('uploads/members/'.basename($url));
        Storage::disk('public')->assertExists('uploads/members/'.basename($second));
        $this->assertSame(40, $this->gql(self::ME)->json('data.memberMe.profile_completion'));
        $this->assertSame(2, MemberProfileChange::withoutGlobalScopes()->where('field', 'photo_url')->count());

        // Fichier refusé ; sans session : refusé
        $this->upload(UploadedFile::fake()->create('virus.exe', 10, 'application/octet-stream'))->assertStatus(422);
        $this->upload(UploadedFile::fake()->create('lourde.jpg', 5000, 'image/jpeg'))->assertStatus(422);
        Auth::forgetGuards();
        $this->postJson('/api/member/me/photo', ['file' => UploadedFile::fake()->create('x.jpg', 10, 'image/jpeg')])->assertStatus(401);
    }

    // ── helpers ──────────────────────────────────────────────────

    private function upload(UploadedFile $file): TestResponse
    {
        Auth::forgetGuards();
        app(TenantManager::class)->clear();
        $r = $this->withCredentials()->withUnencryptedCookie(MemberDeviceAuthenticator::COOKIE, $this->device)
            ->post('/api/member/me/photo', ['file' => $file], [MemberDeviceAuthenticator::PROFILE_HEADER => (string) $this->awa->id, 'Accept' => 'application/json']);
        $this->reset();

        return $r;
    }

    private function gql(string $query, array $variables = [], bool $asMember = true): TestResponse
    {
        Auth::forgetGuards();
        app(TenantManager::class)->clear();
        $request = $asMember ? $this->withCredentials()->withUnencryptedCookie(MemberDeviceAuthenticator::COOKIE, $this->device) : $this;
        $headers = $asMember ? [MemberDeviceAuthenticator::PROFILE_HEADER => (string) $this->awa->id] : [];
        $r = $request->postJson('/graphql', ['query' => $query, 'variables' => $variables], $headers);
        $this->reset();

        return $r;
    }

    private function asUser(User $user, string $query): TestResponse
    {
        Auth::forgetGuards();
        app(TenantManager::class)->clear();
        $token = $user->createToken('t')->plainTextToken;

        return $this->postJson('/graphql', ['query' => $query], ['Authorization' => "Bearer $token"]);
    }

    private function staff(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $u = User::factory()->create(['dahira_id' => $this->dahira->id]);
        $u->assignRole($role);

        return $u;
    }

    private function reset(): void
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->withCredentials = false;
    }
}
