<?php

namespace Tests\Feature;

use App\Enums\TeamRole;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Invitation;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use App\Services\LeadConversionService;
use App\Services\MemberRemovalService;
use App\Services\UserDeletionService;
use Closure;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PDOException;
use Tests\TestCase;

/**
 * The four transactions that sit in a known lock cycle run again when the
 * database reports a deadlock: accepting an invitation, converting a lead,
 * deleting an account and removing a member.
 *
 * DatabaseMigrations rather than RefreshDatabase: Laravel only retries a
 * transaction that is not nested, and RefreshDatabase wraps every test in
 * one, so under it these closures would never be run a second time.
 *
 * No database here can be made to deadlock on demand, so the error is thrown
 * from a model event that fires after the closure's last write. By then the
 * first attempt has written everything it is going to, which is what makes
 * the rollback worth checking.
 */
class DeadlockRetryTest extends TestCase
{
    use DatabaseMigrations;

    private const RETRIED = ['begin', 'rollback', 'begin', 'commit'];

    private const GAVE_UP = ['begin', 'rollback', 'begin', 'rollback', 'begin', 'rollback'];

    /** @var list<string> */
    protected array $transactions = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, DB::transactionLevel(), 'these tests must start outside any transaction');
    }

    // ------------------------------------------------------------ helpers

    /**
     * The error MySQL reports to the transaction it rolls back.
     */
    protected function deadlock(): QueryException
    {
        return new QueryException(DB::getDefaultConnection(), 'update', [], new PDOException(
            'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction',
        ));
    }

    protected function duplicateKey(): QueryException
    {
        return new QueryException(DB::getDefaultConnection(), 'insert', [], new PDOException(
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'x' for key 'y'",
        ));
    }

    /**
     * Throw from a model event the first $times it fires.
     *
     * @param  class-string<Model>  $model
     * @param  (Closure(): QueryException)|null  $exception
     */
    protected function failOn(string $model, string $event, int $times, ?Closure $exception = null): void
    {
        $fired = 0;
        $exception ??= fn () => $this->deadlock();

        $model::{$event}(function () use (&$fired, $times, $exception) {
            if (++$fired <= $times) {
                throw $exception();
            }
        });
    }

    /**
     * Log every transaction from here on. Called once the fixtures are
     * built, so only the code under test is in the log.
     */
    protected function recordTransactions(): void
    {
        Event::listen(TransactionBeginning::class, fn () => $this->transactions[] = 'begin');
        Event::listen(TransactionCommitted::class, fn () => $this->transactions[] = 'commit');
        Event::listen(TransactionRolledBack::class, fn () => $this->transactions[] = 'rollback');
    }

    /**
     * Every row of every table these transactions write to, so a before and
     * after compare whole.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    protected function snapshot(): array
    {
        $tables = ['teams', 'users', 'customers', 'contacts', 'leads', 'deals', 'activities', 'invitations'];

        return array_combine($tables, array_map(
            fn (string $table) => DB::table($table)->orderBy('id')->get()->map(fn (object $row) => (array) $row)->all(),
            $tables,
        ));
    }

    /**
     * A customer, a lead, a deal on the customer and an activity on the deal,
     * all owned by the user.
     *
     * @return array{customer: Customer, lead: Lead, deal: Deal, activity: Activity}
     */
    protected function records(User $user): array
    {
        $customer = Customer::factory()->for($user)->create();
        $lead = Lead::factory()->for($user)->create();
        $deal = Deal::factory()->for($user)->for($customer)->create(['stage' => 'proposal']);
        $activity = Activity::factory()->for($user)->for($deal, 'subject')->create();

        return compact('customer', 'lead', 'deal', 'activity');
    }

    // ---------------------------------------------- accepting an invitation

    /**
     * An invitation and the form fields that accept it.
     *
     * @return array{0: Invitation, 1: array<string, string>}
     */
    protected function acceptance(): array
    {
        // The password rule asks the pwned-passwords API about the password.
        Http::fake();

        [$invitation, $token] = Invitation::issue(User::factory()->owner()->create());

        return [$invitation, [
            'name' => 'New Person',
            'email' => 'new@example.com',
            'password' => 'Vx7mQra94Lts',
            'password_confirmation' => 'Vx7mQra94Lts',
            'invitation' => $token,
        ]];
    }

    public function test_accepting_an_invitation_is_retried_after_a_deadlock(): void
    {
        [$invitation, $fields] = $this->acceptance();
        Event::fake([Registered::class]);
        // The invitation is marked used last: by then the user exists.
        $this->failOn(Invitation::class, 'updated', 1);
        $this->recordTransactions();

        $this->post('/register', $fields)->assertRedirect(route('dashboard', absolute: false));

        $this->assertSame(self::RETRIED, $this->transactions);
        $this->assertSame(2, User::count(), 'the first attempt left a user behind');
        $user = User::query()->where('email', 'new@example.com')->sole();
        $this->assertSame([$invitation->team_id, TeamRole::Member], [$user->team_id, $user->role]);
        $invitation->refresh();
        $this->assertSame($user->id, $invitation->used_by);
        $this->assertNotNull($invitation->used_at);
        $this->assertAuthenticatedAs($user);
        Event::assertDispatchedTimes(Registered::class, 1);
    }

    public function test_accepting_an_invitation_gives_up_after_three_deadlocks(): void
    {
        [, $fields] = $this->acceptance();
        Event::fake([Registered::class]);
        $this->failOn(Invitation::class, 'updated', PHP_INT_MAX);
        $before = $this->snapshot();
        $this->recordTransactions();

        // Unhandled, so the failure is not also written to the log.
        $this->withoutExceptionHandling();
        $this->assertThrows(fn () => $this->post('/register', $fields), QueryException::class);

        $this->assertSame(self::GAVE_UP, $this->transactions);
        $this->assertEquals($before, $this->snapshot(), 'a failed acceptance left changes behind');
        $this->assertGuest();
        Event::assertNotDispatched(Registered::class);
    }

    // ------------------------------------------------------ lead conversion

    protected function convert(Lead $lead): Customer
    {
        return app(LeadConversionService::class)->convert($lead, ['title' => 'First deal', 'value' => 100]);
    }

    public function test_converting_a_lead_is_retried_after_a_deadlock(): void
    {
        $lead = Lead::factory()->for(User::factory())->create(['status' => 'qualified']);
        // The lead is marked converted last: by then the customer, the
        // contact and the deal exist.
        $this->failOn(Lead::class, 'updated', 1);
        $this->recordTransactions();

        $customer = $this->convert($lead);

        $this->assertSame(self::RETRIED, $this->transactions);
        $this->assertSame(
            [1, 1, 1],
            [Customer::count(), DB::table('contacts')->count(), Deal::count()],
            'the first attempt left records behind',
        );
        $this->assertTrue($customer->is(Customer::query()->sole()));
        $this->assertTrue($customer->contacts()->sole()->is_primary);
        $this->assertSame(['First deal', $customer->id], [Deal::query()->sole()->title, Deal::query()->sole()->customer_id]);
        $lead->refresh();
        $this->assertSame(['converted', $customer->id], [$lead->status->value, $lead->customer_id]);
        $this->assertNotNull($lead->converted_at);
    }

    public function test_converting_a_lead_gives_up_after_three_deadlocks(): void
    {
        $lead = Lead::factory()->for(User::factory())->create(['status' => 'qualified']);
        $this->failOn(Lead::class, 'updated', PHP_INT_MAX);
        $before = $this->snapshot();
        $this->recordTransactions();

        $this->assertThrows(fn () => $this->convert($lead), QueryException::class);

        $this->assertSame(self::GAVE_UP, $this->transactions);
        $this->assertEquals($before, $this->snapshot(), 'a failed conversion left changes behind');
    }

    // ----------------------------------------------------- account deletion

    /**
     * An owner with records, and the member who would succeed them.
     *
     * @return array{0: User, 1: User, 2: array{customer: Customer, lead: Lead, deal: Deal, activity: Activity}}
     */
    protected function deletion(): array
    {
        $team = Team::factory()->create();
        $owner = User::factory()->owner()->for($team)->create(['created_at' => '2019-01-01 00:00:00']);
        $successor = User::factory()->for($team)->create(['created_at' => '2020-01-01 00:00:00']);

        return [$owner, $successor, $this->records($owner)];
    }

    public function test_deleting_an_account_is_retried_after_a_deadlock(): void
    {
        [$owner, $successor, $records] = $this->deletion();
        // The delete is the last write: by then the records have moved and
        // the successor has been promoted.
        $this->failOn(User::class, 'deleted', 1);
        $this->recordTransactions();

        app(UserDeletionService::class)->delete($owner);

        $this->assertSame(self::RETRIED, $this->transactions);
        $this->assertModelMissing($owner);
        $this->assertSame(TeamRole::Owner, $successor->fresh()->role);

        foreach ($records as $kind => $record) {
            $this->assertSame($successor->id, $record->fresh()->user_id, $kind);
        }
    }

    public function test_deleting_an_account_gives_up_after_three_deadlocks(): void
    {
        [$owner] = $this->deletion();
        $this->failOn(User::class, 'deleted', PHP_INT_MAX);
        $before = $this->snapshot();
        $this->recordTransactions();

        $this->assertThrows(fn () => app(UserDeletionService::class)->delete($owner), QueryException::class);

        $this->assertSame(self::GAVE_UP, $this->transactions);
        $this->assertEquals($before, $this->snapshot(), 'a failed deletion left changes behind');
    }

    // ------------------------------------------------------- member removal

    /**
     * An owner, and a member with records and a pending invitation.
     *
     * @return array{0: User, 1: User, 2: array{customer: Customer, lead: Lead, deal: Deal, activity: Activity}, 3: Invitation}
     */
    protected function removal(): array
    {
        $team = Team::factory()->create();
        $owner = User::factory()->owner()->for($team)->create();
        $target = User::factory()->for($team)->create();

        return [$owner, $target, $this->records($target), Invitation::issue($target)[0]];
    }

    public function test_removing_a_member_is_retried_after_a_deadlock(): void
    {
        [$owner, $target, $records, $invitation] = $this->removal();
        $teams = Team::count();
        // The member's own row is written last: by then their records and
        // invitation are dealt with and their new team exists.
        $this->failOn(User::class, 'updated', 1);
        $this->recordTransactions();

        $removed = app(MemberRemovalService::class)->remove($owner, $target->id);

        $this->assertSame(self::RETRIED, $this->transactions);
        $this->assertSame($teams + 1, Team::count(), 'the first attempt left a team behind');
        $target->refresh();
        $this->assertTrue($removed->is($target));
        $this->assertNotSame($owner->team_id, $target->team_id);
        $this->assertSame(TeamRole::Owner, $target->role);

        foreach ($records as $kind => $record) {
            $record->refresh();
            $this->assertSame([$owner->id, $owner->team_id], [$record->user_id, $record->team_id], $kind);
        }

        $this->assertNotNull($invitation->fresh()->revoked_at);
    }

    public function test_removing_a_member_gives_up_after_three_deadlocks(): void
    {
        [$owner, $target] = $this->removal();
        $this->failOn(User::class, 'updated', PHP_INT_MAX);
        $before = $this->snapshot();
        $this->recordTransactions();

        $this->assertThrows(fn () => app(MemberRemovalService::class)->remove($owner, $target->id), QueryException::class);

        $this->assertSame(self::GAVE_UP, $this->transactions);
        $this->assertEquals($before, $this->snapshot(), 'a failed removal left changes behind');
    }

    // -------------------------------------------------- what is not retried

    public function test_a_query_error_that_is_not_a_deadlock_is_not_retried(): void
    {
        [$owner, $target] = $this->removal();
        $this->failOn(User::class, 'updated', PHP_INT_MAX, fn () => $this->duplicateKey());
        $before = $this->snapshot();
        $this->recordTransactions();

        $this->assertThrows(fn () => app(MemberRemovalService::class)->remove($owner, $target->id), QueryException::class);

        $this->assertSame(['begin', 'rollback'], $this->transactions);
        $this->assertEquals($before, $this->snapshot(), 'a failed removal left changes behind');
    }
}
