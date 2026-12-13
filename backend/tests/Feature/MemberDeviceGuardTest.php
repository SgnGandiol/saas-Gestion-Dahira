<?php

namespace Tests\Feature;

use App\Auth\MemberDeviceAuthenticator;
use App\Models\Dahira;
use App\Models\Member;
use App\Models\MemberDevice;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class MemberDeviceGuardTest extends TestCase
{
    use RefreshDatabase;

    private Dahira $dahiraA;
    private Dahira $dahiraB;
    private Member $awa;
    private Member $fallou;
    private Member $fatou;      // autre dahira
    private string $familyPhone;  // secret de l'appareil familial

    protected function setUp(): void
    {
        parent::setUp();

        $this->dahiraA = Dahira::create(['name' => 'Mafatihul Jinan', 'slug' => 'mafatihul-jinan', 'is_active' => true]);
        $this->dahiraB = Dahira::create(['name' => 'Autre Dahira',    'slug' => 'autre-dahira',    'is_active' => true]);

        $this->awa    = $this->member($this->dahiraA, 'Awa', 'Loum');
        $this->fallou = $this->member($this->dahiraA, 'Fallou', 'Loum');
        $this->fatou  = $this->member($this->dahiraB, 'Fatou', 'Ndiaye');

        // Téléphone familial : Awa et Fallou y sont rattachés
        $this->familyPhone = MemberDeviceAuthenticator::newSecret();
        $this->attach($this->awa, $this->familyPhone);
        $this->attach($this->fallou, $this->familyPhone);
    }

    public function test_authenticates_the_active_profile_of_the_device(): void
    {
        $user = $this->guardUser($this->familyPhone, $this->awa->id);

        $this->assertInstanceOf(Member::class, $user);
        $this->assertSame($this->awa->id, $user->id);
        $this->assertSame($this->dahiraA->id, app(TenantManager::class)->id());
    }

    public function test_switching_profile_on_the_same_device(): void
    {
        $user = $this->guardUser($this->familyPhone, $this->fallou->id);

        $this->assertSame($this->fallou->id, $user?->id);
    }

    public function test_rejects_request_without_cookie_or_profile(): void
    {
        $this->assertNull($this->guardUser(null, $this->awa->id));
        $this->assertNull($this->guardUser($this->familyPhone, null));
    }

    public function test_rejects_malformed_secret(): void
    {
        $this->assertNull($this->guardUser('pas-un-secret', $this->awa->id));
        $this->assertNull($this->guardUser(str_repeat('z', 64), $this->awa->id));
    }

    public function test_rejects_profile_not_attached_to_this_device(): void
    {
        // Fatou existe mais n'est pas sur le téléphone familial
        $this->assertNull($this->guardUser($this->familyPhone, $this->fatou->id));

        // Un autre appareil ne peut pas usurper le profil d'Awa
        $this->assertNull($this->guardUser(MemberDeviceAuthenticator::newSecret(), $this->awa->id));
    }

    public function test_rejects_revoked_device(): void
    {
        MemberDevice::withoutGlobalScopes()
            ->where('member_id', $this->awa->id)
            ->update(['revoked_at' => now()]);

        $this->assertNull($this->guardUser($this->familyPhone, $this->awa->id));
        // Le profil de Fallou sur le même appareil reste valide
        $this->assertNotNull($this->guardUser($this->familyPhone, $this->fallou->id));
    }

    public function test_rejects_inactive_or_deleted_member(): void
    {
        $this->awa->update(['is_active' => false]);
        $this->assertNull($this->guardUser($this->familyPhone, $this->awa->id));

        $this->fallou->delete(); // soft delete
        $this->assertNull($this->guardUser($this->familyPhone, $this->fallou->id));
    }

    public function test_rejects_inactive_dahira(): void
    {
        $this->dahiraA->update(['is_active' => false]);

        $this->assertNull($this->guardUser($this->familyPhone, $this->awa->id));
    }

    public function test_updates_last_used_at_at_most_hourly(): void
    {
        $this->guardUser($this->familyPhone, $this->awa->id);
        $first = $this->device($this->awa)->last_used_at;
        $this->assertNotNull($first);

        $this->travel(30)->minutes();
        $this->guardUser($this->familyPhone, $this->awa->id);
        $this->assertEquals($first, $this->device($this->awa)->last_used_at);

        $this->travel(31)->minutes();
        $this->guardUser($this->familyPhone, $this->awa->id);
        $this->assertTrue($this->device($this->awa)->last_used_at->gt($first));
    }

    public function test_profiles_of_device_lists_active_family_members(): void
    {
        $request = $this->request($this->familyPhone, null);
        $ids = app(MemberDeviceAuthenticator::class)->profilesOf($request)->pluck('member_id')->sort()->values()->all();

        $this->assertSame([$this->awa->id, $this->fallou->id], $ids);
    }

    public function test_member_queries_are_scoped_to_its_dahira(): void
    {
        $request = $this->request($this->familyPhone, $this->awa->id);
        $this->app->instance('request', $request);
        Auth::shouldUse('member');
        Auth::guard('member')->setRequest($request);

        $this->assertSame($this->awa->id, Auth::user()->id);

        // TenantScope ne doit pas appeler hasRole() sur un Member, et doit filtrer par dahira
        $names = Member::pluck('first_name')->sort()->values()->all();
        $this->assertSame(['Awa', 'Fallou'], $names);
    }

    public function test_device_cookie_does_not_authenticate_on_sanctum_guard(): void
    {
        $request = $this->request($this->familyPhone, $this->awa->id);
        Auth::guard('sanctum')->setRequest($request);

        $this->assertNull(Auth::guard('sanctum')->user());
    }

    // ── helpers ──────────────────────────────────────────────────

    private function member(Dahira $dahira, string $first, string $last): Member
    {
        return Member::withoutGlobalScopes()->create([
            'dahira_id'  => $dahira->id,
            'first_name' => $first,
            'last_name'  => $last,
            'gender'     => 'female',
            'is_active'  => true,
        ]);
    }

    private function attach(Member $member, string $secret): MemberDevice
    {
        return MemberDevice::withoutGlobalScopes()->create([
            'dahira_id'   => $member->dahira_id,
            'member_id'   => $member->id,
            'device_hash' => MemberDeviceAuthenticator::hash($secret),
        ]);
    }

    private function device(Member $member): MemberDevice
    {
        return MemberDevice::withoutGlobalScopes()->where('member_id', $member->id)->firstOrFail();
    }

    private function request(?string $secret, ?int $profileId): Request
    {
        $request = Request::create('/graphql', 'POST');
        if ($secret !== null) {
            $request->cookies->set(MemberDeviceAuthenticator::COOKIE, $secret);
        }
        if ($profileId !== null) {
            $request->headers->set(MemberDeviceAuthenticator::PROFILE_HEADER, (string) $profileId);
        }

        return $request;
    }

    /** Résout le guard `member` pour une requête neuve (RequestGuard met l'utilisateur en cache). */
    private function guardUser(?string $secret, ?int $profileId): ?Member
    {
        app(TenantManager::class)->clear();
        Auth::forgetGuards();

        return Auth::guard('member')->setRequest($this->request($secret, $profileId))->user();
    }
}
