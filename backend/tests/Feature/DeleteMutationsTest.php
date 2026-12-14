<?php

namespace Tests\Feature;

use App\Models\Dahira;
use App\Models\House;
use App\Models\Member;
use App\Models\MemberCategory;
use App\Models\MemberDevice;
use App\Models\Rotation;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Suppressions du bureau (@delete) : ciblées par id, sans effacer l'historique. */
class DeleteMutationsTest extends TestCase
{
    use RefreshDatabase;

    private Dahira $dahira;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dahira = Dahira::create(['name' => 'MJ', 'slug' => 'mj', 'is_active' => true]);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $this->admin = User::factory()->create(['dahira_id' => $this->dahira->id]);
        $this->admin->assignRole('admin');
    }

    public function test_delete_member_archives_only_that_member_and_cuts_access(): void
    {
        $a = $this->member('Awa');
        $b = $this->member('Binta');
        $a->forceFill(['user_id' => $this->admin->id])->save();
        MemberDevice::withoutGlobalScopes()->create(['dahira_id' => $this->dahira->id, 'member_id' => $a->id, 'device_hash' => str_repeat('a', 64), 'last_used_at' => now()]);

        $r = $this->gql("mutation { deleteMember(id: {$a->id}) { id } }");
        $this->assertNull($r->json('errors'), json_encode($r->json('errors')));

        $this->assertSoftDeleted('members', ['id' => $a->id]);
        $this->assertNotSoftDeleted('members', ['id' => $b->id]);
        $this->assertNull(Member::withoutGlobalScopes()->withTrashed()->find($a->id)->user_id);
        $this->assertNotNull(MemberDevice::withoutGlobalScopes()->where('member_id', $a->id)->value('revoked_at'));
    }

    public function test_house_with_tours_and_category_with_members_are_protected(): void
    {
        $cat = MemberCategory::withoutGlobalScopes()->create(['dahira_id' => $this->dahira->id, 'name' => 'XL', 'label' => 'XL', 'weekly_amount' => 400]);
        $empty = MemberCategory::withoutGlobalScopes()->create(['dahira_id' => $this->dahira->id, 'name' => 'S', 'label' => 'S', 'weekly_amount' => 50]);
        $this->member('Awa')->forceFill(['member_category_id' => $cat->id])->save();

        $this->assertStringContainsString('1 membre', json_encode($this->gql("mutation { deleteMemberCategory(id: {$cat->id}) { id } }")->json('errors'), JSON_UNESCAPED_UNICODE));
        $this->assertNull($this->gql("mutation { deleteMemberCategory(id: {$empty->id}) { id } }")->json('errors'));
        $this->assertDatabaseHas('member_categories', ['id' => $cat->id]);
        $this->assertDatabaseMissing('member_categories', ['id' => $empty->id]);

        $house = House::withoutGlobalScopes()->create(['dahira_id' => $this->dahira->id, 'address' => 'Thiès']);
        $free = House::withoutGlobalScopes()->create(['dahira_id' => $this->dahira->id, 'address' => 'Mbour']);
        Rotation::withoutGlobalScopes()->create(['dahira_id' => $this->dahira->id, 'house_id' => $house->id, 'scheduled_date' => '2026-12-20', 'status' => 'done']);

        $this->assertStringContainsString('tour', json_encode($this->gql("mutation { deleteHouse(id: {$house->id}) { id } }")->json('errors'), JSON_UNESCAPED_UNICODE));
        $this->assertNull($this->gql("mutation { deleteHouse(id: {$free->id}) { id } }")->json('errors'));
        $this->assertDatabaseHas('houses', ['id' => $house->id]);
        $this->assertDatabaseMissing('houses', ['id' => $free->id]);
    }

    private function member(string $first): Member
    {
        return Member::withoutGlobalScopes()->create([
            'dahira_id' => $this->dahira->id, 'first_name' => $first, 'last_name' => 'Fall', 'gender' => 'female', 'is_active' => true,
        ]);
    }

    private function gql(string $query): TestResponse
    {
        Auth::forgetGuards();
        app(TenantManager::class)->clear();
        $token = $this->admin->createToken('t')->plainTextToken;

        return $this->postJson('/graphql', ['query' => $query], ['Authorization' => "Bearer $token"]);
    }
}
