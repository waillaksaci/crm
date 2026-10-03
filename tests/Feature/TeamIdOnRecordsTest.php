<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Nothing here sets team_id: each record is created the way the application
 * creates it, and has to come out in the right team on its own.
 */
class TeamIdOnRecordsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_customer_created_through_the_form_gets_the_users_team(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('customers.store'), [
            'company_name' => 'Acme Ltd',
            'status' => 'active',
        ])->assertRedirect();

        $this->assertSame($user->team_id, Customer::where('company_name', 'Acme Ltd')->firstOrFail()->team_id);
    }

    public function test_a_lead_created_through_the_form_gets_the_users_team(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('leads.store'), [
            'name' => 'Pat Jones',
            'status' => 'new',
        ])->assertRedirect();

        $this->assertSame($user->team_id, Lead::where('name', 'Pat Jones')->firstOrFail()->team_id);
    }

    public function test_a_deal_created_through_the_form_gets_the_users_team(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->for($user)->create();

        $this->actingAs($user)->post(route('deals.store'), [
            'title' => 'Renewal',
            'customer_id' => $customer->id,
            'value' => 100,
            'stage' => 'prospecting',
        ])->assertRedirect();

        $this->assertSame($user->team_id, Deal::where('title', 'Renewal')->firstOrFail()->team_id);
    }

    public function test_an_activity_logged_through_the_form_gets_the_team_of_its_subject(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->for($user)->create();
        $lead = Lead::factory()->for($user)->create();
        $deal = Deal::factory()->for($user)->for($customer)->create();

        foreach ([['customers', $customer], ['leads', $lead], ['deals', $deal]] as [$type, $subject]) {
            $this->actingAs($user)->post(route('activities.store', ['type' => $type, 'id' => $subject->id]), [
                'type' => 'note',
                'body' => "Logged against {$type}",
            ])->assertRedirect();

            $activity = Activity::where('body', "Logged against {$type}")->firstOrFail();

            $this->assertSame($subject->team_id, $activity->team_id, "activity on {$type}");
            $this->assertSame($user->team_id, $activity->team_id, "activity on {$type}");
        }
    }

    public function test_records_created_through_factories_and_conversion_get_the_users_team(): void
    {
        $user = User::factory()->create();

        $customer = Customer::factory()->for($user)->create();
        $lead = Lead::factory()->for($user)->create(['status' => 'qualified']);
        $deal = Deal::factory()->for($user)->for($customer)->create();
        $activity = Activity::factory()->for($user)->for($deal, 'subject')->create();

        foreach ([$customer, $lead, $deal, $activity] as $record) {
            $this->assertSame($user->team_id, $record->team_id, $record::class);
        }

        // Conversion creates a customer and a deal from the lead's owner.
        $this->actingAs($user)->post(route('leads.convert', $lead), [
            'deal_title' => 'First deal',
            'deal_value' => 500,
        ])->assertRedirect();

        $this->assertSame($user->team_id, Customer::where('id', '!=', $customer->id)->firstOrFail()->team_id);
        $this->assertSame($user->team_id, Deal::where('title', 'First deal')->firstOrFail()->team_id);
    }

    public function test_two_users_records_land_in_their_own_teams(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $forAlice = Customer::factory()->for($alice)->create();
        $forBob = Customer::factory()->for($bob)->create();

        $this->assertNotSame($alice->team_id, $bob->team_id);
        $this->assertSame($alice->team_id, $forAlice->team_id);
        $this->assertSame($bob->team_id, $forBob->team_id);
    }

    public function test_an_explicit_team_id_is_left_alone(): void
    {
        $user = User::factory()->create();
        $elsewhere = Team::factory()->create();

        $customer = Customer::factory()->for($user)->create(['team_id' => $elsewhere->id]);

        $this->assertSame($elsewhere->id, $customer->team_id);
    }

    public function test_team_id_cannot_be_mass_assigned(): void
    {
        $team = Team::factory()->create();

        foreach ([Customer::class, Lead::class, Deal::class, Activity::class] as $model) {
            $record = (new $model)->fill(['team_id' => $team->id]);

            $this->assertNull($record->team_id, "{$model} accepted team_id from fill()");
        }
    }
}
