<?php

namespace Tests\Feature;

use App\Auth\MemberDeviceAuthenticator;
use App\Models\Contribution;
use App\Models\Dahira;
use App\Models\DahiraEvent;
use App\Models\Member;
use App\Models\MemberCategory;
use App\Models\MemberDevice;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Situation Ziar dans l'espace membre (mêmes règles que les statistiques du bureau). */
class MemberZiarTest extends TestCase
{
    use RefreshDatabase;

    private Dahira $dahira;
    private int $awa;

    private const Q = '{ myZiar { configured start_date ziar_date days_until_ziar weekly_amount weeks_total weeks_elapsed total_due due_to_date paid remaining late } }';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-13 09:00:00');

        // Tour le dimanche ; période du dimanche 1er novembre 2026 au dimanche 28 mars 2027
        $this->dahira = Dahira::create(['name' => 'MJ', 'slug' => 'mj', 'is_active' => true, 'tour_day' => 0]);
        $cat = MemberCategory::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'name' => 'XL', 'label' => 'XL', 'weekly_amount' => 400, 'sort_order' => 1,
        ])->id;
        $this->awa = Member::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'first_name' => 'Awa', 'last_name' => 'Test', 'is_active' => true, 'member_category_id' => $cat,
        ])->id;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_not_configured_until_the_office_sets_the_period(): void
    {
        $z = $this->ziar();
        $this->assertFalse($z['configured']);
        $this->assertEquals([0, 0, 0], [$z['total_due'], $z['paid'], $z['late']]);
    }

    public function test_due_paid_late_and_remaining(): void
    {
        $this->dahira->update(['ziar_start_date' => '2026-11-01', 'ziar_date' => '2027-03-28']);
        $event = DahiraEvent::withoutGlobalScopes()->create(['dahira_id' => $this->dahira->id, 'name' => 'Magal', 'type' => 'autre', 'color' => '#000000', 'status' => 'active']);

        $this->pay(1500, '2026-11-08', 'paid');
        $this->pay(500, '2026-12-06', 'partial');
        $this->pay(400, '2026-10-25', 'paid');                         // avant le démarrage : hors Ziar
        $this->pay(5000, '2026-12-06', 'paid', $event->id);            // cotisation d'événement : hors Ziar
        $cancelled = $this->pay(400, '2026-12-13', 'paid');
        $cancelled->update(['cancelled_at' => now()]);                // annulée : hors totaux

        $z = $this->ziar();
        $this->assertTrue($z['configured']);
        $this->assertSame([22, 7, 105], [$z['weeks_total'], $z['weeks_elapsed'], $z['days_until_ziar']]);
        // 22 × 400 = 8 800 à cotiser ; 7 × 400 = 2 800 dus à ce jour ; 2 000 versés
        $this->assertEquals([8800, 2800, 2000, 6800, 800], [$z['total_due'], $z['due_to_date'], $z['paid'], $z['remaining'], $z['late']]);
    }

    // ── helpers ──────────────────────────────────────────────────

    private function pay(float $amount, string $date, string $status, ?int $eventId = null): Contribution
    {
        return Contribution::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'member_id' => $this->awa, 'event_id' => $eventId,
            'type' => $eventId ? 'autre' : 'cotisation', 'amount' => $amount, 'paid_at' => $date,
            'period' => $eventId ? null : $date, 'status' => $status,
        ]);
    }

    private function ziar(): array
    {
        $secret = MemberDeviceAuthenticator::newSecret();
        MemberDevice::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'member_id' => $this->awa,
            'device_hash' => MemberDeviceAuthenticator::hash($secret), 'last_used_at' => now(),
        ]);
        Auth::forgetGuards();
        app(TenantManager::class)->clear();

        $r = $this->withCredentials()->withUnencryptedCookie(MemberDeviceAuthenticator::COOKIE, $secret)
            ->postJson('/graphql', ['query' => self::Q], [MemberDeviceAuthenticator::PROFILE_HEADER => (string) $this->awa]);
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));

        return $r->json('data.myZiar');
    }
}
