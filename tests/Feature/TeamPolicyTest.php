<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The policies compare teams: a record's owner and any teammate may act on it,
 * a user on another team may not. Every record here belongs to $owner; the
 * teammate is a different user on the same team, so a pass cannot be down to
 * user_id.
 */
class TeamPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected User $teammate;

    protected User $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        $team = Team::factory()->create();
        $this->owner = User::factory()->for($team)->create();
        $this->teammate = User::factory()->for($team)->create();
        $this->outsider = User::factory()->create();

        $this->assertNotSame($this->owner->id, $this->teammate->id);
        $this->assertSame($this->owner->team_id, $this->teammate->team_id);
        $this->assertNotSame($this->owner->team_id, $this->outsider->team_id);
    }

    // ----------------------------------------------------------- fresh records

    protected function customer(): Customer
    {
        return Customer::factory()->for($this->owner)->create();
    }

    protected function lead(array $attributes = []): Lead
    {
        return Lead::factory()->for($this->owner)->create(array_merge(['status' => 'new'], $attributes));
    }

    protected function deal(array $attributes = []): Deal
    {
        return Deal::factory()
            ->for($this->owner)
            ->for(Customer::factory()->for($this->owner))
            ->create(array_merge(['stage' => 'proposal'], $attributes));
    }

    protected function contact(): Contact
    {
        return Contact::factory()->for($this->customer())->create();
    }

    protected function activity(): Activity
    {
        return Activity::factory()->for($this->owner)->for($this->deal(), 'subject')->create(['due_at' => now()->addDay(), 'completed_at' => null]);
    }

    /** Whether $user is allowed $ability on the arguments, through the gate the application uses. */
    protected function allowed(User $user, string $ability, mixed $arguments): bool
    {
        return Gate::forUser($user)->allows($ability, $arguments);
    }

    /**
     * The owner and a teammate are allowed; a user on another team is not.
     *
     * @param  array<int, string>  $abilities
     */
    protected function assertTeamAbilities(array $abilities, mixed $arguments, string $label): void
    {
        foreach ($abilities as $ability) {
            $this->assertTrue($this->allowed($this->owner, $ability, $arguments), "{$label}: the owner should be allowed {$ability}");
            $this->assertTrue($this->allowed($this->teammate, $ability, $arguments), "{$label}: a teammate should be allowed {$ability}");
            $this->assertFalse($this->allowed($this->outsider, $ability, $arguments), "{$label}: another team should not be allowed {$ability}");
        }
    }

    // ------------------------------------------------------- every ability

    public function test_customer_abilities_follow_the_team(): void
    {
        $this->assertTeamAbilities(['view', 'update', 'delete'], $this->customer(), 'customer');
    }

    public function test_lead_abilities_follow_the_team(): void
    {
        $this->assertTeamAbilities(['view', 'update', 'delete', 'convert'], $this->lead(), 'lead');
    }

    public function test_deal_abilities_follow_the_team(): void
    {
        $this->assertTeamAbilities(['view', 'update', 'delete', 'changeStage'], $this->deal(), 'deal');
    }

    public function test_contact_abilities_follow_the_team_through_the_customer(): void
    {
        $contact = $this->contact();

        $this->assertTeamAbilities(['view', 'update', 'delete'], $contact, 'contact');
        $this->assertTeamAbilities(['create'], [Contact::class, $contact->customer], 'contact on a customer');
    }

    public function test_activity_abilities_follow_the_team(): void
    {
        $activity = $this->activity();

        $this->assertTeamAbilities(['view', 'update', 'complete', 'delete'], $activity, 'activity');
    }

    public function test_an_activity_can_be_logged_against_any_subject_of_the_team_and_none_of_another(): void
    {
        foreach ([$this->customer(), $this->lead(), $this->deal()] as $subject) {
            $this->assertTeamAbilities(['create'], [Activity::class, $subject], class_basename($subject));
        }
    }

    public function test_the_rules_that_are_not_about_ownership_are_unchanged(): void
    {
        foreach ([$this->owner, $this->teammate, $this->outsider] as $user) {
            // Open to every signed-in user.
            foreach ([Customer::class, Lead::class, Deal::class] as $model) {
                $this->assertTrue($this->allowed($user, 'viewAny', $model), "{$model} viewAny");
                $this->assertTrue($this->allowed($user, 'create', $model), "{$model} create");
            }

            // Never allowed to anybody.
            foreach ([Contact::class, Activity::class] as $model) {
                $this->assertFalse($this->allowed($user, 'viewAny', $model), "{$model} viewAny");
            }
            foreach ([$this->customer(), $this->lead(), $this->deal(), $this->contact()] as $record) {
                $this->assertFalse($this->allowed($user, 'restore', $record), class_basename($record).' restore');
                $this->assertFalse($this->allowed($user, 'forceDelete', $record), class_basename($record).' forceDelete');
            }
        }
    }

    public function test_a_converted_lead_stays_read_only_for_the_whole_team(): void
    {
        $converted = $this->lead(['status' => 'converted']);

        foreach (['update', 'delete', 'convert'] as $ability) {
            $this->assertFalse($this->allowed($this->owner, $ability, $converted), "owner {$ability}");
            $this->assertFalse($this->allowed($this->teammate, $ability, $converted), "teammate {$ability}");
        }

        // Reading it is still a team matter.
        $this->assertTeamAbilities(['view'], $converted, 'converted lead');
    }

    public function test_a_won_or_lost_deal_still_refuses_a_stage_change_for_the_whole_team(): void
    {
        foreach (['won', 'lost'] as $stage) {
            $closed = $this->deal(['stage' => $stage]);

            $this->assertFalse($this->allowed($this->owner, 'changeStage', $closed), "owner, {$stage}");
            $this->assertFalse($this->allowed($this->teammate, 'changeStage', $closed), "teammate, {$stage}");

            // Everything else about a closed deal is unchanged.
            $this->assertTeamAbilities(['view', 'update', 'delete'], $closed, "{$stage} deal");
        }
    }

    // ------------------------------------------------- the same, over HTTP

    /**
     * Build fresh records owned by $owner and make the request as $actor.
     * Fresh each time, because several of these delete what they act on.
     */
    protected function attempt(string $key, User $actor): TestResponse
    {
        $this->actingAs($actor);

        return match ($key) {
            'customer.show' => $this->get(route('customers.show', $this->customer())),
            'customer.edit' => $this->get(route('customers.edit', $this->customer())),
            'customer.update' => $this->put(route('customers.update', $this->customer()), ['company_name' => 'Renamed Ltd', 'status' => 'active']),
            'customer.destroy' => $this->delete(route('customers.destroy', $this->customer())),

            'lead.show' => $this->get(route('leads.show', $this->lead())),
            'lead.edit' => $this->get(route('leads.edit', $this->lead())),
            'lead.update' => $this->put(route('leads.update', $this->lead()), ['name' => 'Renamed Lead', 'status' => 'contacted']),
            'lead.destroy' => $this->delete(route('leads.destroy', $this->lead())),
            'lead.convert' => $this->post(route('leads.convert', $this->lead()), []),

            'deal.show' => $this->get(route('deals.show', $this->deal())),
            'deal.edit' => $this->get(route('deals.edit', $this->deal())),
            'deal.destroy' => $this->delete(route('deals.destroy', $this->deal())),
            'deal.stage' => $this->patch(route('deals.stage', $this->deal()), ['stage' => 'negotiation']),
            'deal.meeting-notes.review' => $this->post(route('deals.meeting-notes.review', $this->deal()), ['notes' => 'Spoke to their CTO.']),

            'contact.create' => $this->get(route('contacts.create', $this->customer())),
            'contact.store' => $this->post(route('contacts.store', $this->customer()), ['first_name' => 'New', 'last_name' => 'Contact']),
            'contact.edit' => $this->get(route('contacts.edit', $this->contact())),
            'contact.update' => $this->put(route('contacts.update', $this->contact()), ['first_name' => 'Renamed', 'last_name' => 'Contact']),
            'contact.destroy' => $this->delete(route('contacts.destroy', $this->contact())),

            'activity.complete' => $this->patch(route('activities.complete', $this->activity())),
            'activity.destroy' => $this->delete(route('activities.destroy', $this->activity())),
        };
    }

    /** @return array<string, array{string}> */
    public static function routedAbilities(): array
    {
        return array_combine(
            $keys = [
                'customer.show', 'customer.edit', 'customer.update', 'customer.destroy',
                'lead.show', 'lead.edit', 'lead.update', 'lead.destroy', 'lead.convert',
                'deal.show', 'deal.edit', 'deal.destroy', 'deal.stage', 'deal.meeting-notes.review',
                'contact.create', 'contact.store', 'contact.edit', 'contact.update', 'contact.destroy',
                'activity.complete', 'activity.destroy',
            ],
            array_map(fn (string $key) => [$key], $keys),
        );
    }

    #[DataProvider('routedAbilities')]
    public function test_a_routed_ability_is_open_to_the_owner_and_a_teammate_and_closed_to_another_team(string $key): void
    {
        foreach ([$this->owner, $this->teammate] as $who => $actor) {
            $response = $this->attempt($key, $actor);

            $this->assertLessThan(400, $response->status(), "{$key} as ".($actor->is($this->owner) ? 'the owner' : 'a teammate'));
            $response->assertSessionHasNoErrors();
        }

        $this->attempt($key, $this->outsider)->assertForbidden();
    }

    // --------------------------------------------- a teammate, end to end

    public function test_a_teammate_can_open_edit_update_and_delete_a_customer(): void
    {
        $customer = $this->customer();
        $this->actingAs($this->teammate);

        $this->get(route('customers.show', $customer))->assertOk();
        $this->get(route('customers.edit', $customer))->assertOk();

        $this->put(route('customers.update', $customer), ['company_name' => 'Renamed Ltd', 'status' => 'inactive'])
            ->assertRedirect(route('customers.show', $customer));
        $this->assertSame('Renamed Ltd', $customer->fresh()->company_name);

        // Ownership of the record does not move to whoever edited it.
        $this->assertSame($this->owner->id, $customer->fresh()->user_id);

        $this->delete(route('customers.destroy', $customer))->assertRedirect(route('customers.index'));
        $this->assertModelMissing($customer);
    }

    public function test_a_teammate_can_open_edit_update_and_delete_a_lead(): void
    {
        $lead = $this->lead();
        $this->actingAs($this->teammate);

        $this->get(route('leads.show', $lead))->assertOk();
        $this->get(route('leads.edit', $lead))->assertOk();

        $this->put(route('leads.update', $lead), ['name' => 'Renamed Lead', 'status' => 'qualified'])
            ->assertRedirect(route('leads.show', $lead));
        $this->assertSame('Renamed Lead', $lead->fresh()->name);
        $this->assertSame('qualified', $lead->fresh()->status->value);

        $this->delete(route('leads.destroy', $lead))->assertRedirect(route('leads.index'));
        $this->assertModelMissing($lead);
    }

    public function test_a_teammate_can_convert_a_lead_and_the_new_records_stay_with_the_team(): void
    {
        $lead = $this->lead(['name' => 'Pat Jones', 'company' => 'Jones Ltd']);
        $this->actingAs($this->teammate);

        $response = $this->post(route('leads.convert', $lead), ['deal_title' => 'First deal', 'deal_value' => 500]);

        $lead->refresh();
        $this->assertSame('converted', $lead->status->value);

        $customer = Customer::findOrFail($lead->customer_id);
        $response->assertRedirect(route('customers.show', $customer));

        // Made from the lead, so they belong to the lead's owner and the team
        // rather than to whoever pressed the button.
        $this->assertSame($this->owner->id, $customer->user_id);
        $this->assertSame($this->owner->team_id, $customer->team_id);

        $deal = Deal::where('title', 'First deal')->firstOrFail();
        $this->assertSame($customer->id, $deal->customer_id);
        $this->assertSame($this->owner->team_id, $deal->team_id);
    }

    public function test_a_teammate_can_open_edit_and_delete_a_deal(): void
    {
        $deal = $this->deal();
        $this->actingAs($this->teammate);

        $this->get(route('deals.show', $deal))->assertOk();
        $this->get(route('deals.edit', $deal))->assertOk();

        $this->delete(route('deals.destroy', $deal))->assertRedirect(route('deals.index'));
        $this->assertModelMissing($deal);
    }

    public function test_a_teammate_can_change_the_stage_of_an_open_deal_and_not_of_a_closed_one(): void
    {
        $open = $this->deal(['stage' => 'proposal']);
        $won = $this->deal(['stage' => 'won']);
        $lost = $this->deal(['stage' => 'lost']);
        $this->actingAs($this->teammate);

        $this->patch(route('deals.stage', $open), ['stage' => 'negotiation'])->assertRedirect();
        $this->assertSame('negotiation', $open->fresh()->stage->value);
        $this->assertNotNull($open->fresh()->stage_changed_at);

        $this->patch(route('deals.stage', $won), ['stage' => 'negotiation'])->assertForbidden();
        $this->patch(route('deals.stage', $lost), ['stage' => 'negotiation'])->assertForbidden();
        $this->assertSame('won', $won->fresh()->stage->value);
        $this->assertSame('lost', $lost->fresh()->stage->value);
    }

    public function test_a_teammate_can_manage_the_contacts_of_a_teams_customer(): void
    {
        $customer = $this->customer();
        $this->actingAs($this->teammate);

        $this->post(route('contacts.store', $customer), ['first_name' => 'New', 'last_name' => 'Contact'])
            ->assertRedirect(route('customers.show', $customer));
        $contact = $customer->contacts()->firstOrFail();

        $this->put(route('contacts.update', $contact), ['first_name' => 'Renamed', 'last_name' => 'Contact'])->assertRedirect();
        $this->assertSame('Renamed', $contact->fresh()->first_name);

        $this->delete(route('contacts.destroy', $contact))->assertRedirect();
        $this->assertModelMissing($contact);
    }

    public function test_a_teammate_can_complete_and_delete_a_follow_up(): void
    {
        $toComplete = $this->activity();
        $toDelete = $this->activity();
        $this->actingAs($this->teammate);

        $this->patch(route('activities.complete', $toComplete))->assertRedirect();
        $this->assertNotNull($toComplete->fresh()->completed_at);

        // Whoever logged it stays recorded as its author.
        $this->assertSame($this->owner->id, $toComplete->fresh()->user_id);

        $this->delete(route('activities.destroy', $toDelete))->assertRedirect();
        $this->assertModelMissing($toDelete);
    }

    // ------------------------------------------------------ bulk skip messages

    /*
     * With ownership settled by the team, a bulk action can only skip a record
     * for a reason that is not about who owns it: a converted lead, a closed
     * deal. Customers, and deletes of deals, have no reason left at all. These
     * pin that, and that the messages given for those reasons are the true ones.
     */

    public function test_a_bulk_action_on_leads_skips_only_converted_ones_and_says_so(): void
    {
        $mine = $this->lead(['status' => 'converted']);
        $teammates = $this->lead(['status' => 'converted']);
        $open = $this->lead();
        $this->actingAs($this->teammate);

        $this->post(route('leads.bulk'), ['action' => 'contacted', 'ids' => [$mine->id, $teammates->id, $open->id]]);

        $this->assertSame('Updated 1 lead. 2 were skipped because they have already been converted.', session('error'));
        $this->assertSame('contacted', $open->fresh()->status->value);

        $this->post(route('leads.bulk'), ['action' => 'delete', 'ids' => [$mine->id, $teammates->id, $open->id]]);

        $this->assertSame('Deleted 1 lead. 2 were skipped because they have already been converted.', session('error'));
        $this->assertModelMissing($open);
        $this->assertModelExists($mine);
    }

    public function test_a_bulk_stage_change_skips_only_closed_deals_and_says_so(): void
    {
        $open = $this->deal(['stage' => 'proposal']);
        $won = $this->deal(['stage' => 'won']);
        $lost = $this->deal(['stage' => 'lost']);
        $this->actingAs($this->teammate);

        $this->post(route('deals.bulk'), ['action' => 'stage', 'stage' => 'negotiation', 'ids' => [$open->id, $won->id, $lost->id]]);

        $this->assertSame('Updated 1 deal. 2 were skipped because they are already closed.', session('error'));
        $this->assertSame('negotiation', $open->fresh()->stage->value);
        $this->assertSame('won', $won->fresh()->stage->value);
    }

    public function test_no_bulk_delete_or_customer_edit_can_be_skipped_any_more(): void
    {
        $this->actingAs($this->teammate);

        // A closed deal can be deleted: only moving it is refused.
        $closed = $this->deal(['stage' => 'won']);
        $open = $this->deal();
        $this->post(route('deals.bulk'), ['action' => 'delete', 'ids' => [$closed->id, $open->id]]);
        $this->assertSame('Deleted 2 deals.', session('success'));
        $this->assertNull(session('error'));

        $customers = [$this->customer(), $this->customer()];
        $this->post(route('customers.bulk'), ['action' => 'deactivate', 'ids' => array_map(fn ($c) => $c->id, $customers)]);
        $this->assertSame('Updated 2 customers.', session('success'));
        $this->assertNull(session('error'));

        $this->post(route('customers.bulk'), ['action' => 'delete', 'ids' => array_map(fn ($c) => $c->id, $customers)]);
        $this->assertSame('Deleted 2 customers.', session('success'));
        $this->assertNull(session('error'));
    }

    // ------------------------------- what the cross-row checks now allow

    /*
     * These were written first and skipped while Activity::saving, StoreDealRequest
     * and DealObserver still compared user_id. They compare teams now, so a
     * teammate can log on, edit and annotate the team's records.
     */

    public function test_a_teammate_can_log_an_activity_against_the_teams_records(): void
    {
        foreach ([['customers', $this->customer()], ['leads', $this->lead()], ['deals', $this->deal()]] as [$type, $subject]) {
            $this->actingAs($this->teammate)
                ->post(route('activities.store', ['type' => $type, 'id' => $subject->id]), ['type' => 'note', 'body' => "On {$type}"])
                ->assertRedirect();

            $this->assertDatabaseHas('activities', [
                'subject_type' => $type,
                'subject_id' => $subject->id,
                'user_id' => $this->teammate->id,
                'team_id' => $this->owner->team_id,
            ]);
        }
    }

    public function test_a_teammate_can_update_a_deal_through_the_form(): void
    {
        $deal = $this->deal(['title' => 'Before']);

        $this->actingAs($this->teammate)
            ->put(route('deals.update', $deal), [
                'title' => 'After',
                'customer_id' => $deal->customer_id,
                'value' => 250,
                'stage' => 'proposal',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('deals.show', $deal));

        $this->assertSame('After', $deal->fresh()->title);
    }

    public function test_another_team_gets_403_updating_a_deal_when_its_data_is_valid(): void
    {
        // The form validates before the controller authorizes, so to reach the
        // 403 the request has to pass the form: the customer is the outsider's
        // own, which the customer rule accepts for them.
        $deal = $this->deal(['title' => 'Before']);
        $theirCustomer = Customer::factory()->for($this->outsider)->create();

        $this->actingAs($this->outsider)
            ->put(route('deals.update', $deal), [
                'title' => 'Hijacked',
                'customer_id' => $theirCustomer->id,
                'value' => 1,
                'stage' => 'proposal',
            ])
            ->assertSessionHasNoErrors()
            ->assertForbidden();

        $this->assertSame('Before', $deal->fresh()->title);

        // With the deal's own customer the form refuses it first, which is why
        // the case above had to be set up as it is.
        $this->actingAs($this->outsider)
            ->put(route('deals.update', $deal), [
                'title' => 'Hijacked',
                'customer_id' => $deal->customer_id,
                'value' => 1,
                'stage' => 'proposal',
            ])
            ->assertSessionHasErrors('customer_id');
    }

    public function test_a_teammate_can_apply_meeting_notes_to_a_deal(): void
    {
        $deal = $this->deal(['value' => 1000]);

        $this->actingAs($this->teammate)
            ->post(route('deals.meeting-notes.apply', $deal), [
                'notes' => 'Spoke to their CTO. Budget: $5,000.',
                'seen_stage' => $deal->stage->value,
                'seen_stage_changed_at' => $deal->stage_changed_at?->toIso8601String(),
            ])
            ->assertRedirect(route('deals.show', $deal));

        $this->assertDatabaseHas('activities', ['subject_id' => $deal->id, 'user_id' => $this->teammate->id, 'type' => 'meeting']);
    }
}
