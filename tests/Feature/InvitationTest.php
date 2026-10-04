<?php

namespace Tests\Feature;

use App\Models\Invitation;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The invitations table and model. Nothing here goes through a route yet:
 * these are the rules the routes will rely on.
 */
class InvitationTest extends TestCase
{
    use RefreshDatabase;

    protected Team $team;

    protected User $creator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create();
        $this->creator = User::factory()->for($this->team)->create();
    }

    /**
     * A usable invitation, for the tests that change one thing about it.
     */
    protected function invitation(): Invitation
    {
        return Invitation::issue($this->creator)[0];
    }

    // ------------------------------------------------------- issue()

    public function test_issue_returns_a_raw_token_and_stores_only_its_sha256(): void
    {
        [$invitation, $raw] = Invitation::issue($this->creator, 'For Sam');

        $this->assertSame(40, strlen($raw));
        $this->assertSame(hash('sha256', $raw), $invitation->fresh()->token_hash);
        $this->assertSame(64, strlen($invitation->token_hash));

        // The raw token is in no column of the row.
        $row = (array) DB::table('invitations')->where('id', $invitation->id)->first();
        $this->assertNotEmpty($row);
        foreach ($row as $column => $value) {
            $this->assertStringNotContainsString($raw, (string) $value, "the raw token is in {$column}");
        }
    }

    public function test_issue_sets_the_team_creator_label_and_expiry(): void
    {
        config(['invitations.ttl_days' => 7]);

        [$invitation] = Invitation::issue($this->creator, 'For Sam');

        $fresh = $invitation->fresh();
        $this->assertSame($this->team->id, $fresh->team_id);
        $this->assertSame($this->creator->id, $fresh->created_by);
        $this->assertSame('For Sam', $fresh->label);
        $this->assertNull($fresh->used_at);
        $this->assertNull($fresh->used_by);
        $this->assertNull($fresh->revoked_at);
        $this->assertEqualsWithDelta(now()->addDays(7)->timestamp, $fresh->expires_at->timestamp, 5);
    }

    public function test_two_invitations_never_share_a_hash(): void
    {
        $hashes = [];
        $tokens = [];

        foreach (range(1, 25) as $i) {
            [$invitation, $raw] = Invitation::issue($this->creator);
            $hashes[] = $invitation->token_hash;
            $tokens[] = $raw;
        }

        $this->assertCount(25, array_unique($hashes));
        $this->assertCount(25, array_unique($tokens));
    }

    // -------------------------------------------------- findByToken()

    public function test_find_by_token_finds_the_invitation_for_the_raw_token(): void
    {
        [$invitation, $raw] = Invitation::issue($this->creator);
        $this->invitation();

        $this->assertSame($invitation->id, Invitation::findByToken($raw)?->id);
    }

    public function test_find_by_token_returns_null_for_an_unknown_or_empty_token(): void
    {
        $this->invitation();

        $this->assertNull(Invitation::findByToken('not-a-token'));
        $this->assertNull(Invitation::findByToken(''));
    }

    public function test_find_by_token_returns_the_row_whatever_its_state(): void
    {
        foreach (['used_at', 'revoked_at'] as $column) {
            [$invitation, $raw] = Invitation::issue($this->creator);
            $invitation->forceFill([$column => now()])->save();

            $found = Invitation::findByToken($raw);

            $this->assertSame($invitation->id, $found?->id, $column);
            $this->assertFalse($found->isUsable(), $column);
        }

        [$invitation, $raw] = Invitation::issue($this->creator);
        $invitation->forceFill(['expires_at' => now()->subDay()])->save();

        $this->assertSame($invitation->id, Invitation::findByToken($raw)?->id);
        $this->assertFalse(Invitation::findByToken($raw)->isUsable());
    }

    // ----------------------------------------------------- isUsable()

    public function test_a_fresh_invitation_is_usable(): void
    {
        $this->assertTrue($this->invitation()->isUsable());
    }

    public function test_an_invitation_is_not_usable_once_it_has_expired(): void
    {
        $invitation = $this->invitation()->fresh();
        $expiresAt = $invitation->expires_at;

        $this->travelTo($expiresAt->copy()->subSecond());
        $this->assertTrue($invitation->isUsable(), 'a second before the expiry');

        // At the instant itself it is already expired.
        $this->travelTo($expiresAt);
        $this->assertFalse($invitation->isUsable(), 'at the expiry');

        $this->travelTo($expiresAt->copy()->addSecond());
        $this->assertFalse($invitation->isUsable(), 'a second after the expiry');
    }

    public function test_an_invitation_is_not_usable_once_it_has_been_used(): void
    {
        $invitation = $this->invitation();
        $invitation->forceFill(['used_at' => now()])->save();

        $this->assertNull($invitation->revoked_at);
        $this->assertTrue($invitation->expires_at->isFuture());
        $this->assertFalse($invitation->fresh()->isUsable());
    }

    public function test_an_invitation_is_not_usable_once_it_has_been_revoked(): void
    {
        $invitation = $this->invitation();
        $invitation->forceFill(['revoked_at' => now()])->save();

        $this->assertNull($invitation->used_at);
        $this->assertTrue($invitation->expires_at->isFuture());
        $this->assertFalse($invitation->fresh()->isUsable());
    }

    // ------------------------------------- mass assignment and hidden

    public function test_only_the_label_can_be_mass_assigned(): void
    {
        $other = Team::factory()->create();

        $invitation = new Invitation([
            'label' => 'For Sam',
            'team_id' => $other->id,
            'created_by' => $this->creator->id,
            'token_hash' => str_repeat('a', 64),
            'expires_at' => now()->addYear(),
            'used_at' => now(),
            'used_by' => $this->creator->id,
            'revoked_at' => now(),
        ]);

        $this->assertSame('For Sam', $invitation->label);
        foreach (['team_id', 'created_by', 'token_hash', 'expires_at', 'used_at', 'used_by', 'revoked_at'] as $attribute) {
            $this->assertNull($invitation->{$attribute}, "{$attribute} was mass-assigned");
        }
    }

    public function test_the_hash_is_absent_from_array_and_json_output(): void
    {
        $invitation = $this->invitation();
        $hash = $invitation->token_hash;

        $this->assertArrayNotHasKey('token_hash', $invitation->toArray());
        $this->assertStringNotContainsString('token_hash', $invitation->toJson());
        $this->assertStringNotContainsString($hash, $invitation->toJson());
        $this->assertArrayNotHasKey('token_hash', $invitation->fresh()->toArray());
    }

    // ------------------------------------------- pending() and relations

    public function test_pending_returns_only_usable_invitations_for_any_team(): void
    {
        $otherTeam = Team::factory()->create();

        $mine = Invitation::factory()->for($this->team)->create();
        $theirs = Invitation::factory()->for($otherTeam)->create();
        Invitation::factory()->for($this->team)->used()->create();
        Invitation::factory()->for($this->team)->revoked()->create();
        Invitation::factory()->for($otherTeam)->expired()->create();

        $this->assertEqualsCanonicalizing(
            [$mine->id, $theirs->id],
            Invitation::query()->pending()->pluck('id')->all(),
        );
    }

    public function test_pending_agrees_with_is_usable(): void
    {
        $invitations = [
            Invitation::factory()->for($this->team)->create(),
            Invitation::factory()->for($this->team)->used()->create(),
            Invitation::factory()->for($this->team)->revoked()->create(),
            Invitation::factory()->for($this->team)->expired()->create(),
        ];
        $pending = Invitation::query()->pending()->pluck('id')->all();

        foreach ($invitations as $invitation) {
            $this->assertSame($invitation->isUsable(), in_array($invitation->id, $pending, true), "invitation {$invitation->id}");
        }
    }

    public function test_a_teams_invitations_are_only_its_own(): void
    {
        $otherTeam = Team::factory()->create();
        $mine = Invitation::factory()->for($this->team)->count(2)->create();
        Invitation::factory()->for($otherTeam)->create();

        $this->assertEqualsCanonicalizing($mine->modelKeys(), $this->team->invitations()->pluck('id')->all());
        $this->assertSame($this->team->id, $mine->first()->team->id);
    }

    public function test_the_factory_chooses_the_creator_through_the_relation(): void
    {
        $invitation = Invitation::factory()->for($this->team)->for($this->creator, 'creator')->create();

        $this->assertSame($this->creator->id, $invitation->fresh()->created_by);
        $this->assertSame($this->creator->id, $invitation->creator->id);
    }

    // ------------------------------------------------ deleting rows

    public function test_deleting_the_creator_leaves_the_invitation_with_a_null_creator(): void
    {
        $invitation = $this->invitation();

        $this->creator->delete();

        $fresh = $invitation->fresh();
        $this->assertNotNull($fresh);
        $this->assertNull($fresh->created_by);
        $this->assertSame($this->team->id, $fresh->team_id);
    }

    public function test_deleting_the_user_who_used_an_invitation_leaves_it_used_with_a_null_user(): void
    {
        $joiner = User::factory()->for($this->team)->create();
        $invitation = Invitation::factory()->for($this->team)->used()->create(['used_by' => $joiner->id]);

        $joiner->delete();

        $fresh = $invitation->fresh();
        $this->assertNull($fresh->used_by);
        $this->assertNotNull($fresh->used_at);
    }

    public function test_deleting_a_team_removes_its_invitations_and_only_its_own(): void
    {
        // A team with no members, since users.team_id would refuse the delete.
        $empty = Team::factory()->create();
        $gone = Invitation::factory()->for($empty)->count(2)->create();
        $kept = Invitation::factory()->for($this->team)->create();

        $empty->delete();

        foreach ($gone as $invitation) {
            $this->assertModelMissing($invitation);
        }
        $this->assertModelExists($kept);
    }

    // ------------------------------------------- beyond the first list

    public function test_a_ttl_of_zero_still_gives_an_invitation_that_expires_about_a_day_out(): void
    {
        foreach ([0, -3] as $ttl) {
            config(['invitations.ttl_days' => $ttl]);

            [$invitation] = Invitation::issue($this->creator);

            $this->assertEqualsWithDelta(now()->addDay()->timestamp, $invitation->fresh()->expires_at->timestamp, 5, "ttl_days {$ttl}");
            $this->assertTrue($invitation->fresh()->isUsable(), "ttl_days {$ttl}");
        }
    }

    public function test_a_second_row_with_an_existing_token_hash_is_refused_by_the_database(): void
    {
        $existing = $this->invitation();

        $this->assertThrows(
            fn () => Invitation::factory()->for($this->team)->create(['token_hash' => $existing->token_hash]),
            QueryException::class,
        );
        $this->assertDatabaseCount('invitations', 1);
    }
}
