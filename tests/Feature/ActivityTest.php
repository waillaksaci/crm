<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class ActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_model_refuses_an_activity_on_another_users_subject(): void
    {
        $user = User::factory()->create();
        $otherCustomer = Customer::factory()->for(User::factory())->create();

        // Straight through the model, with no policy check in front of it.
        try {
            Activity::factory()->for($user)->for($otherCustomer, 'subject')->create();
            $this->fail('an activity was saved against another user\'s customer');
        } catch (LogicException) {
            $this->assertDatabaseCount('activities', 0);
        }
    }

    public function test_the_model_refuses_repointing_an_activity_at_another_users_subject(): void
    {
        $user = User::factory()->create();
        $lead = Lead::factory()->for($user)->create();
        $activity = Activity::factory()->for($user)->for($lead, 'subject')->create();
        $otherLead = Lead::factory()->for(User::factory())->create();

        try {
            $activity->subject()->associate($otherLead);
            $activity->save();
            $this->fail('an activity was moved to another user\'s lead');
        } catch (LogicException) {
            $this->assertDatabaseHas('activities', ['id' => $activity->id, 'subject_id' => $lead->id]);
        }
    }

    public function test_an_activity_can_be_added_to_a_customer(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->for($user)->create();

        $response = $this->actingAs($user)->post(route('activities.store', [
            'type' => 'customers',
            'id' => $customer->id,
        ]), [
            'type' => ActivityType::Call->value,
            'body' => 'Talked through the renewal.',
        ]);

        $response->assertRedirect(route('customers.show', $customer));
        $this->assertDatabaseHas('activities', [
            'subject_type' => 'customers',
            'subject_id' => $customer->id,
            'user_id' => $user->id,
            'type' => 'call',
            'body' => 'Talked through the renewal.',
        ]);
    }

    public function test_an_activity_can_be_added_to_a_lead(): void
    {
        $user = User::factory()->create();
        $lead = Lead::factory()->for($user)->create();

        $response = $this->actingAs($user)->post(route('activities.store', [
            'type' => 'leads',
            'id' => $lead->id,
        ]), [
            'type' => ActivityType::Email->value,
            'body' => 'Sent the intro deck.',
        ]);

        $response->assertRedirect(route('leads.show', $lead));
        $this->assertDatabaseHas('activities', [
            'subject_type' => 'leads',
            'subject_id' => $lead->id,
            'user_id' => $user->id,
            'type' => 'email',
        ]);
    }

    public function test_an_activity_can_be_added_to_a_deal(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->for($user)->create();
        $deal = Deal::factory()->for($user)->for($customer)->create();

        $response = $this->actingAs($user)->post(route('activities.store', [
            'type' => 'deals',
            'id' => $deal->id,
        ]), [
            'type' => ActivityType::Meeting->value,
            'body' => 'Demo with their ops team.',
            'due_at' => now()->addWeek()->toDateString(),
        ]);

        $response->assertRedirect(route('deals.show', $deal));
        $this->assertDatabaseHas('activities', [
            'subject_type' => 'deals',
            'subject_id' => $deal->id,
            'user_id' => $user->id,
            'type' => 'meeting',
        ]);
    }

    public function test_a_user_cannot_add_an_activity_to_another_users_record(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $customer = Customer::factory()->for($owner)->create();

        $response = $this->actingAs($intruder)->post(route('activities.store', [
            'type' => 'customers',
            'id' => $customer->id,
        ]), [
            'type' => ActivityType::Note->value,
            'body' => 'Should never be written.',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_completing_a_follow_up_sets_completed_at(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->for($user)->create();

        $activity = Activity::factory()
            ->for($user)
            ->for($customer, 'subject')
            ->upcoming()
            ->create();

        $this->assertNull($activity->completed_at);

        $response = $this->actingAs($user)
            ->patch(route('activities.complete', $activity));

        $response->assertRedirect(route('customers.show', $customer));
        $this->assertNotNull($activity->refresh()->completed_at);
    }

    public function test_a_user_cannot_complete_another_users_follow_up(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $customer = Customer::factory()->for($owner)->create();

        $activity = Activity::factory()
            ->for($owner)
            ->for($customer, 'subject')
            ->upcoming()
            ->create();

        $this->actingAs($intruder)
            ->patch(route('activities.complete', $activity))
            ->assertForbidden();

        $this->assertNull($activity->refresh()->completed_at);
    }

    public function test_pending_and_overdue_scopes_select_the_right_follow_ups(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->for($user)->create();

        $base = Activity::factory()->for($user)->for($customer, 'subject');

        $upcoming = $base->upcoming()->create();
        $overdue = $base->overdue()->create();
        $done = $base->overdue()->create(['completed_at' => now()]);
        $plain = $base->create();

        $pendingIds = Activity::pending()->pluck('id');
        $overdueIds = Activity::overdue()->pluck('id');

        $this->assertEqualsCanonicalizing([$upcoming->id], $pendingIds->all());
        $this->assertEqualsCanonicalizing([$overdue->id], $overdueIds->all());
        $this->assertNotContains($done->id, $overdueIds->all());
        $this->assertNotContains($plain->id, $pendingIds->all());
    }

    public function test_deleting_a_customer_deletes_its_activities(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->for($user)->create();
        $other = Customer::factory()->for($user)->create();

        Activity::factory()->count(3)->for($user)->for($customer, 'subject')->create();
        $survivor = Activity::factory()->for($user)->for($other, 'subject')->create();

        $this->assertDatabaseCount('activities', 4);

        $customer->delete();

        $this->assertDatabaseCount('activities', 1);
        $this->assertDatabaseHas('activities', ['id' => $survivor->id]);
    }

    public function test_deleting_a_customer_deletes_the_activities_of_its_deals(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->for($user)->create();
        $deal = Deal::factory()->for($user)->for($customer)->create();

        Activity::factory()->count(2)->for($user)->for($deal, 'subject')->create();

        // deals.customer_id cascades in the database, below Eloquent, so the
        // deal's own observer never fires for this path.
        $customer->delete();

        $this->assertDatabaseCount('deals', 0);
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_deleting_a_deal_deletes_its_activities(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->for($user)->create();
        $deal = Deal::factory()->for($user)->for($customer)->create();

        Activity::factory()->count(2)->for($user)->for($deal, 'subject')->create();
        $survivor = Activity::factory()->for($user)->for($customer, 'subject')->create();

        $deal->delete();

        $this->assertDatabaseCount('activities', 1);
        $this->assertDatabaseHas('activities', ['id' => $survivor->id]);
    }

    public function test_deleting_a_lead_deletes_its_activities(): void
    {
        $user = User::factory()->create();
        $lead = Lead::factory()->for($user)->create();

        Activity::factory()->count(2)->for($user)->for($lead, 'subject')->create();

        $lead->delete();

        $this->assertDatabaseCount('activities', 0);
    }
}
