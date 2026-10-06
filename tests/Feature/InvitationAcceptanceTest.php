<?php

namespace Tests\Feature;

use App\Enums\TeamRole;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Invitation;
use App\Models\Team;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/**
 * Accepting an invitation at registration, through HTTP. The first tests where
 * two real users share a team through the real flow.
 */
class InvitationAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    protected Team $team;

    protected User $inviter;

    protected User $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create(['name' => 'Acme & Sons']);
        $this->inviter = User::factory()->for($this->team)->create();
        $this->outsider = User::factory()->create();
    }

    /**
     * @return array{0: Invitation, 1: string}
     */
    protected function issue(): array
    {
        return Invitation::issue($this->inviter, 'For the newcomer');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function fields(array $overrides = []): array
    {
        return array_merge([
            'name' => 'New Person',
            'email' => 'new@example.com',
            'password' => 'Vx7mQra94Lts',
            'password_confirmation' => 'Vx7mQra94Lts',
        ], $overrides);
    }

    protected function register(string $token, array $overrides = []): TestResponse
    {
        return $this->post('/register', $this->fields($overrides) + ['invitation' => $token]);
    }

    protected function link(string $token): string
    {
        return '/register?invitation='.$token;
    }

    /**
     * A page body with the per-request CSRF token blanked, so pages can be
     * compared byte for byte.
     */
    protected function normalised(string $html): string
    {
        return preg_replace('/(name="csrf-token" content=")[^"]*/', '$1X', $html);
    }

    /**
     * One token of each kind that cannot be used.
     *
     * @return array<string, string>
     */
    protected function unusableTokens(): array
    {
        [$used, $usedRaw] = $this->issue();
        $used->forceFill(['used_at' => now()->subHour(), 'used_by' => $this->inviter->id])->save();

        [$revoked, $revokedRaw] = $this->issue();
        $revoked->forceFill(['revoked_at' => now()->subHour()])->save();

        [$expired, $expiredRaw] = $this->issue();
        $expired->forceFill(['expires_at' => now()->subHour()])->save();

        return [
            'unknown' => str_repeat('a', 40),
            'used' => $usedRaw,
            'revoked' => $revokedRaw,
            'expired' => $expiredRaw,
        ];
    }

    // ------------------------------------------------------------- the page

    public function test_a_valid_link_shows_the_form_with_the_team_name_and_the_hidden_field(): void
    {
        [, $raw] = $this->issue();

        $response = $this->get($this->link($raw));

        $response->assertOk()
            ->assertSee('You are joining Acme &amp; Sons.', false)
            ->assertSee('<input type="hidden" name="invitation" value="'.$raw.'">', false)
            ->assertSee('name="password"', false);
        $response->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_the_team_name_is_escaped(): void
    {
        $this->team->update(['name' => '<script>alert(1)</script>']);
        [, $raw] = $this->issue();

        $html = $this->get($this->link($raw))->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_the_plain_register_page_is_unchanged(): void
    {
        $response = $this->get('/register');

        $response->assertOk()
            ->assertDontSee('You are joining')
            ->assertDontSee('name="invitation"', false);
        $this->assertStringNotContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertNull($response->headers->get('Referrer-Policy'));
    }

    // ------------------------------------------------------------ accepting

    public function test_registering_with_a_valid_token_joins_the_invitations_team(): void
    {
        [$invitation, $raw] = $this->issue();
        $teams = Team::query()->count();

        $response = $this->register($raw);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertStringNotContainsString($raw, (string) $response->headers->get('Location'));
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'new@example.com')->sole();
        $this->assertSame($this->team->id, $user->team_id);
        $this->assertSame($teams, Team::query()->count(), 'a team was created');

        $fresh = $invitation->fresh();
        $this->assertNotNull($fresh->used_at);
        $this->assertSame($user->id, $fresh->used_by);
        $this->assertFalse($fresh->isUsable());
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_invited_user_works_on_the_inviters_records_and_nothing_else(): void
    {
        $customer = Customer::factory()->for($this->inviter)->create(['company_name' => 'Acme Rocket Co']);
        $deal = Deal::factory()->for($this->inviter)->for($customer)->create(['title' => 'Big Deal', 'stage' => 'proposal']);
        $theirCustomer = Customer::factory()->for($this->outsider)->create(['company_name' => 'Other Team Co']);
        $theirDeal = Deal::factory()->for($this->outsider)->for($theirCustomer)->create(['title' => 'Secret Deal', 'stage' => 'proposal']);

        [, $raw] = $this->issue();
        $this->register($raw)->assertRedirect(route('dashboard', absolute: false));
        $newcomer = User::query()->where('email', 'new@example.com')->sole();
        $this->actingAs($newcomer);

        // Sees the inviter's records in the lists, and not another team's.
        $this->get(route('customers.index'))->assertOk()->assertSee('Acme Rocket Co')->assertDontSee('Other Team Co');
        $this->get(route('deals.index'))->assertOk()->assertSee('Big Deal')->assertDontSee('Secret Deal');

        // Opens and edits them.
        $this->get(route('customers.show', $customer))->assertOk();
        $this->get(route('deals.show', $deal))->assertOk();
        $this->get(route('customers.edit', $customer))->assertOk();

        $this->put(route('customers.update', $customer), ['company_name' => 'Renamed by newcomer', 'status' => 'active'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Renamed by newcomer', $customer->fresh()->company_name);

        $this->put(route('deals.update', $deal), [
            'title' => 'Retitled by newcomer', 'customer_id' => $customer->id, 'value' => 500, 'stage' => 'proposal',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Retitled by newcomer', $deal->fresh()->title);

        // Cannot reach another team's.
        $this->get(route('customers.show', $theirCustomer))->assertForbidden();
        $this->get(route('customers.edit', $theirCustomer))->assertForbidden();
        $this->get(route('deals.show', $theirDeal))->assertForbidden();
        $this->put(route('customers.update', $theirCustomer), ['company_name' => 'Hijacked', 'status' => 'active'])->assertForbidden();
        $this->assertSame('Other Team Co', $theirCustomer->fresh()->company_name);
    }

    public function test_a_team_id_in_the_post_is_ignored(): void
    {
        [, $raw] = $this->issue();

        $this->register($raw, ['team_id' => $this->outsider->team_id]);

        $this->assertSame($this->team->id, User::query()->where('email', 'new@example.com')->sole()->team_id);
    }

    public function test_joining_by_invitation_makes_the_user_a_member(): void
    {
        [, $raw] = $this->issue();

        $this->register($raw)->assertRedirect(route('dashboard', absolute: false));

        $this->assertSame(TeamRole::Member, User::query()->where('email', 'new@example.com')->sole()->role);
    }

    public function test_a_role_in_the_post_is_ignored(): void
    {
        [, $raw] = $this->issue();

        $this->register($raw, ['role' => 'owner'])->assertRedirect(route('dashboard', absolute: false));

        $this->assertSame(TeamRole::Member, User::query()->where('email', 'new@example.com')->sole()->role);
    }

    public function test_a_role_array_in_the_post_is_ignored(): void
    {
        [, $raw] = $this->issue();

        $this->register($raw, ['role' => ['owner']])->assertRedirect(route('dashboard', absolute: false));

        $this->assertSame(TeamRole::Member, User::query()->where('email', 'new@example.com')->sole()->role);
    }

    public function test_an_owner_who_invites_stays_the_teams_only_owner(): void
    {
        $owner = User::factory()->owner()->for($this->team)->create();
        [, $raw] = Invitation::issue($owner, 'For the newcomer');

        $this->register($raw)->assertRedirect(route('dashboard', absolute: false));

        $owners = User::query()
            ->where('team_id', $this->team->id)
            ->where('role', TeamRole::Owner->value)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $this->assertSame([$owner->id], $owners);
    }

    public function test_an_empty_invitation_field_takes_the_ordinary_path(): void
    {
        $teams = Team::query()->count();

        $this->post('/register', $this->fields() + ['invitation' => ''])
            ->assertRedirect(route('dashboard', absolute: false));

        $user = User::query()->where('email', 'new@example.com')->sole();
        $this->assertSame("New Person's team", $user->team->name);
        $this->assertSame($teams + 1, Team::query()->count());
        $this->assertNotSame($this->team->id, $user->team_id);
    }

    // ------------------------------------------------------- used only once

    public function test_the_same_link_used_twice_fails_the_second_time(): void
    {
        [$invitation, $raw] = $this->issue();

        $this->register($raw)->assertRedirect(route('dashboard', absolute: false));
        $first = User::query()->where('email', 'new@example.com')->sole();
        Auth::logout();
        $users = User::query()->count();
        $teams = Team::query()->count();

        $this->register($raw, ['name' => 'Second Person', 'email' => 'second@example.com'])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors('invitation');

        $this->assertSame($users, User::query()->count());
        $this->assertSame($teams, Team::query()->count());
        $this->assertDatabaseMissing('users', ['email' => 'second@example.com']);
        $this->assertSame($first->id, $invitation->fresh()->used_by);
        $this->assertGuest();
    }

    // ------------------------------------------------- the four bad tokens

    public function test_unknown_used_revoked_and_expired_tokens_all_look_the_same_on_get(): void
    {
        $bodies = [];

        foreach ($this->unusableTokens() as $kind => $token) {
            $response = $this->get($this->link($token));

            $response->assertOk()
                ->assertSee('This invitation link is not valid')
                ->assertDontSee('name="password"', false)
                ->assertDontSee('<form', false);
            $response->assertHeader('Referrer-Policy', 'no-referrer');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'), $kind);
            $this->assertStringContainsString('href="'.route('register').'"', $response->getContent(), $kind);

            $bodies[$kind] = $this->normalised($response->getContent());
        }

        $this->assertCount(1, array_unique($bodies), 'the four pages differ');
        $this->assertStringNotContainsString('Acme', reset($bodies), 'the invalid page names the team');
    }

    public function test_unknown_used_revoked_and_expired_tokens_all_fail_the_same_way_on_post(): void
    {
        $users = User::query()->count();
        $teams = Team::query()->count();
        $outcomes = [];

        foreach ($this->unusableTokens() as $kind => $token) {
            $response = $this->register($token, ['email' => "{$kind}@example.com"]);

            // Redirected to the plain register address, so the token is in no
            // Location, with the one message under the invitation key.
            $response->assertRedirect(route('register'))
                ->assertSessionHasErrors(['invitation' => 'This invitation link is not valid.']);
            $outcomes[$kind] = [$response->getStatusCode(), $response->headers->get('Location'), $response->getContent()];
            $this->assertDatabaseMissing('users', ['email' => "{$kind}@example.com"]);
        }

        $this->assertCount(1, array_unique(array_map('json_encode', $outcomes)), 'the four responses differ');
        $this->assertSame($users, User::query()->count());
        $this->assertSame($teams, Team::query()->count());
    }

    public function test_a_failed_post_lands_on_the_same_page_a_bad_link_shows(): void
    {
        $tokens = $this->unusableTokens();
        $bad = $this->normalised($this->get($this->link($tokens['unknown']))->assertOk()->getContent());
        $landings = [];

        foreach ($tokens as $kind => $token) {
            $this->register($token, ['email' => "{$kind}@example.com"])->assertRedirect(route('register'));

            // Only the redirect is asserted above: reading the flashed errors
            // through the response would get in the way of this request.
            $landings[$kind] = $this->normalised($this->get(route('register'))->assertOk()->getContent());
        }

        $this->assertCount(1, array_unique($landings), 'the four landing pages differ');
        $this->assertSame($bad, reset($landings), 'the landing page is not the bad-link page');
        $this->assertStringContainsString('This invitation link is not valid', $bad);
        $this->assertStringNotContainsString('name="password"', $bad);

        // The flash is for one request: asking again shows the ordinary form.
        $this->get(route('register'))->assertOk()->assertSee('name="password"', false);
    }

    public function test_a_forged_or_truncated_token_fails(): void
    {
        [, $raw] = $this->issue();
        $users = User::query()->count();
        $teams = Team::query()->count();

        foreach ([substr($raw, 0, 39), $raw.'x', strrev($raw), strtoupper($raw), str_repeat('z', 40), ' '.$raw.' x'] as $i => $token) {
            $this->register($token, ['email' => "forged{$i}@example.com"])
                ->assertRedirect(route('register'))
                ->assertSessionHasErrors('invitation');
        }

        $this->assertSame($users, User::query()->count());
        $this->assertSame($teams, Team::query()->count());
    }

    public function test_an_array_or_other_non_string_token_is_invalid_and_never_the_solo_path(): void
    {
        [$invitation, $raw] = $this->issue();
        $users = User::query()->count();
        $teams = Team::query()->count();

        // GET: an array in the query, even one holding the valid token.
        foreach (['invitation[]=x', 'invitation[]='.$raw, 'invitation[a][b]='.$raw] as $query) {
            $this->get('/register?'.$query)
                ->assertOk()
                ->assertSee('This invitation link is not valid')
                ->assertDontSee('name="password"', false);
        }

        // POST: the same, and it must not create a team of its own.
        foreach ([['x'], [$raw], ['a' => ['b' => $raw]]] as $i => $token) {
            $this->post('/register', $this->fields(['email' => "array{$i}@example.com"]) + ['invitation' => $token])
                ->assertRedirect(route('register'))
                ->assertSessionHasErrors('invitation');
        }

        $this->assertSame($users, User::query()->count());
        $this->assertSame($teams, Team::query()->count(), 'a solo team was created');
        $this->assertNull($invitation->fresh()->used_at);
    }

    // ------------------------------------------------- when the state moves

    public function test_a_token_revoked_after_the_page_loaded_fails_closed(): void
    {
        [$invitation, $raw] = $this->issue();

        $this->get($this->link($raw))->assertOk()->assertSee('name="password"', false);
        $invitation->forceFill(['revoked_at' => now()])->save();

        $this->register($raw)->assertRedirect(route('register'))->assertSessionHasErrors('invitation');

        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
        $this->assertNull($invitation->fresh()->used_at);
    }

    public function test_the_expiry_boundary(): void
    {
        [$invitation, $raw] = $this->issue();
        $expiresAt = $invitation->fresh()->expires_at;

        // The instant itself is already expired.
        $this->travelTo($expiresAt->copy());
        $this->register($raw)->assertRedirect(route('register'))->assertSessionHasErrors('invitation');
        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);

        // A second earlier it works.
        $this->travelTo($expiresAt->copy()->subSecond());
        $this->register($raw)->assertRedirect(route('dashboard', absolute: false));
        $this->assertDatabaseHas('users', ['email' => 'new@example.com', 'team_id' => $this->team->id]);
    }

    public function test_a_failure_after_the_user_is_created_leaves_the_invitation_unused(): void
    {
        Event::fake([Registered::class]);
        [$invitation, $raw] = $this->issue();
        $users = User::query()->count();
        $teams = Team::query()->count();

        // Fires after the user row is written, inside the transaction.
        User::created(fn () => throw new RuntimeException('late failure'));
        $this->withoutExceptionHandling();

        try {
            $this->register($raw);
            $this->fail('the registration did not fail');
        } catch (RuntimeException $e) {
            $this->assertSame('late failure', $e->getMessage());
        }

        $this->assertSame($users, User::query()->count());
        $this->assertSame($teams, Team::query()->count());
        $fresh = $invitation->fresh();
        $this->assertNull($fresh->used_at);
        $this->assertNull($fresh->used_by);
        $this->assertTrue($fresh->isUsable());
        $this->assertGuest();
        Event::assertNotDispatched(Registered::class);
    }

    public function test_a_signed_in_user_visiting_the_link_is_redirected_and_the_invitation_untouched(): void
    {
        [$invitation, $raw] = $this->issue();

        $response = $this->actingAs($this->outsider)->get($this->link($raw));

        $response->assertRedirect();
        $this->assertStringNotContainsString($raw, (string) $response->headers->get('Location'));

        $users = User::query()->count();
        $this->register($raw)->assertRedirect();
        $this->assertSame($users, User::query()->count());

        $fresh = $invitation->fresh();
        $this->assertNull($fresh->used_at);
        $this->assertNull($fresh->used_by);
        $this->assertTrue($fresh->isUsable());
    }

    // ---------------------------------------------- input that does not pass

    public function test_a_weak_password_creates_nothing_and_shows_the_form_again_with_the_hidden_field(): void
    {
        [$invitation, $raw] = $this->issue();
        $users = User::query()->count();
        $teams = Team::query()->count();

        $response = $this->from($this->link($raw))->register($raw, ['password' => 'abc', 'password_confirmation' => 'abc']);

        $response->assertRedirect($this->link($raw))->assertSessionHasErrors('password');
        $this->assertSame($users, User::query()->count());
        $this->assertSame($teams, Team::query()->count());
        $this->assertNull($invitation->fresh()->used_at);

        $this->get($this->link($raw))
            ->assertOk()
            ->assertSee('<input type="hidden" name="invitation" value="'.$raw.'">', false)
            ->assertSee('You are joining Acme &amp; Sons.', false);
    }

    public function test_a_taken_email_behaves_like_a_weak_password(): void
    {
        [$invitation, $raw] = $this->issue();
        User::factory()->create(['email' => 'taken@example.com']);
        $users = User::query()->count();
        $teams = Team::query()->count();

        $response = $this->from($this->link($raw))->register($raw, ['email' => 'taken@example.com']);

        $response->assertRedirect($this->link($raw))->assertSessionHasErrors('email');
        $this->assertSame($users, User::query()->count());
        $this->assertSame($teams, Team::query()->count());
        $this->assertNull($invitation->fresh()->used_at);

        $this->get($this->link($raw))
            ->assertOk()
            ->assertSee('<input type="hidden" name="invitation" value="'.$raw.'">', false);
    }

    public function test_a_failed_post_does_not_flash_the_token_as_old_input(): void
    {
        [, $raw] = $this->issue();

        $response = $this->from($this->link($raw))->register($raw, ['password' => 'abc', 'password_confirmation' => 'abc']);
        $response->assertSessionHasErrors('password');

        $old = session()->getOldInput();

        // The control: other input is flashed, so the check below can fail.
        $this->assertSame('new@example.com', $old['email'] ?? null);
        $this->assertArrayNotHasKey('invitation', $old);
        $this->assertArrayNotHasKey('password', $old);
        $this->assertStringNotContainsString($raw, json_encode($old));

        // The same for the failure of the invitation itself.
        $this->register(str_repeat('b', 40));
        $this->assertArrayNotHasKey('invitation', session()->getOldInput());
        $this->assertStringNotContainsString(str_repeat('b', 40), json_encode(session()->getOldInput()));
    }

    public function test_opening_the_link_does_not_leave_the_token_in_the_stored_session(): void
    {
        [, $raw] = $this->issue();

        $this->get($this->link($raw))->assertOk();

        // The framework records the full URL of the GET as the previous URL.
        $payload = session()->getHandler()->read(session()->getId());

        $this->assertNotEmpty($payload);
        $this->assertStringNotContainsString($raw, $payload);
        $this->assertStringNotContainsString('invitation=', $payload);
        // The control: the token is in the session once decrypted, so the
        // checks above could have failed.
        $this->assertStringContainsString('invitation='.$raw, Crypt::decrypt($payload));
    }

    // ------------------------------------------------------------- the logs

    public function test_the_token_appears_in_no_log_output(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
            $logged[] = $event->level.' '.$event->message.' '.json_encode($event->context);
        });
        Log::info('capture check');

        [, $raw] = $this->issue();
        $bad = str_repeat('c', 40);

        $this->get($this->link($raw));
        $this->from($this->link($raw))->register($raw, ['password' => 'abc', 'password_confirmation' => 'abc']);
        $this->register($bad, ['email' => 'bad@example.com']);
        $this->get($this->link($bad));
        $this->register($raw);

        $this->assertNotEmpty($logged, 'the log capture caught nothing');
        $this->assertStringContainsString('capture check', $logged[0]);
        foreach ($logged as $entry) {
            $this->assertStringNotContainsString($raw, $entry);
            $this->assertStringNotContainsString($bad, $entry);
            $this->assertStringNotContainsString(hash('sha256', $raw), $entry);
        }
    }

    // ------------------------------------------------------------- the lock

    public function test_accepting_locks_the_invitation_inside_the_transaction(): void
    {
        [$invitation, $raw] = $this->issue();
        $connection = DB::connection();
        $baseLevel = $connection->transactionLevel();

        // SQLite has no row locks and compiles lockForUpdate() to nothing, so
        // a race between two registrations cannot be reproduced here. What can
        // be checked is that the lock is requested, and from inside the
        // transaction, which is what makes MySQL serialise them.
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
                $this->register($raw)->assertRedirect(route('dashboard', absolute: false));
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
                $this->register($raw)->assertRedirect(route('dashboard', absolute: false));
            } finally {
                $recording = false;
            }
        }

        $this->assertNotEmpty($lockLevels, 'the invitation was not locked');
        $this->assertGreaterThan($baseLevel, min($lockLevels), 'the lock was taken outside the transaction');
        $this->assertNotNull($invitation->fresh()->used_at);
    }
}
