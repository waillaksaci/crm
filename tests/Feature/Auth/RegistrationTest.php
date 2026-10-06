<?php

namespace Tests\Feature\Auth;

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'Vx7mQra94Lts',
            'password_confirmation' => 'Vx7mQra94Lts',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_registering_creates_the_new_users_own_team(): void
    {
        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'Vx7mQra94Lts',
            'password_confirmation' => 'Vx7mQra94Lts',
        ]);

        $user = User::where('email', 'test@example.com')->firstOrFail();

        $this->assertSame("Test User's team", $user->team->name);
        $this->assertDatabaseCount('teams', 1);
    }

    public function test_a_team_id_in_the_request_is_ignored(): void
    {
        $existing = Team::factory()->create();

        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'Vx7mQra94Lts',
            'password_confirmation' => 'Vx7mQra94Lts',
            'team_id' => $existing->id,
        ]);

        $user = User::where('email', 'test@example.com')->firstOrFail();

        $this->assertNotSame($existing->id, $user->team_id);
        $this->assertSame(0, $existing->users()->count());
    }

    public function test_registering_alone_makes_the_user_the_owner_of_their_team(): void
    {
        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'Vx7mQra94Lts',
            'password_confirmation' => 'Vx7mQra94Lts',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertSame(TeamRole::Owner, User::where('email', 'test@example.com')->firstOrFail()->role);
    }

    public function test_a_role_in_the_request_is_ignored(): void
    {
        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'Vx7mQra94Lts',
            'password_confirmation' => 'Vx7mQra94Lts',
            'role' => 'member',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertSame(TeamRole::Owner, User::where('email', 'test@example.com')->firstOrFail()->role);
    }

    public function test_a_role_array_in_the_request_is_ignored(): void
    {
        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'Vx7mQra94Lts',
            'password_confirmation' => 'Vx7mQra94Lts',
            'role' => ['member'],
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertSame(TeamRole::Owner, User::where('email', 'test@example.com')->firstOrFail()->role);
    }

    public function test_a_failed_registration_leaves_no_team_and_fires_no_event(): void
    {
        Event::fake([Registered::class]);

        // Fails after the team has been created, inside the transaction.
        User::creating(fn () => throw new RuntimeException('database went away'));
        $this->withoutExceptionHandling();

        try {
            $this->post('/register', [
                'name' => 'Test User',
                'email' => 'test@example.com',
                'password' => 'Vx7mQra94Lts',
                'password_confirmation' => 'Vx7mQra94Lts',
            ]);
            $this->fail('the registration did not fail');
        } catch (RuntimeException $e) {
            $this->assertSame('database went away', $e->getMessage());
        }

        $this->assertDatabaseCount('teams', 0);
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
        Event::assertNotDispatched(Registered::class);
    }
}
