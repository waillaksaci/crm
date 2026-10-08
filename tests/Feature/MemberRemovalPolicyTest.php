<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * UserPolicy::remove, which MemberRemovalService asks about the locked rows:
 * an owner may remove a teammate who is not an owner, and nobody else may
 * remove anyone.
 */
class MemberRemovalPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected User $me;

    protected User $teammate;

    protected User $secondOwner;

    protected User $memberB;

    protected function setUp(): void
    {
        parent::setUp();

        $teamA = Team::factory()->create();
        $this->owner = User::factory()->owner()->for($teamA)->create();
        $this->me = User::factory()->for($teamA)->create();
        $this->teammate = User::factory()->for($teamA)->create();

        $second = User::factory()->for($teamA)->create();
        DB::table('users')->where('id', $second->id)->update(['role' => 'owner']);
        $this->secondOwner = $second->fresh();

        $this->memberB = User::factory()->for(Team::factory())->create();
    }

    protected function allows(User $actor, User $target): bool
    {
        return Gate::forUser($actor)->allows('remove', $target);
    }

    public function test_an_owner_may_remove_only_a_member_of_their_own_team(): void
    {
        $this->assertFalse($this->allows($this->owner, $this->owner), 'owner removing themselves');
        $this->assertTrue($this->allows($this->owner, $this->me), 'owner removing a member');
        $this->assertFalse($this->allows($this->owner, $this->secondOwner), 'owner removing another owner');
        $this->assertFalse($this->allows($this->owner, $this->memberB), 'owner removing a member of another team');
    }

    public function test_a_member_may_remove_nobody(): void
    {
        $this->assertFalse($this->allows($this->me, $this->me), 'member removing themselves');
        $this->assertFalse($this->allows($this->me, $this->teammate), 'member removing another member');
        $this->assertFalse($this->allows($this->me, $this->owner), 'member removing the owner');
        $this->assertFalse($this->allows($this->me, $this->memberB), 'member removing a member of another team');
    }
}
