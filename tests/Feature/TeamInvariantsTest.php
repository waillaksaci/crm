<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * The rules that hold across rows are about teams. A deal's customer is on the
 * deal's team; an activity's author is on its subject's team and the activity
 * carries the subject's team. user_id on an activity is its author, and a
 * teammate may log on a record that is not theirs.
 */
class TeamInvariantsTest extends TestCase
{
    use RefreshDatabase;

    protected Team $team;

    protected User $me;

    protected User $teammate;

    protected User $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create();
        $this->me = User::factory()->for($this->team)->create();
        $this->teammate = User::factory()->for($this->team)->create();
        $this->outsider = User::factory()->create();
    }

    protected function customer(User $owner): Customer
    {
        return Customer::factory()->for($owner)->create();
    }

    protected function deal(User $owner, ?Customer $customer = null, array $attributes = []): Deal
    {
        return Deal::factory()->for($owner)->for($customer ?? $this->customer($owner))->create(array_merge(['stage' => 'proposal'], $attributes));
    }

    protected function dealPayload(Customer $customer, array $overrides = []): array
    {
        return array_merge(['title' => 'A deal', 'customer_id' => $customer->id, 'value' => 100, 'stage' => 'proposal'], $overrides);
    }

    // ---------------------------------------- a deal's customer: the model

    public function test_a_deal_cannot_be_created_for_another_teams_customer(): void
    {
        $theirs = $this->customer($this->outsider);

        $this->assertThrows(
            fn () => Deal::factory()->for($this->me)->for($theirs)->create(),
            LogicException::class,
        );
        $this->assertDatabaseCount('deals', 0);
    }

    public function test_a_deal_cannot_be_moved_to_another_teams_customer(): void
    {
        $deal = $this->deal($this->me);
        $theirs = $this->customer($this->outsider);
        $before = $deal->customer_id;

        $this->assertThrows(fn () => $deal->update(['customer_id' => $theirs->id]), LogicException::class);
        $this->assertSame($before, $deal->fresh()->customer_id);
    }

    public function test_a_deal_can_be_created_for_a_teammates_customer(): void
    {
        $teammates = $this->customer($this->teammate);

        // Through the factory, and through the relation the controller uses.
        $viaFactory = Deal::factory()->for($this->me)->for($teammates)->create();
        $viaRelation = $this->me->deals()->create([
            'title' => 'Through the relation', 'customer_id' => $teammates->id, 'value' => 1, 'stage' => 'proposal',
        ]);

        foreach ([$viaFactory, $viaRelation] as $deal) {
            $this->assertSame($this->me->id, $deal->user_id);
            $this->assertSame($teammates->id, $deal->customer_id);
            $this->assertSame($this->team->id, $deal->team_id);
        }
    }

    public function test_a_deal_can_be_moved_to_a_teammates_customer(): void
    {
        $deal = $this->deal($this->me);
        $teammates = $this->customer($this->teammate);

        $deal->update(['customer_id' => $teammates->id]);

        $this->assertSame($teammates->id, $deal->fresh()->customer_id);
    }

    public function test_a_team_id_set_on_a_new_deal_is_checked_against_the_customer_too(): void
    {
        // Seeders set it explicitly. Here it names another team than the
        // customer's, so the deal is refused whoever the owner is.
        $own = $this->customer($this->me);

        $this->assertThrows(
            fn () => Deal::factory()->for($this->me)->for($own)->create(['team_id' => $this->outsider->team_id]),
            LogicException::class,
        );
        $this->assertDatabaseCount('deals', 0);
    }

    // ------------------------------------------- a deal's owner: the model

    public function test_a_deal_cannot_be_handed_to_an_owner_on_another_team(): void
    {
        $deal = $this->deal($this->me);

        // user_id is not fillable, so it is set directly, as a seeder or a
        // service would.
        $this->assertThrows(function () use ($deal) {
            $deal->user_id = $this->outsider->id;
            $deal->save();
        }, LogicException::class);

        $fresh = $deal->fresh();
        $this->assertSame($this->me->id, $fresh->user_id);
        $this->assertSame($this->team->id, $fresh->team_id);
    }

    public function test_a_deal_can_be_handed_to_a_teammate(): void
    {
        $deal = $this->deal($this->me);

        $deal->user_id = $this->teammate->id;
        $deal->save();

        $fresh = $deal->fresh();
        $this->assertSame($this->teammate->id, $fresh->user_id);
        $this->assertSame($this->team->id, $fresh->team_id);
    }

    public function test_creating_a_deal_still_takes_the_owners_team(): void
    {
        $customer = $this->customer($this->me);

        $viaFactory = $this->deal($this->me, $customer);
        $this->actingAs($this->me)
            ->post(route('deals.store'), $this->dealPayload($customer))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('deals', 2);
        $this->assertSame($this->team->id, $viaFactory->team_id);
        $this->assertSame($this->team->id, Deal::query()->latest('id')->first()->team_id);
    }

    public function test_a_team_id_on_a_new_deal_that_is_not_the_owners_is_refused(): void
    {
        // The customer is on the outsider's team and so is the explicit
        // team_id, so the customer comparison alone would let it through.
        // Only the owner's team tells it apart.
        $theirs = $this->customer($this->outsider);

        $this->assertThrows(
            fn () => Deal::factory()->for($this->me)->for($theirs)->create(['team_id' => $this->outsider->team_id]),
            LogicException::class,
        );
        $this->assertDatabaseCount('deals', 0);
    }

    // ----------------------------------------- a deal's customer: the form

    public function test_the_form_accepts_a_teammates_customer_for_a_new_deal(): void
    {
        $teammates = $this->customer($this->teammate);

        $this->actingAs($this->me)
            ->post(route('deals.store'), $this->dealPayload($teammates))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('deals', [
            'title' => 'A deal', 'user_id' => $this->me->id, 'customer_id' => $teammates->id, 'team_id' => $this->team->id,
        ]);
    }

    public function test_the_form_refuses_another_teams_customer_for_a_new_deal(): void
    {
        $theirs = $this->customer($this->outsider);

        $this->actingAs($this->me)
            ->post(route('deals.store'), $this->dealPayload($theirs))
            ->assertSessionHasErrors('customer_id');

        $this->assertDatabaseCount('deals', 0);
    }

    public function test_the_form_moves_a_deal_to_a_teammates_customer_and_not_to_another_teams(): void
    {
        $deal = $this->deal($this->me);
        $teammates = $this->customer($this->teammate);
        $theirs = $this->customer($this->outsider);

        $this->actingAs($this->me)
            ->put(route('deals.update', $deal), $this->dealPayload($teammates, ['title' => 'Moved']))
            ->assertSessionHasNoErrors();
        $this->assertSame($teammates->id, $deal->fresh()->customer_id);

        $this->actingAs($this->me)
            ->put(route('deals.update', $deal), $this->dealPayload($theirs, ['title' => 'Moved again']))
            ->assertSessionHasErrors('customer_id');
        $this->assertSame($teammates->id, $deal->fresh()->customer_id);
    }

    public function test_the_deal_forms_offer_the_teams_customers_and_not_another_teams(): void
    {
        $deal = $this->deal($this->me);
        $this->customer($this->teammate)->update(['company_name' => 'Teammate Co']);
        $this->customer($this->outsider)->update(['company_name' => 'Outsider Co']);
        $this->actingAs($this->me);

        foreach ([route('deals.create'), route('deals.edit', $deal)] as $url) {
            $offered = $this->get($url)->assertOk()->viewData('customers')->pluck('company_name')->all();

            $this->assertContains('Teammate Co', $offered, $url);
            $this->assertNotContains('Outsider Co', $offered, $url);
        }
    }

    // ------------------------------------------------- an activity: the rule

    public function test_a_teammate_can_log_complete_and_delete_on_a_teammates_deal(): void
    {
        $deal = $this->deal($this->me);

        $this->actingAs($this->teammate)
            ->post(route('activities.store', ['type' => 'deals', 'id' => $deal->id]), [
                'type' => 'call', 'body' => 'Teammate call', 'due_at' => now()->addDay()->toDateTimeString(),
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('deals.show', $deal));

        $activity = Activity::where('body', 'Teammate call')->firstOrFail();
        $this->assertSame($this->teammate->id, $activity->user_id);

        // The deal's owner completes it; the author deletes it.
        $this->actingAs($this->me)->patch(route('activities.complete', $activity))->assertRedirect();
        $this->assertNotNull($activity->fresh()->completed_at);

        $this->actingAs($this->teammate)->delete(route('activities.destroy', $activity))->assertRedirect();
        $this->assertModelMissing($activity);
    }

    public function test_an_outsider_cannot_log_on_the_teams_records(): void
    {
        $deal = $this->deal($this->me);

        // Refused by the policy over HTTP...
        $this->actingAs($this->outsider)
            ->post(route('activities.store', ['type' => 'deals', 'id' => $deal->id]), ['type' => 'note', 'body' => 'Nope'])
            ->assertForbidden();
        $this->assertDatabaseCount('activities', 0);

        // ...and by the model for any other way in.
        $this->assertThrows(
            fn () => Activity::factory()->for($this->outsider)->for($deal, 'subject')->create(),
            LogicException::class,
        );
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_an_activity_cannot_be_repointed_at_another_teams_subject(): void
    {
        $lead = Lead::factory()->for($this->me)->create();
        $activity = Activity::factory()->for($this->me)->for($lead, 'subject')->create();
        $theirs = Lead::factory()->for($this->outsider)->create();

        $this->assertThrows(function () use ($activity, $theirs) {
            $activity->subject()->associate($theirs);
            $activity->save();
        }, LogicException::class);

        $this->assertSame($lead->id, $activity->fresh()->subject_id);
    }

    public function test_an_activity_can_be_repointed_within_the_team_and_keeps_the_teams_id(): void
    {
        $lead = Lead::factory()->for($this->me)->create();
        $teammates = Lead::factory()->for($this->teammate)->create();
        $activity = Activity::factory()->for($this->me)->for($lead, 'subject')->create();

        $activity->subject()->associate($teammates);
        $activity->save();

        $this->assertSame($teammates->id, $activity->fresh()->subject_id);
        $this->assertSame($teammates->team_id, $activity->fresh()->team_id);
    }

    public function test_an_activity_cannot_be_handed_to_an_author_outside_the_subjects_team(): void
    {
        $activity = Activity::factory()->for($this->me)->for($this->deal($this->me), 'subject')->create();

        $this->assertThrows(function () use ($activity) {
            $activity->user()->associate($this->outsider);
            $activity->save();
        }, LogicException::class);

        $this->assertSame($this->me->id, $activity->fresh()->user_id);
    }

    public function test_a_team_id_that_is_not_the_subjects_is_refused(): void
    {
        $deal = $this->deal($this->me);

        try {
            Activity::factory()->for($this->me)->for($deal, 'subject')->create(['team_id' => $this->outsider->team_id]);
            $this->fail('an activity was saved with another team than its subject');
        } catch (LogicException $e) {
            $this->assertStringContainsString('must carry the team of its subject', $e->getMessage());
        }

        $this->assertDatabaseCount('activities', 0);
    }

    // -------------------------------------- the activity's team after logging

    public function test_an_activity_keeps_its_subjects_team_when_a_teammate_logs_and_completes_it(): void
    {
        $subjects = [
            ['customers', $this->customer($this->me)],
            ['leads', Lead::factory()->for($this->me)->create()],
            ['deals', $this->deal($this->me)],
        ];

        foreach ($subjects as [$type, $subject]) {
            $this->actingAs($this->teammate)
                ->post(route('activities.store', ['type' => $type, 'id' => $subject->id]), [
                    'type' => 'note', 'body' => "Logged on {$type}", 'due_at' => now()->addDay()->toDateTimeString(),
                ])
                ->assertSessionHasNoErrors();

            $activity = Activity::where('body', "Logged on {$type}")->firstOrFail();
            $this->assertSame($subject->team_id, $activity->team_id, "{$type}: after logging");
            $this->assertSame($this->teammate->id, $activity->user_id, "{$type}: author");

            $this->actingAs($this->teammate)->patch(route('activities.complete', $activity));
            $this->assertSame($subject->team_id, $activity->fresh()->team_id, "{$type}: after completing");
        }
    }
}
