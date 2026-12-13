<?php

namespace Tests\Feature;

use App\Models\Dahira;
use App\Models\House;
use App\Models\Member;
use App\Models\User;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Planification des tours sur une période (jusqu'à 1 an). */
class SchedulePeriodTest extends TestCase
{
    use RefreshDatabase;

    private Dahira $dahira;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        // Tour le vendredi (5)
        $this->dahira = Dahira::create(['name' => 'MJ', 'slug' => 'mj', 'is_active' => true, 'tour_day' => 5]);
        $this->admin = User::factory()->create(['dahira_id' => $this->dahira->id]);
        $this->admin->assignRole('admin');
    }

    public function test_without_usable_house_a_clear_error_is_returned(): void
    {
        // Une maison sans membre ne compte pas
        House::withoutGlobalScopes()->create(['dahira_id' => $this->dahira->id, 'address' => 'Vide']);

        $r = $this->schedule('2027-01-01', '2028-01-01');

        $this->assertStringContainsString('Aucune maison utilisable', $r->json('errors.0.message'));
        $this->assertSame(0, DB::table('rotations')->count());
    }

    public function test_one_year_on_the_dahira_tour_day_without_duplicates(): void
    {
        $this->houseWithMember('Maison A', 'Awa');
        $this->houseWithMember('Maison B', 'Modou');

        // 1er janvier 2027 (vendredi) → 1er janvier 2028 : 53 vendredis
        $r = $this->schedule('2027-01-01', '2028-01-01');
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));
        $this->assertSame(53, $r->json('data.schedulePeriodRotations.created_count'));
        $this->assertSame(0, $r->json('data.schedulePeriodRotations.skipped_count'));

        $days = DB::table('rotations')->pluck('scheduled_date')->map(fn ($d) => Carbon::parse($d)->dayOfWeek)->unique()->values()->all();
        $this->assertSame([5], $days);                           // tous des vendredis

        // Relancer : aucun doublon
        $r = $this->schedule('2027-01-01', '2028-01-01');
        $this->assertSame(0, $r->json('data.schedulePeriodRotations.created_count'));
        $this->assertSame(53, $r->json('data.schedulePeriodRotations.existing_count'));
        $this->assertSame(53, DB::table('rotations')->count());
    }

    public function test_invalid_periods_are_refused(): void
    {
        $this->houseWithMember('Maison A', 'Awa');

        $this->assertStringContainsString('après', $this->schedule('2027-02-01', '2027-01-01')->json('errors.0.message'));
        $this->assertStringContainsString('trop longue', $this->schedule('2027-01-01', '2028-12-31')->json('errors.0.message'));
        $this->assertSame(0, DB::table('rotations')->count());
    }

    // ── helpers ──────────────────────────────────────────────────

    private function houseWithMember(string $label, string $first): void
    {
        $house = House::withoutGlobalScopes()->create(['dahira_id' => $this->dahira->id, 'label' => $label, 'address' => $label]);
        Member::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'house_id' => $house->id,
            'first_name' => $first, 'last_name' => 'Test', 'is_active' => true,
        ]);
    }

    private function schedule(string $start, string $end): TestResponse
    {
        Auth::forgetGuards();
        app(TenantManager::class)->clear();

        return $this->postJson('/graphql', ['query' => "mutation { schedulePeriodRotations(dahira_id: {$this->dahira->id},
            start_date: \"$start\", end_date: \"$end\") { created_count skipped_count skipped_dates existing_count } }"],
            ['Authorization' => 'Bearer '.$this->admin->createToken('t')->plainTextToken]);
    }
}
