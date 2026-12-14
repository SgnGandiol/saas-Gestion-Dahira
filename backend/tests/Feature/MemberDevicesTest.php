<?php

namespace Tests\Feature;

use App\Auth\MemberDeviceAuthenticator;
use App\Models\Dahira;
use App\Models\Member;
use App\Models\MemberDevice;
use App\Services\MemberLoginService;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Mes appareils (espace membre) et déconnexion automatique après 90 jours d'inactivité. */
class MemberDevicesTest extends TestCase
{
    use RefreshDatabase;

    private const IPHONE  = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';
    private const WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36';

    private Member $awa;
    private Member $modou;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $dahira = Dahira::create(['name' => 'MJ', 'slug' => 'mj', 'is_active' => true]);
        $this->awa = Member::withoutGlobalScopes()->create(['dahira_id' => $dahira->id, 'first_name' => 'Awa', 'last_name' => 'Loum', 'gender' => 'female', 'is_active' => true]);
        $this->modou = Member::withoutGlobalScopes()->create(['dahira_id' => $dahira->id, 'first_name' => 'Modou', 'last_name' => 'Fall', 'gender' => 'male', 'is_active' => true]);
        $this->token = app(MemberLoginService::class)->issue($this->awa)['token'];
    }

    public function test_member_lists_and_revokes_his_devices(): void
    {
        $phone  = $this->connect(self::IPHONE);
        $laptop = $this->connect(self::WINDOWS);

        $list = $this->gql('{ myDevices { id label current } }', $laptop)->json('data.myDevices');
        $this->assertSame(['Ordinateur Windows · Chrome', 'iPhone · Safari'], array_column($list, 'label'));
        $this->assertSame([true, false], array_column($list, 'current'));

        // Depuis l'ordinateur, il déconnecte le téléphone (perdu)
        $phoneId = $list[1]['id'];
        $after = $this->gql("mutation { revokeMyDevice(id: $phoneId) { label } }", $laptop)->json('data.revokeMyDevice');
        $this->assertSame(['Ordinateur Windows · Chrome'], array_column($after, 'label'));
        $this->assertSame('Unauthenticated.', $this->gql('{ memberMe { id } }', $phone)->json('errors.0.message'));
        $this->assertSame('member', MemberDevice::withoutGlobalScopes()->find($phoneId)->revoked_reason);

        // Il ne peut pas toucher aux appareils d'un autre membre
        $other = MemberDevice::withoutGlobalScopes()->create([
            'dahira_id' => $this->modou->dahira_id, 'member_id' => $this->modou->id, 'device_hash' => str_repeat('a', 64), 'last_used_at' => now(),
        ]);
        $this->assertNotEmpty($this->gql("mutation { revokeMyDevice(id: {$other->id}) { id } }", $laptop)->json('errors'));
        $this->assertNull($other->fresh()->revoked_at);
    }

    public function test_device_unused_for_90_days_is_logged_out(): void
    {
        $old   = $this->connect(self::IPHONE);
        $this->travel(60)->days();
        $fresh = $this->connect(self::WINDOWS);
        $this->travel(31)->days();                             // iPhone : 91 jours ; ordinateur : 31 jours

        // Refusé immédiatement, même avant la tâche quotidienne
        $this->assertSame('Unauthenticated.', $this->gql('{ memberMe { id } }', $old)->json('errors.0.message'));
        $this->assertNull($this->gql('{ memberMe { id } }', $fresh)->json('errors'));
        $this->assertSame(['Ordinateur Windows · Chrome'], array_column($this->gql('{ myDevices { label } }', $fresh)->json('data.myDevices'), 'label'));

        $this->artisan('members:revoke-idle-devices')->expectsOutput('1 appareil(s) déconnecté(s).')->assertSuccessful();
        $this->assertSame(['idle'], MemberDevice::withoutGlobalScopes()->whereNotNull('revoked_at')->pluck('revoked_reason')->all());

        // Le lien permanent reconnecte l'appareil
        $again = $this->connect(self::IPHONE, $old);
        $this->assertNull($this->gql('{ memberMe { id } }', $again)->json('errors'));
    }

    public function test_device_labels(): void
    {
        $this->assertSame('Téléphone Android · Samsung Internet', MemberDevice::label('Mozilla/5.0 (Linux; Android 13; SM-A515F) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/23.0 Chrome/115.0 Mobile Safari/537.36'));
        $this->assertSame('Tablette Android · Chrome', MemberDevice::label('Mozilla/5.0 (Linux; Android 13; SM-X200) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36'));
        $this->assertSame('Mac · Safari', MemberDevice::label('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15'));
        $this->assertSame('Appareil', MemberDevice::label(null));
    }

    // ── helpers ──────────────────────────────────────────────────

    /** Ouvre le lien permanent depuis un navigateur ; renvoie le secret du cookie appareil. */
    private function connect(string $userAgent, ?string $existing = null): string
    {
        $r = $this->gql('mutation($t: String!) { consumeLoginLink(token: $t) { profile { member_id } } }', $existing, ['t' => $this->token], ['User-Agent' => $userAgent]);
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));

        return $r->getCookie(MemberDeviceAuthenticator::COOKIE, false)->getValue();
    }

    private function gql(string $query, ?string $secret = null, array $variables = [], array $headers = []): TestResponse
    {
        Auth::forgetGuards();
        app(TenantManager::class)->clear();

        $request = $secret ? $this->withCredentials()->withUnencryptedCookie(MemberDeviceAuthenticator::COOKIE, $secret) : $this;
        if ($secret) {
            $headers[MemberDeviceAuthenticator::PROFILE_HEADER] = (string) $this->awa->id;
        }
        $response = $request->postJson('/graphql', ['query' => $query, 'variables' => $variables], $headers);

        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->withCredentials = false;

        return $response;
    }
}
