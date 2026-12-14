<?php

namespace Tests\Feature;

use App\Auth\MemberDeviceAuthenticator;
use App\Models\Dahira;
use App\Models\Member;
use App\Models\MemberCategory;
use App\Models\MemberDevice;
use App\Models\MemberLoginLink;
use App\Services\MemberLoginService;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MemberLoginGraphQLTest extends TestCase
{
    use RefreshDatabase;

    private Dahira $dahira;
    private Member $awa;
    private Member $fallou;
    private Member $other;   // même dahira, autre foyer, autre téléphone
    private int $houseLoum;
    private int $houseOther;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dahira = Dahira::create(['name' => 'Mafatihul Jinan', 'slug' => 'mafatihul-jinan', 'is_active' => true]);

        $xl = MemberCategory::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'name' => 'XL', 'label' => 'Adulte', 'weekly_amount' => 400,
        ]);

        $this->houseLoum  = $this->house('Keur Loum');
        $this->houseOther = $this->house('Keur Sarr');

        $this->awa    = $this->member('Awa', 'Loum', $this->houseLoum, $xl->id);
        $this->fallou = $this->member('Fallou', 'Loum', $this->houseLoum, $xl->id);
        $this->other  = $this->member('Ndeye', 'Sarr', $this->houseOther, $xl->id);
    }

    // ── Liens et codes ───────────────────────────────────────────

    public function test_consuming_a_link_attaches_the_member_and_sets_an_httponly_cookie(): void
    {
        $issued = app(MemberLoginService::class)->issue($this->awa);

        $response = $this->gql('mutation($t: String!) { consumeLoginLink(token: $t) { profile { member_id full_name dahira_name } profiles { member_id } } }', ['t' => $issued['token']]);

        $response->assertJsonPath('data.consumeLoginLink.profile.member_id', (string) $this->awa->id);
        $response->assertJsonPath('data.consumeLoginLink.profile.full_name', 'Awa Loum');
        $response->assertJsonPath('data.consumeLoginLink.profile.dahira_name', 'Mafatihul Jinan');

        $cookie = $response->getCookie(MemberDeviceAuthenticator::COOKIE, false);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertTrue(MemberDeviceAuthenticator::isWellFormed($cookie->getValue()));
        $this->assertGreaterThan(now()->addDays(399)->timestamp, $cookie->getExpiresTime());

        $link = MemberLoginLink::withoutGlobalScopes()->find($issued['link']->id);
        $this->assertNull($link->used_at);                       // lien permanent : jamais consommé
        $this->assertSame(1, $link->uses_count);
        $this->assertSame('active', $this->awa->fresh()->account_status);
    }

    public function test_permanent_link_and_code_work_on_several_devices(): void
    {
        $issued = app(MemberLoginService::class)->issue($this->awa);
        $this->assertMatchesRegularExpression('/^['.MemberLoginService::CODE_ALPHABET.']{8}$/', $issued['code']);

        $phone  = $this->consume($issued['token']);
        $tablet = $this->consume($issued['token']);
        $laptop = $this->gql('mutation($c: String!) { redeemLoginCode(code: $c) { profile { member_id } } }',
            ['c' => strtolower(substr($issued['code'], 0, 4).'-'.substr($issued['code'], 4))]);   // minuscules + tiret tolérés
        $laptop->assertJsonPath('data.redeemLoginCode.profile.member_id', (string) $this->awa->id);

        $this->assertNotSame($phone, $tablet);
        $this->assertSame(3, MemberDevice::withoutGlobalScopes()->where('member_id', $this->awa->id)->whereNull('revoked_at')->count());
        $this->assertSame(3, MemberLoginLink::withoutGlobalScopes()->find($issued['link']->id)->uses_count);

        // Toujours valable un an plus tard
        $this->travel(365)->days();
        $this->assertNull($this->consumeRaw($issued['token'])->json('errors'));
    }

    public function test_regenerating_replaces_the_link_but_keeps_connected_devices(): void
    {
        $service = app(MemberLoginService::class);

        $old    = $service->issue($this->awa);
        $device = $this->consume($old['token']);
        $new    = $service->issue($this->awa);

        $this->assertNotEmpty($this->consumeRaw($old['token'])->json('errors'));
        $this->assertNotEmpty($this->gql('mutation($c: String!) { redeemLoginCode(code: $c) { profile { member_id } } }', ['c' => $old['code']])->json('errors'));
        $this->assertNull($this->consumeRaw($new['token'])->json('errors'));
        $this->assertNull($this->gql('{ memberMe { id } }', [], $device, $this->awa->id)->json('errors'));   // déjà connecté : reste connecté
    }

    public function test_link_and_code_are_stored_encrypted(): void
    {
        $issued = app(MemberLoginService::class)->issue($this->awa);
        $raw = DB::table('member_login_links')->where('id', $issued['link']->id)->first();

        $this->assertStringNotContainsString($issued['token'], (string) $raw->token_encrypted);
        $this->assertStringNotContainsString($issued['code'], (string) $raw->code_encrypted);
        $this->assertSame($issued['token'], app(MemberLoginService::class)->currentLink($this->awa->id)->token_encrypted);
    }

    public function test_legacy_seven_day_links_stay_single_use(): void
    {
        // Lien généré avant le passage aux liens permanents
        $token = bin2hex(random_bytes(24));
        MemberLoginLink::withoutGlobalScopes()->create([
            'dahira_id' => $this->awa->dahira_id, 'member_id' => $this->awa->id, 'kind' => 'link',
            'token_hash' => MemberLoginService::hash($token), 'code_hash' => MemberLoginService::hash('123456'),
            'expires_at' => now()->addDays(7),
        ]);

        $this->consume($token);
        $this->assertNotEmpty($this->consumeRaw($token)->json('errors'));
    }

    public function test_code_can_be_typed_with_spaces(): void
    {
        $issued = app(MemberLoginService::class)->issue($this->awa);
        $typed  = substr($issued['code'], 0, 4) . ' ' . substr($issued['code'], 4);

        $response = $this->gql('mutation($c: String!) { redeemLoginCode(code: $c) { profile { member_id } } }', ['c' => $typed]);

        $response->assertJsonPath('data.redeemLoginCode.profile.member_id', (string) $this->awa->id);
        $this->assertNotNull($response->getCookie(MemberDeviceAuthenticator::COOKIE, false));
    }

    public function test_family_phone_accumulates_profiles_on_one_device_cookie(): void
    {
        $secret = $this->consume(app(MemberLoginService::class)->issue($this->awa)['token']);

        // Deuxième lien ouvert sur le même téléphone : même cookie, deux profils
        $response = $this->gql(
            'mutation($t: String!) { consumeLoginLink(token: $t) { profiles { member_id } } }',
            ['t' => app(MemberLoginService::class)->issue($this->fallou)['token']],
            $secret
        );

        $this->assertSame($secret, $response->getCookie(MemberDeviceAuthenticator::COOKIE, false)->getValue());
        $this->assertEqualsCanonicalizing(
            [(string) $this->awa->id, (string) $this->fallou->id],
            array_column($response->json('data.consumeLoginLink.profiles'), 'member_id')
        );

        $profiles = $this->gql('{ deviceProfiles { member_id } }', [], $secret)->json('data.deviceProfiles');
        $this->assertCount(2, $profiles);
    }

    public function test_device_profiles_is_empty_without_cookie(): void
    {
        $this->gql('{ deviceProfiles { member_id } }')->assertJsonPath('data.deviceProfiles', []);
    }

    // ── Espace membre ────────────────────────────────────────────

    public function test_member_me_requires_device_cookie_and_profile_header(): void
    {
        $secret = $this->consume(app(MemberLoginService::class)->issue($this->awa)['token']);
        $query  = '{ memberMe { full_name category { label weekly_amount } house { label } dahira { name } } }';

        $ok = $this->gql($query, [], $secret, $this->awa->id);
        $ok->assertJsonPath('data.memberMe.full_name', 'Awa Loum');
        $ok->assertJsonPath('data.memberMe.category.weekly_amount', 400);
        $ok->assertJsonPath('data.memberMe.house.label', 'Keur Loum');

        $this->assertNotEmpty($this->gql($query, [], $secret)->json('errors'));                    // sans en-tête
        $this->assertNotEmpty($this->gql($query, [], null, $this->awa->id)->json('errors'));        // sans cookie
        $this->assertNotEmpty($this->gql($query, [], $secret, $this->other->id)->json('errors'));   // profil étranger
    }

    public function test_member_session_cannot_reach_admin_fields(): void
    {
        $secret = $this->consume(app(MemberLoginService::class)->issue($this->awa)['token']);

        $response = $this->gql(
            'query($d: ID!) { members(dahira_id: $d, first: 50) { data { phone } } }',
            ['d' => $this->dahira->id],
            $secret,
            $this->awa->id
        );

        $this->assertSame('Unauthenticated.', $response->json('errors.0.message'));
    }

    public function test_my_tours_lists_only_tours_concerning_the_member(): void
    {
        $atHome    = $this->rotation($this->houseLoum, now()->addWeek());
        $assigned  = $this->rotation($this->houseOther, now()->addWeeks(2));
        $notMine   = $this->rotation($this->houseOther, now()->addWeeks(3));
        $pastHome  = $this->rotation($this->houseLoum, now()->subWeek());
        DB::table('assignments')->insert([
            'dahira_id' => $this->dahira->id, 'rotation_id' => $assigned, 'member_id' => $this->awa->id,
            'task' => 'accueil', 'completed' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $secret = $this->consume(app(MemberLoginService::class)->issue($this->awa)['token']);

        $upcoming = $this->gql('{ myTours { id is_my_house my_tasks house { label } } }', [], $secret, $this->awa->id)
            ->json('data.myTours');
        $this->assertSame([(string) $atHome, (string) $assigned], array_column($upcoming, 'id'));
        $this->assertTrue($upcoming[0]['is_my_house']);
        $this->assertSame(['accueil'], $upcoming[1]['my_tasks']);

        $past = $this->gql('{ myTours(upcoming: false) { id } }', [], $secret, $this->awa->id)->json('data.myTours');
        $this->assertSame([(string) $pastHome], array_column($past, 'id'));
        $this->assertNotContains((string) $notMine, array_column($past, 'id'));
    }

    public function test_my_contributions_are_limited_to_the_member_and_year(): void
    {
        $year = now()->year;
        $this->contribution($this->awa, 400, "{$year}-01-10", 'paid');
        $this->contribution($this->awa, 200, "{$year}-02-10", 'partial');
        $this->contribution($this->awa, 400, "{$year}-03-10", 'pending');
        $this->contribution($this->awa, 400, ($year - 1) . '-12-10', 'paid');
        $this->contribution($this->fallou, 999, "{$year}-01-10", 'paid');

        $secret = $this->consume(app(MemberLoginService::class)->issue($this->awa)['token']);
        $data = $this->gql('{ myContributions { year weekly_amount total_paid items { amount } } }', [], $secret, $this->awa->id)
            ->json('data.myContributions');

        $this->assertSame($year, $data['year']);
        $this->assertEquals(400, $data['weekly_amount']);
        $this->assertEquals(600, $data['total_paid']);
        $this->assertCount(3, $data['items']);
    }

    public function test_removing_a_profile_logs_it_out_of_this_device_only(): void
    {
        $secret = $this->consume(app(MemberLoginService::class)->issue($this->awa)['token']);
        $this->gql('mutation($t: String!) { consumeLoginLink(token: $t) { profile { member_id } } }',
            ['t' => app(MemberLoginService::class)->issue($this->fallou)['token']], $secret);

        $left = $this->gql('mutation($m: ID!) { removeDeviceProfile(member_id: $m) { member_id } }',
            ['m' => $this->awa->id], $secret)->json('data.removeDeviceProfile');

        $this->assertSame([(string) $this->fallou->id], array_column($left, 'member_id'));
        $this->assertNotEmpty($this->gql('{ memberMe { id } }', [], $secret, $this->awa->id)->json('errors'));
        $this->assertNull($this->gql('{ memberMe { id } }', [], $secret, $this->fallou->id)->json('errors'));
    }

    public function test_code_guessing_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->gql('mutation { redeemLoginCode(code: "000000") { profile { member_id } } }');
        }

        $blocked = $this->gql('mutation { redeemLoginCode(code: "000000") { profile { member_id } } }');
        $this->assertStringContainsStringIgnoringCase('rate limit', (string) $blocked->json('errors.0.message'));
    }

    public function test_transfer_code_connects_the_installed_app_then_expires(): void
    {
        // Connecté dans le navigateur (Safari)
        $browser = $this->consume(app(MemberLoginService::class)->issue($this->awa)['token']);

        $code = $this->gql('mutation { issueTransferCode { code expires_at } }', [], $browser, $this->awa->id)
            ->json('data.issueTransferCode.code');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        // L'application installée (autre stockage) saisit le code
        $app = $this->gql('mutation($c: String!) { redeemLoginCode(code: $c) { profile { member_id } } }', ['c' => $code]);
        $app->assertJsonPath('data.redeemLoginCode.profile.member_id', (string) $this->awa->id);
        $this->assertNotSame($browser, $app->getCookie(MemberDeviceAuthenticator::COOKIE, false)->getValue());

        // Usage unique
        $this->assertNotEmpty($this->gql('mutation($c: String!) { redeemLoginCode(code: $c) { profile { member_id } } }', ['c' => $code])->json('errors'));

        // Le lien permanent n'est pas touché par les codes de transfert
        $this->assertNotNull(app(MemberLoginService::class)->currentLink($this->awa->id));

        // Un code de transfert non utilisé expire après 15 minutes
        $late = $this->gql('mutation { issueTransferCode { code } }', [], $browser, $this->awa->id)
            ->json('data.issueTransferCode.code');
        $this->travel(MemberLoginService::TRANSFER_TTL_MINUTES + 1)->minutes();
        $this->assertNotEmpty($this->gql('mutation($c: String!) { redeemLoginCode(code: $c) { profile { member_id } } }', ['c' => $late])->json('errors'));
    }

    public function test_transfer_code_requires_a_member_session(): void
    {
        $this->assertSame('Unauthenticated.', $this->gql('mutation { issueTransferCode { code } }')->json('errors.0.message'));
    }

    // ── helpers ──────────────────────────────────────────────────

    private function gql(string $query, array $variables = [], ?string $deviceSecret = null, ?int $profileId = null): TestResponse
    {
        $request = $this;
        if ($deviceSecret !== null) {
            $request = $request->withCredentials()->withUnencryptedCookie(MemberDeviceAuthenticator::COOKIE, $deviceSecret);
        }
        $headers = $profileId !== null ? [MemberDeviceAuthenticator::PROFILE_HEADER => (string) $profileId] : [];

        // En HTTP réel chaque requête est un processus neuf ; en test l'application est
        // partagée : on oublie l'utilisateur mis en cache par les guards et le tenant.
        Auth::forgetGuards();
        app(TenantManager::class)->clear();

        $response = $request->postJson('/graphql', ['query' => $query, 'variables' => $variables], $headers);

        // Chaque appel repart d'un état client vierge
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->withCredentials = false;

        return $response;
    }

    private function consumeRaw(string $token): TestResponse
    {
        return $this->gql('mutation($t: String!) { consumeLoginLink(token: $t) { profile { member_id } } }', ['t' => $token]);
    }

    /** Consomme un lien sur un appareil neuf et renvoie le secret du cookie posé. */
    private function consume(string $token): string
    {
        return $this->consumeRaw($token)->getCookie(MemberDeviceAuthenticator::COOKIE, false)->getValue();
    }

    private function house(string $label): int
    {
        return DB::table('houses')->insertGetId([
            'dahira_id' => $this->dahira->id, 'label' => $label, 'address' => $label . ', Thiès',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function member(string $first, string $last, int $houseId, int $categoryId): Member
    {
        return Member::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'house_id' => $houseId, 'member_category_id' => $categoryId,
            'first_name' => $first, 'last_name' => $last, 'gender' => 'female', 'is_active' => true,
        ]);
    }

    private function rotation(int $houseId, $date): int
    {
        return DB::table('rotations')->insertGetId([
            'dahira_id' => $this->dahira->id, 'house_id' => $houseId, 'scheduled_date' => $date->toDateString(),
            'status' => 'planned', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function contribution(Member $member, float $amount, string $paidAt, string $status): void
    {
        DB::table('contributions')->insert([
            'dahira_id' => $this->dahira->id, 'member_id' => $member->id, 'type' => 'cotisation',
            'amount' => $amount, 'paid_at' => $paidAt, 'status' => $status,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
