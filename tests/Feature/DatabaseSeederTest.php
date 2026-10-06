<?php

namespace Tests\Feature;

use App\Enums\TeamRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_user_is_an_owner(): void
    {
        $this->seed();

        $demo = User::query()->where('email', 'demo@crm.test')->sole();

        $this->assertSame(TeamRole::Owner, $demo->role);
    }

    public function test_the_demo_team_has_one_owner_and_it_is_the_demo_user(): void
    {
        $this->seed();

        $demo = User::query()->where('email', 'demo@crm.test')->sole();
        $owners = DB::table('users')
            ->where('team_id', $demo->team_id)
            ->where('role', 'owner')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->assertSame([$demo->id], $owners);
    }
}
