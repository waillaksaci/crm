<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Invitation;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use App\Services\UserDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use RuntimeException;
use Tests\TestCase;

/**
 * Deleting a user must not take their team's records with it. The user_id
 * foreign keys cascade, so a user with teammates hands everything to the
 * oldest remaining member first; a user alone on their team leaves with the
 * team.
 */
class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private const PAST = '2020-01-01 12:00:00';

    protected Team $team;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create();
    }

    protected function member(string $createdAt, ?Team $team = null): User
    {
        return User::factory()->for($team ?? $this->team)->create(['created_at' => $createdAt]);
    }

    /**
     * One of each record kind owned by $owner, with a contact on the customer
     * and an activity on the deal, all stamped with an old updated_at.
     *
     * @return array{customer: Customer, contact: Contact, lead: Lead, deal: Deal, activity: Activity}
     */
    protected function records(User $owner): array
    {
        $stamp = ['updated_at' => self::PAST];

        $customer = Customer::factory()->for($owner)->create($stamp);
        $contact = Contact::factory()->for($customer)->create(['is_primary' => true]);
        $lead = Lead::factory()->for($owner)->create($stamp);
        $deal = Deal::factory()->for($owner)->for($customer)->create($stamp + ['stage' => 'proposal']);
        $activity = Activity::factory()->for($owner)->for($deal, 'subject')->create($stamp);

        return compact('customer', 'contact', 'lead', 'deal', 'activity');
    }

    /**
     * @param  array<string, mixed>  $records
     */
    protected function assertOwnedBy(User $user, array $records): void
    {
        foreach (['customer', 'lead', 'deal', 'activity'] as $kind) {
            $this->assertSame($user->id, $records[$kind]->fresh()->user_id, "The {$kind} should belong to user {$user->id}.");
        }
    }

    protected function service(): UserDeletionService
    {
        return app(UserDeletionService::class);
    }

    // ----------------------------------------------------------- solo user

    public function test_a_solo_user_leaves_with_their_records_and_their_team(): void
    {
        $user = $this->member('2021-01-01 00:00:00');
        $records = $this->records($user);

        $this->service()->delete($user);

        $this->assertModelMissing($user);
        $this->assertModelMissing($this->team);
        foreach ($records as $record) {
            $this->assertModelMissing($record);
        }
    }

    public function test_a_solo_user_with_no_records_is_deleted_with_their_team(): void
    {
        $user = $this->member('2021-01-01 00:00:00');

        $this->service()->delete($user);

        $this->assertModelMissing($user);
        $this->assertModelMissing($this->team);
    }

    public function test_a_solo_user_who_created_an_invitation_deletes_their_account_cleanly(): void
    {
        $user = $this->member('2021-01-01 00:00:00');
        [$invitation] = Invitation::issue($user, 'For a future teammate');

        // The invitation cascades with the team, and created_by is nulled by
        // the user delete that comes first; neither may raise a foreign key error.
        $this->service()->delete($user);

        $this->assertModelMissing($user);
        $this->assertModelMissing($this->team);
        $this->assertModelMissing($invitation);
    }

    public function test_a_member_who_created_an_invitation_can_be_deleted_and_the_invitation_survives(): void
    {
        $this->member('2019-01-01 00:00:00');
        $leaving = $this->member('2020-01-01 00:00:00');
        [$invitation] = Invitation::issue($leaving, 'For a future teammate');

        $this->service()->delete($leaving);

        $this->assertModelMissing($leaving);
        $fresh = $invitation->fresh();
        $this->assertNotNull($fresh, 'the invitation was deleted with its creator');
        $this->assertNull($fresh->created_by);
        $this->assertSame($this->team->id, $fresh->team_id);
        $this->assertTrue($fresh->isUsable());
    }

    public function test_a_member_who_accepted_an_invitation_can_be_deleted_and_it_stays_used(): void
    {
        $this->member('2019-01-01 00:00:00');
        $leaving = $this->member('2020-01-01 00:00:00');
        $mine = $this->records($leaving);
        $invitation = Invitation::factory()->for($this->team)->used()->create(['used_by' => $leaving->id]);
        $usedAt = $invitation->fresh()->used_at;

        $this->service()->delete($leaving);

        $this->assertModelMissing($leaving);
        $fresh = $invitation->fresh();
        $this->assertNotNull($fresh, 'the invitation was deleted with the user who accepted it');
        $this->assertNull($fresh->used_by);
        $this->assertEquals($usedAt, $fresh->used_at, 'used_at was lost');
        $this->assertFalse($fresh->isUsable());
        $this->assertModelExists($mine['customer']);
    }

    public function test_when_the_team_delete_fails_the_solo_user_is_not_deleted(): void
    {
        $user = $this->member('2021-01-01 00:00:00');
        $records = $this->records($user);
        Team::deleting(fn () => throw new RuntimeException('team delete failed'));

        $this->assertThrows(fn () => $this->service()->delete($user), RuntimeException::class);

        $this->assertModelExists($user);
        $this->assertModelExists($this->team);
        foreach ($records as $record) {
            $this->assertModelExists($record);
        }
    }

    // ------------------------------------------------------ user with a team

    public function test_a_member_hands_every_record_to_the_oldest_remaining_member(): void
    {
        $oldest = $this->member('2019-01-01 00:00:00');
        $leaving = $this->member('2020-01-01 00:00:00');
        $newest = $this->member('2022-01-01 00:00:00');
        $mine = $this->records($leaving);
        $theirs = $this->records($newest);
        // A teammate's activity on the leaving user's deal.
        $onMyDeal = Activity::factory()->for($newest)->for($mine['deal'], 'subject')->create(['updated_at' => self::PAST]);

        $this->service()->delete($leaving);

        $this->assertModelMissing($leaving);
        $this->assertModelExists($this->team);
        $this->assertOwnedBy($oldest, $mine);
        // Contacts and the teammate's activity survive on the transferred records.
        $this->assertModelExists($mine['contact']);
        $this->assertSame($mine['customer']->id, $mine['contact']->fresh()->customer_id);
        $this->assertModelExists($onMyDeal);
        $this->assertSame($newest->id, $onMyDeal->fresh()->user_id);
        $this->assertSame($mine['deal']->id, $onMyDeal->fresh()->subject_id);
        // The teammate's own records are untouched.
        $this->assertOwnedBy($newest, $theirs);
    }

    public function test_transferring_records_does_not_touch_updated_at(): void
    {
        $oldest = $this->member('2019-01-01 00:00:00');
        $leaving = $this->member('2020-01-01 00:00:00');
        $mine = $this->records($leaving);

        $this->service()->delete($leaving);

        foreach (['customer', 'lead', 'deal', 'activity'] as $kind) {
            $this->assertSame(self::PAST, $mine[$kind]->fresh()->updated_at->toDateTimeString(), "The {$kind}'s updated_at moved.");
        }
        $this->assertOwnedBy($oldest, $mine);
    }

    public function test_the_successor_is_the_second_oldest_when_the_leaver_is_the_oldest(): void
    {
        $leaving = $this->member('2019-01-01 00:00:00');
        $second = $this->member('2020-01-01 00:00:00');
        $third = $this->member('2021-01-01 00:00:00');
        $mine = $this->records($leaving);

        $this->service()->delete($leaving);

        $this->assertOwnedBy($second, $mine);
        $this->assertNotSame($third->id, $mine['customer']->fresh()->user_id);
    }

    public function test_the_successor_is_the_oldest_by_created_at(): void
    {
        // Created newest first, so id order is the opposite of age.
        $young = $this->member('2022-01-01 00:00:00');
        $old = $this->member('2019-01-01 00:00:00');
        $leaving = $this->member('2020-01-01 00:00:00');
        $mine = $this->records($leaving);

        $this->service()->delete($leaving);

        $this->assertOwnedBy($old, $mine);
        $this->assertNotSame($young->id, $mine['deal']->fresh()->user_id);
    }

    public function test_equally_old_members_are_told_apart_by_id(): void
    {
        $first = $this->member('2020-01-01 00:00:00');
        $second = $this->member('2020-01-01 00:00:00');
        $leaving = $this->member('2021-01-01 00:00:00');
        $mine = $this->records($leaving);

        $this->service()->delete($leaving);

        $this->assertLessThan($second->id, $first->id);
        $this->assertOwnedBy($first, $mine);
    }

    public function test_the_successor_is_never_on_another_team(): void
    {
        $otherTeam = Team::factory()->create();
        $olderElsewhere = $this->member('2000-01-01 00:00:00', $otherTeam);
        $teammate = $this->member('2021-01-01 00:00:00');
        $leaving = $this->member('2020-01-01 00:00:00');
        $mine = $this->records($leaving);

        $this->service()->delete($leaving);

        $this->assertOwnedBy($teammate, $mine);
        $this->assertNotSame($olderElsewhere->id, $mine['customer']->fresh()->user_id);
    }

    public function test_activities_the_leaver_wrote_on_a_teammates_deal_survive_and_are_reassigned(): void
    {
        $oldest = $this->member('2019-01-01 00:00:00');
        $leaving = $this->member('2020-01-01 00:00:00');
        $teammate = $this->member('2021-01-01 00:00:00');
        $theirs = $this->records($teammate);
        $written = Activity::factory()->for($leaving)->for($theirs['deal'], 'subject')->create(['updated_at' => self::PAST]);

        $this->service()->delete($leaving);

        $this->assertModelExists($written);
        $this->assertSame($oldest->id, $written->fresh()->user_id);
        $this->assertSame($theirs['deal']->id, $written->fresh()->subject_id);
        $this->assertOwnedBy($teammate, $theirs);
    }

    public function test_another_teams_records_are_untouched(): void
    {
        $otherTeam = Team::factory()->create();
        $outsider = $this->member('2000-01-01 00:00:00', $otherTeam);
        $theirs = $this->records($outsider);
        $oldest = $this->member('2019-01-01 00:00:00');
        $leaving = $this->member('2020-01-01 00:00:00');
        $this->records($leaving);

        $this->service()->delete($leaving);

        $this->assertModelExists($otherTeam);
        $this->assertOwnedBy($outsider, $theirs);
        foreach (['customer', 'lead', 'deal', 'activity'] as $kind) {
            $this->assertSame(self::PAST, $theirs[$kind]->fresh()->updated_at->toDateTimeString());
        }
        $this->assertModelExists($oldest);
    }

    public function test_transferred_records_can_be_edited_and_still_satisfy_the_team_rules(): void
    {
        $oldest = $this->member('2019-01-01 00:00:00');
        $leaving = $this->member('2020-01-01 00:00:00');
        $mine = $this->records($leaving);
        $otherCustomer = Customer::factory()->for($oldest)->create();

        $this->service()->delete($leaving);

        $mine['customer']->fresh()->update(['company_name' => 'Renamed Co']);
        // Moving the deal runs the deal observer's team check against its new owner.
        $mine['deal']->fresh()->update(['title' => 'Renamed deal', 'customer_id' => $otherCustomer->id]);
        $mine['activity']->fresh()->update(['body' => 'Edited note']);

        $this->assertSame('Renamed Co', $mine['customer']->fresh()->company_name);
        $this->assertSame($otherCustomer->id, $mine['deal']->fresh()->customer_id);
        $this->assertSame('Edited note', $mine['activity']->fresh()->body);
    }

    // ------------------------------------------------------------ the guard

    public function test_deleting_a_user_with_teammates_and_records_is_refused_and_deletes_nothing(): void
    {
        $this->member('2019-01-01 00:00:00');
        $leaving = $this->member('2020-01-01 00:00:00');
        $mine = $this->records($leaving);

        $this->assertThrows(fn () => $leaving->delete(), LogicException::class);

        $this->assertModelExists($leaving);
        $this->assertOwnedBy($leaving, $mine);
        $this->assertModelExists($mine['contact']);
    }

    public function test_a_user_with_teammates_and_no_records_can_be_deleted_directly(): void
    {
        $this->member('2019-01-01 00:00:00');
        $leaving = $this->member('2020-01-01 00:00:00');

        $leaving->delete();

        $this->assertModelMissing($leaving);
        $this->assertModelExists($this->team);
    }

    public function test_a_user_who_only_wrote_an_activity_is_also_refused(): void
    {
        $teammate = $this->member('2019-01-01 00:00:00');
        $leaving = $this->member('2020-01-01 00:00:00');
        $theirs = $this->records($teammate);
        $written = Activity::factory()->for($leaving)->for($theirs['deal'], 'subject')->create();

        $this->assertThrows(fn () => $leaving->delete(), LogicException::class);

        $this->assertModelExists($leaving);
        $this->assertModelExists($written);
    }

    // ------------------------------------------------------------ atomicity

    public function test_when_the_delete_fails_after_the_transfer_the_transfer_rolls_back(): void
    {
        $this->member('2019-01-01 00:00:00');
        $leaving = $this->member('2020-01-01 00:00:00');
        $mine = $this->records($leaving);
        // Registered after the observer, so it runs once the guard has passed.
        User::deleting(fn () => throw new RuntimeException('delete failed'));

        $this->assertThrows(fn () => $this->service()->delete($leaving), RuntimeException::class);

        $this->assertModelExists($leaving);
        $this->assertOwnedBy($leaving, $mine);
    }

    // ------------------------------------------------------------- over HTTP

    public function test_after_an_account_is_deleted_a_teammate_still_sees_the_records(): void
    {
        $oldest = $this->member('2019-01-01 00:00:00');
        $leaving = $this->member('2020-01-01 00:00:00');
        $mine = $this->records($leaving);

        $this->actingAs($leaving)
            ->delete('/profile', ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertModelMissing($leaving);
        $this->actingAs($oldest)
            ->get(route('customers.show', $mine['customer']))
            ->assertOk()
            ->assertSee($mine['customer']->company_name);
        $this->get(route('deals.show', $mine['deal']))->assertOk();
    }
}
