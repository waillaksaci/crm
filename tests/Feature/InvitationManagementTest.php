<?php

namespace Tests\Feature;

use App\Models\Invitation;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Creating and revoking invitations, through HTTP. Nothing accepts an
 * invitation yet, so these cover only what a team member can do with the ones
 * their team has issued.
 */
class InvitationManagementTest extends TestCase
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

    protected function issue(?User $by = null, ?string $label = null): Invitation
    {
        return Invitation::issue($by ?? $this->me, $label)[0];
    }

    /**
     * Posts the create form and follows the redirect, returning the page that
     * shows the link once.
     */
    protected function createAndFollow(User $as, ?string $label = null): TestResponse
    {
        $this->actingAs($as)
            ->post(route('team.invitations.store'), ['label' => $label])
            ->assertRedirect(route('team.invitations.index'));

        return $this->get(route('team.invitations.index'));
    }

    protected function rawTokenFrom(string $html): string
    {
        $this->assertSame(1, preg_match('#/register\?invitation=([A-Za-z0-9]{40})#', $html, $m), 'no link on the page');

        return $m[1];
    }

    // ---------------------------------------------------------------- create

    public function test_a_member_creates_an_invitation_that_belongs_to_their_team(): void
    {
        $this->actingAs($this->me)
            ->post(route('team.invitations.store'), ['label' => 'For Sam'])
            ->assertRedirect(route('team.invitations.index'))
            ->assertSessionHasNoErrors();

        $invitation = Invitation::query()->sole();
        $this->assertSame($this->team->id, $invitation->team_id);
        $this->assertSame($this->me->id, $invitation->created_by);
        $this->assertSame('For Sam', $invitation->label);
        $this->assertTrue($invitation->isUsable());
    }

    public function test_a_team_id_in_the_request_is_ignored(): void
    {
        $this->actingAs($this->me)->post(route('team.invitations.store'), [
            'label' => 'Sneaky',
            'team_id' => $this->outsider->team_id,
            'created_by' => $this->outsider->id,
            'token_hash' => str_repeat('a', 64),
            'used_at' => now()->toDateTimeString(),
        ])->assertSessionHasNoErrors();

        $invitation = Invitation::query()->sole();
        $this->assertSame($this->team->id, $invitation->team_id);
        $this->assertSame($this->me->id, $invitation->created_by);
        $this->assertNotSame(str_repeat('a', 64), $invitation->token_hash);
        $this->assertNull($invitation->used_at);
    }

    public function test_the_label_is_optional(): void
    {
        $this->actingAs($this->me)->post(route('team.invitations.store'))->assertSessionHasNoErrors();

        $this->assertNull(Invitation::query()->sole()->label);
    }

    // ---------------------------------------------------------- team scoping

    public function test_a_teammate_sees_the_invitation_but_cannot_revoke_it(): void
    {
        $invitation = $this->issue($this->me, 'Made by me');

        $this->actingAs($this->teammate)
            ->get(route('team.invitations.index'))
            ->assertOk()
            ->assertSee('Made by me');

        $this->delete(route('team.invitations.destroy', $invitation))->assertForbidden();

        $this->assertNull($invitation->fresh()->revoked_at);
    }

    public function test_another_team_does_not_see_the_invitation_and_cannot_revoke_it(): void
    {
        $invitation = $this->issue($this->me, 'Team A only');
        $theirs = $this->issue($this->outsider, 'Team B only');

        $this->actingAs($this->outsider)
            ->get(route('team.invitations.index'))
            ->assertOk()
            ->assertSee('Team B only')
            ->assertDontSee('Team A only');

        $this->delete(route('team.invitations.destroy', $invitation))->assertForbidden();

        $this->assertNull($invitation->fresh()->revoked_at);
        $this->assertNull($theirs->fresh()->revoked_at);
    }

    // ---------------------------------------------------------------- revoke

    public function test_revoking_sets_revoked_at_and_keeps_the_row(): void
    {
        $invitation = $this->issue();

        $this->actingAs($this->me)
            ->delete(route('team.invitations.destroy', $invitation))
            ->assertRedirect(route('team.invitations.index'))
            ->assertSessionHas('success');

        $fresh = $invitation->fresh();
        $this->assertNotNull($fresh);
        $this->assertNotNull($fresh->revoked_at);
        $this->assertFalse($fresh->isUsable());
        $this->assertDatabaseCount('invitations', 1);
    }

    public function test_a_used_expired_or_already_revoked_invitation_cannot_be_revoked(): void
    {
        $this->actingAs($this->me);

        foreach (['used', 'expired', 'revoked'] as $state) {
            $invitation = Invitation::factory()->for($this->team)->{$state}()->create();
            $before = $invitation->fresh()->revoked_at?->toDateTimeString();

            $this->delete(route('team.invitations.destroy', $invitation))->assertForbidden();

            $this->assertSame($before, $invitation->fresh()->revoked_at?->toDateTimeString(), "{$state}: revoked_at changed");
            $this->assertDatabaseHas('invitations', ['id' => $invitation->id]);
        }
    }

    public function test_revoking_locks_the_invitation_inside_the_transaction(): void
    {
        $invitation = $this->issue();
        $connection = DB::connection();
        $baseLevel = $connection->transactionLevel();

        // SQLite has no row locks and compiles lockForUpdate() to nothing, so
        // a race between two revocations cannot be reproduced here. What can be
        // checked is that the lock is requested, and from inside a transaction,
        // which is what makes MySQL serialise them.
        //
        // The spy extends SQLiteGrammar because SQLite compiles the lock to
        // nothing, so compileLock() is the only place the request shows up. On
        // any other driver the grammar emits FOR UPDATE itself, and swapping in
        // an SQLite grammar would make the connection emit SQLite-quoted SQL,
        // so there the queries are read from a listener instead.
        if ($connection->getDriverName() === 'sqlite') {
            $original = $connection->getQueryGrammar();
            $spy = new class($connection) extends SQLiteGrammar
            {
                /** @var array<int, array{table: string, level: int}> */
                public array $locks = [];

                protected function compileLock(Builder $query, $value)
                {
                    $this->locks[] = ['table' => $query->from, 'level' => $this->connection->transactionLevel()];

                    return parent::compileLock($query, $value);
                }
            };

            $connection->setQueryGrammar($spy);

            try {
                $this->actingAs($this->me)->delete(route('team.invitations.destroy', $invitation))
                    ->assertRedirect(route('team.invitations.index'));
            } finally {
                $connection->setQueryGrammar($original);
            }

            $locks = array_filter($spy->locks, fn (array $lock) => $lock['table'] === 'invitations');
            $lockLevels = array_column($locks, 'level');
        } else {
            // A listener cannot be removed from the connection, so the flag
            // stops it recording once the request is done.
            $recording = true;
            $lockLevels = [];
            $invitationsTable = $connection->getQueryGrammar()->wrapTable('invitations');

            DB::listen(function ($query) use (&$recording, &$lockLevels, $invitationsTable) {
                if ($recording
                    && str_starts_with(strtolower($query->sql), 'select')
                    && str_contains($query->sql, $invitationsTable)
                    && str_contains(strtolower($query->sql), 'for update')) {
                    $lockLevels[] = $query->connection->transactionLevel();
                }
            });

            try {
                $this->actingAs($this->me)->delete(route('team.invitations.destroy', $invitation))
                    ->assertRedirect(route('team.invitations.index'));
            } finally {
                $recording = false;
            }
        }

        $this->assertNotEmpty($lockLevels, 'the invitation was not locked');
        $this->assertGreaterThan($baseLevel, min($lockLevels), 'the lock was taken outside the transaction');
        $this->assertNotNull($invitation->fresh()->revoked_at);
    }

    public function test_an_invitation_that_expired_after_the_page_was_loaded_cannot_be_revoked(): void
    {
        $invitation = $this->issue();
        $this->actingAs($this->me);

        $this->travelTo($invitation->fresh()->expires_at);

        $this->delete(route('team.invitations.destroy', $invitation))->assertForbidden();
        $this->assertNull($invitation->fresh()->revoked_at);
    }

    // ------------------------------------------------- the link, shown once

    public function test_the_link_is_shown_right_after_creation_and_not_on_the_next_load(): void
    {
        $page = $this->createAndFollow($this->me);
        $page->assertOk()->assertSee('It will not be shown again');
        $raw = $this->rawTokenFrom($page->getContent());

        $this->assertStringContainsString(url('/register').'?invitation='.$raw, html_entity_decode($page->getContent()));

        $again = $this->get(route('team.invitations.index'));
        $again->assertOk();
        $this->assertStringNotContainsString($raw, $again->getContent());
        $this->assertStringNotContainsString('It will not be shown again', $again->getContent());
    }

    public function test_the_database_holds_only_the_hash_and_the_markup_never_contains_it(): void
    {
        $page = $this->createAndFollow($this->me);
        $raw = $this->rawTokenFrom($page->getContent());
        $invitation = Invitation::query()->sole();

        $this->assertSame(hash('sha256', $raw), $invitation->token_hash);
        foreach ((array) DB::table('invitations')->first() as $column => $value) {
            $this->assertStringNotContainsString($raw, (string) $value, "the raw token is in {$column}");
        }

        $later = $this->get(route('team.invitations.index'));
        foreach ([$page, $later] as $response) {
            $this->assertStringNotContainsString('token_hash', $response->getContent());
            $this->assertStringNotContainsString($invitation->token_hash, $response->getContent());
        }
    }

    public function test_the_session_holds_no_plain_url_and_the_redirect_still_shows_the_link(): void
    {
        $response = $this->actingAs($this->me)->post(route('team.invitations.store'));

        $response->assertRedirect(route('team.invitations.index'));
        $this->assertStringNotContainsString('invitation=', $response->headers->get('Location'));

        $flashed = session('invitation_link');
        $this->assertIsString($flashed);
        $this->assertStringNotContainsString('/register', $flashed);
        $this->assertStringNotContainsString('invitation=', $flashed);
        $this->assertDoesNotMatchRegularExpression('#^https?://#', $flashed);
        $this->assertStringStartsWith(url('/register').'?invitation=', Crypt::decryptString($flashed));

        $this->get(route('team.invitations.index'))
            ->assertOk()
            ->assertSee(url('/register').'?invitation=', false);
    }

    public function test_the_page_is_not_cacheable_only_while_it_shows_the_link(): void
    {
        $withLink = $this->createAndFollow($this->me);
        $this->assertStringContainsString('no-store', $withLink->headers->get('Cache-Control'));

        $without = $this->get(route('team.invitations.index'));
        $this->assertStringNotContainsString('no-store', $without->headers->get('Cache-Control'));
    }

    public function test_an_unreadable_flashed_value_means_no_link(): void
    {
        $response = $this->actingAs($this->me)
            ->withSession(['invitation_link' => 'not-an-encrypted-value'])
            ->get(route('team.invitations.index'));

        $response->assertOk();
        $this->assertStringNotContainsString('It will not be shown again', $response->getContent());
        $this->assertStringNotContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    // ----------------------------------------------------------------- label

    public function test_the_label_is_shown_escaped(): void
    {
        $this->issue($this->me, '<script>alert(1)</script>');

        $html = $this->actingAs($this->me)->get(route('team.invitations.index'))->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_a_label_over_255_characters_is_rejected(): void
    {
        $this->actingAs($this->me)
            ->post(route('team.invitations.store'), ['label' => str_repeat('a', 256)])
            ->assertSessionHasErrors('label');

        $this->assertDatabaseCount('invitations', 0);

        $this->post(route('team.invitations.store'), ['label' => str_repeat('a', 255)])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('invitations', 1);
    }

    // ---------------------------------------------------------------- guests

    public function test_a_guest_is_redirected_to_login_on_every_route(): void
    {
        $invitation = $this->issue();

        $this->get(route('team.invitations.index'))->assertRedirect(route('login'));
        $this->post(route('team.invitations.store'), ['label' => 'x'])->assertRedirect(route('login'));
        $this->delete(route('team.invitations.destroy', $invitation))->assertRedirect(route('login'));

        $this->assertDatabaseCount('invitations', 1);
        $this->assertNull($invitation->fresh()->revoked_at);
    }

    // ------------------------------------------------------------ the list

    public function test_the_index_query_count_does_not_grow_with_the_number_of_invitations(): void
    {
        $this->actingAs($this->me);

        $countQueries = function (): int {
            $this->get(route('team.invitations.index'))->assertOk(); // warm-up
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('team.invitations.index'))->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        // A different creator each, so a missing eager load shows.
        $make = fn (int $n) => collect(range(1, $n))->each(
            fn () => $this->issue(User::factory()->for($this->team)->create())
        );

        $make(2);
        $withTwo = $countQueries();

        $make(18);
        $this->assertSame(20, Invitation::query()->count());
        $withTwenty = $countQueries();

        $this->assertSame($withTwo, $withTwenty);
    }

    public function test_the_list_is_paginated_at_25_newest_first(): void
    {
        foreach (range(1, 26) as $i) {
            $this->issue($this->me, "Invitation {$i}");
        }
        $this->actingAs($this->me);

        $first = $this->get(route('team.invitations.index'))->assertOk()->viewData('invitations');
        $second = $this->get(route('team.invitations.index', ['page' => 2]))->assertOk()->viewData('invitations');

        $this->assertSame(26, $first->total());
        $this->assertCount(25, $first->items());
        $this->assertCount(1, $second->items());
        // Newest first, and the oldest alone on page two.
        $this->assertSame('Invitation 26', $first->items()[0]->label);
        $this->assertSame('Invitation 1', $second->items()[0]->label);
    }

    public function test_each_state_is_labelled_and_only_pending_ones_offer_revoke(): void
    {
        $mine = ['created_by' => $this->me->id];
        $pending = Invitation::factory()->for($this->team)->create(['label' => 'p'] + $mine);
        $used = Invitation::factory()->for($this->team)->used()->create(['label' => 'u'] + $mine);
        $revoked = Invitation::factory()->for($this->team)->revoked()->create(['label' => 'r'] + $mine);
        $expired = Invitation::factory()->for($this->team)->expired()->create(['label' => 'e'] + $mine);

        $html = $this->actingAs($this->me)->get(route('team.invitations.index'))->assertOk()->getContent();

        foreach (['Pending', 'Used', 'Revoked', 'Expired'] as $label) {
            $this->assertStringContainsString($label, $html);
        }
        $this->assertStringContainsString(route('team.invitations.destroy', $pending), $html);
        foreach ([$used, $revoked, $expired] as $other) {
            $this->assertStringNotContainsString(route('team.invitations.destroy', $other), $html);
        }
    }

    public function test_a_creator_whose_account_was_deleted_shows_as_a_former_member(): void
    {
        $leaving = User::factory()->for($this->team)->create(['name' => 'Gone Person']);
        $this->issue($leaving, 'Left behind');

        $leaving->delete();

        $this->actingAs($this->me)
            ->get(route('team.invitations.index'))
            ->assertOk()
            ->assertSee('Left behind')
            ->assertSee('former member')
            ->assertDontSee('Gone Person');
    }

    // ----------------------------------------------------------------- policy

    public function test_the_revoke_policy_matrix(): void
    {
        $allows = fn (Invitation $invitation) => Gate::forUser($this->me)->allows('revoke', $invitation);

        $this->assertTrue($allows($this->issue()), 'own team, pending');
        $this->assertFalse($allows($this->issue($this->teammate)), 'own team, made by a teammate: a member revokes only their own');

        $this->assertFalse($allows(Invitation::factory()->for($this->team)->used()->create()), 'used');
        $this->assertFalse($allows(Invitation::factory()->for($this->team)->expired()->create()), 'expired');
        $this->assertFalse($allows(Invitation::factory()->for($this->team)->revoked()->create()), 'revoked');
        $this->assertFalse($allows($this->issue($this->outsider)), 'another team, pending');
    }

    public function test_any_member_may_list_and_create(): void
    {
        $gate = Gate::forUser($this->me);

        $this->assertTrue($gate->allows('viewAny', Invitation::class));
        $this->assertTrue($gate->allows('create', Invitation::class));
    }

    // ----------------------------------------------------------------- status

    public function test_status_is_pending_exactly_when_the_invitation_is_usable(): void
    {
        $cases = [
            'fresh' => [fn () => $this->issue(), 'pending'],
            'used' => [fn () => Invitation::factory()->for($this->team)->used()->create(), 'used'],
            'revoked' => [fn () => Invitation::factory()->for($this->team)->revoked()->create(), 'revoked'],
            'expired' => [fn () => Invitation::factory()->for($this->team)->expired()->create(), 'expired'],
            'used and revoked' => [fn () => Invitation::factory()->for($this->team)->used()->revoked()->create(), 'used'],
            'revoked and expired' => [fn () => Invitation::factory()->for($this->team)->revoked()->expired()->create(), 'revoked'],
            'all three' => [fn () => Invitation::factory()->for($this->team)->used()->revoked()->expired()->create(), 'used'],
        ];

        foreach ($cases as $name => [$make, $expected]) {
            $invitation = $make()->fresh();

            $this->assertSame($expected, $invitation->status(), $name);
            $this->assertSame($invitation->status() === 'pending', $invitation->isUsable(), $name);
        }
    }

    public function test_status_agrees_with_is_usable_around_the_expiry_instant(): void
    {
        $invitation = $this->issue()->fresh();
        $expiresAt = $invitation->expires_at;

        foreach ([
            'a second before' => [$expiresAt->copy()->subSecond(), 'pending'],
            'at the instant' => [$expiresAt->copy(), 'expired'],
            'a second after' => [$expiresAt->copy()->addSecond(), 'expired'],
        ] as $name => [$when, $expected]) {
            $this->travelTo($when);

            $this->assertSame($expected, $invitation->status(), $name);
            $this->assertSame($invitation->status() === 'pending', $invitation->isUsable(), $name);
        }
    }

    // --------------------------------------------------------------- throttle

    public function test_creating_invitations_is_throttled(): void
    {
        $this->actingAs($this->me);

        foreach (range(1, 10) as $i) {
            $this->post(route('team.invitations.store'))->assertRedirect(route('team.invitations.index'));
        }

        $this->post(route('team.invitations.store'))->assertStatus(429);
        $this->assertDatabaseCount('invitations', 10);
    }

    public function test_the_invitations_throttle_has_its_own_counter(): void
    {
        $unverified = User::factory()->for($this->team)->unverified()->create();
        $this->actingAs($unverified);

        // An unprefixed throttle:6,1 route, used up by the same user.
        foreach (range(1, 6) as $i) {
            $this->post(route('verification.send'))->assertStatus(302);
        }
        $this->post(route('verification.send'))->assertStatus(429);

        // The invitations counter is untouched by it.
        $this->post(route('team.invitations.store'))->assertRedirect(route('team.invitations.index'));
        $this->assertDatabaseCount('invitations', 1);
    }
}
