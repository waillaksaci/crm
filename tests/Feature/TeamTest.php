<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_factory_user_gets_a_team_of_their_own(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->assertNotNull($first->team_id);
        $this->assertNotNull($second->team_id);
        $this->assertNotSame($first->team_id, $second->team_id);
        $this->assertDatabaseCount('teams', 2);
    }

    public function test_a_user_can_be_placed_in_an_existing_team(): void
    {
        $team = Team::factory()->create();

        $user = User::factory()->for($team)->create();

        $this->assertTrue($user->team->is($team));
        $this->assertDatabaseCount('teams', 1);
    }

    public function test_a_team_lists_its_users(): void
    {
        $team = Team::factory()->create();
        $members = User::factory()->count(2)->for($team)->create();
        User::factory()->create();

        $this->assertEqualsCanonicalizing(
            $members->modelKeys(),
            $team->users()->pluck('id')->all(),
        );
    }

    public function test_team_id_cannot_be_mass_assigned(): void
    {
        $team = Team::factory()->create();

        $user = new User;
        $user->fill(['name' => 'Ada', 'team_id' => $team->id]);

        $this->assertNull($user->team_id);
    }

    public function test_a_users_team_name_is_cut_to_fit_its_column(): void
    {
        $name = Team::nameFor(str_repeat('a', 255));

        $this->assertLessThanOrEqual(255, strlen($name));
        $this->assertStringEndsWith("'s team", $name);
        $this->assertSame("Ada's team", Team::nameFor('Ada'));
    }
}
