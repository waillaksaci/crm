<?php

namespace Tests\Feature;

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_is_cast_to_the_team_role_enum(): void
    {
        $user = User::factory()->create()->fresh();

        $this->assertInstanceOf(TeamRole::class, $user->role);
    }

    public function test_a_new_user_is_a_member_before_it_is_saved(): void
    {
        $this->assertSame(TeamRole::Member, (new User)->role);
    }

    public function test_a_user_saved_through_the_normal_path_is_a_member(): void
    {
        $user = new User(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'Vx7mQra94Lts']);
        $user->team()->associate(Team::factory()->create());
        $user->save();

        // On the instance without a refresh, and in the row itself.
        $this->assertSame(TeamRole::Member, $user->role);
        $this->assertSame('member', DB::table('users')->where('id', $user->id)->value('role'));
    }

    public function test_the_column_defaults_to_member_when_an_insert_leaves_role_out(): void
    {
        $id = DB::table('users')->insertGetId([
            'team_id' => Team::factory()->create()->id,
            'name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'x',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame('member', DB::table('users')->where('id', $id)->value('role'));
    }

    public function test_factory_users_are_members_by_default(): void
    {
        $this->assertSame(TeamRole::Member, User::factory()->create()->fresh()->role);
    }

    public function test_the_owner_state_makes_an_owner(): void
    {
        $this->assertSame(TeamRole::Owner, User::factory()->owner()->create()->fresh()->role);
    }

    public function test_role_cannot_be_mass_assigned(): void
    {
        $user = new User;
        $user->fill(['name' => 'Ada', 'role' => 'owner']);

        $this->assertSame(TeamRole::Member, $user->role);
    }

    public function test_a_role_sent_to_the_profile_update_is_ignored(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/profile', ['name' => 'Renamed', 'email' => $user->email, 'role' => 'owner'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertSame('Renamed', $user->fresh()->name);
        $this->assertSame('member', DB::table('users')->where('id', $user->id)->value('role'));
    }

    public function test_a_role_sent_with_a_new_invitation_is_ignored(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('team.invitations.store'), ['label' => 'x', 'role' => 'owner'])
            ->assertRedirect(route('team.invitations.index'));

        $this->assertSame('member', DB::table('users')->where('id', $user->id)->value('role'));
    }
}
