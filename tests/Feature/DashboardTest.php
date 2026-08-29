<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dashboard_shows_counts_scoped_to_the_authenticated_user_not_global_totals(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        Customer::factory()->for($user)->count(2)->create(['status' => 'active']);
        Customer::factory()->for($otherUser)->count(5)->create(['status' => 'active']);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertViewHas('totalCustomers', 2);
        $response->assertViewHas('activeCustomers', 2);
    }
}
