<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DealTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_cannot_attach_a_deal_to_another_users_customer(): void
    {
        $user = User::factory()->create();
        $otherCustomer = Customer::factory()->for(User::factory())->create();

        $response = $this->actingAs($user)->post(route('deals.store'), [
            'title' => 'Hijacked Deal',
            'customer_id' => $otherCustomer->id,
            'value' => 100,
            'stage' => 'prospecting',
        ]);

        $response->assertSessionHasErrors('customer_id');
        $this->assertDatabaseMissing('deals', ['title' => 'Hijacked Deal']);
    }

    public function test_a_won_deal_cannot_have_its_stage_changed(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->for($user)->create();
        $deal = Deal::factory()->for($customer)->for($user)->create(['stage' => 'won']);

        $response = $this->actingAs($user)->patch(route('deals.stage', $deal), [
            'stage' => 'negotiation',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseHas('deals', ['id' => $deal->id, 'stage' => 'won']);
    }

    public function test_the_pipeline_page_only_shows_the_authenticated_users_deals(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->for($user)->create();
        Deal::factory()->for($customer)->for($user)->create(['title' => 'My Deal', 'stage' => 'prospecting']);

        $otherCustomer = Customer::factory()->for(User::factory())->create();
        Deal::factory()->for($otherCustomer)->for($otherCustomer->user)->create(['title' => 'Their Deal']);

        $response = $this->actingAs($user)->get(route('deals.pipeline'));

        $response->assertOk();
        $response->assertSee('My Deal');
        $response->assertDontSee('Their Deal');
    }
}
