<?php

namespace Tests\Feature;

use App\Enums\CustomerStatus;
use App\Enums\DealStage;
use App\Enums\LeadStatus;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BulkActionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    // ------------------------------------------------------------ ownership

    public function test_ids_belonging_to_another_user_are_ignored_entirely(): void
    {
        $mine = Customer::factory()->for($this->user)->create(['status' => 'active']);

        $other = User::factory()->create();
        $theirs = Customer::factory()->for($other)->create(['status' => 'active']);

        $this->actingAs($this->user)
            ->post(route('customers.bulk'), [
                'action' => 'deactivate',
                'ids' => [$mine->id, $theirs->id],
            ])
            ->assertRedirect();

        $this->assertSame(CustomerStatus::Inactive, $mine->fresh()->status);
        $this->assertSame(CustomerStatus::Active, $theirs->fresh()->status, "another user's record was modified");

        // Reported as one, because the foreign id was never this user's business.
        $this->assertSame('Updated 1 customer.', session('success'));
    }

    public function test_another_users_records_cannot_be_deleted(): void
    {
        $other = User::factory()->create();
        $theirs = Customer::factory()->for($other)->create();

        $this->actingAs($this->user)
            ->post(route('customers.bulk'), ['action' => 'delete', 'ids' => [$theirs->id]]);

        $this->assertDatabaseHas('customers', ['id' => $theirs->id]);
    }

    // ------------------------------------------------------- policy skipping

    public function test_a_converted_lead_is_skipped_and_reported(): void
    {
        $open = Lead::factory()->for($this->user)->create(['status' => 'new']);
        $converted = Lead::factory()->for($this->user)->create(['status' => 'converted']);

        $this->actingAs($this->user)->post(route('leads.bulk'), [
            'action' => 'contacted',
            'ids' => [$open->id, $converted->id],
        ]);

        $this->assertSame(LeadStatus::Contacted, $open->fresh()->status);
        $this->assertSame(LeadStatus::Converted, $converted->fresh()->status);
        $this->assertSame(
            'Updated 1 lead. 1 was skipped because they have already been converted.',
            session('error')
        );
    }

    public function test_a_won_deal_is_skipped_on_a_stage_change_and_reported(): void
    {
        $customer = Customer::factory()->for($this->user)->create();

        $open = Deal::factory()->for($this->user)->for($customer)->create(['stage' => 'proposal']);
        $won = Deal::factory()->for($this->user)->for($customer)->create(['stage' => 'won']);
        $lost = Deal::factory()->for($this->user)->for($customer)->create(['stage' => 'lost']);

        $this->actingAs($this->user)->post(route('deals.bulk'), [
            'action' => 'stage',
            'stage' => 'negotiation',
            'ids' => [$open->id, $won->id, $lost->id],
        ]);

        $this->assertSame(DealStage::Negotiation, $open->fresh()->stage);
        $this->assertSame(DealStage::Won, $won->fresh()->stage);
        $this->assertSame(DealStage::Lost, $lost->fresh()->stage);
        $this->assertSame(
            'Updated 1 deal. 2 were skipped because they are already closed.',
            session('error')
        );
    }

    public function test_when_every_record_is_skipped_it_says_so(): void
    {
        $won = Deal::factory()->for($this->user)
            ->for(Customer::factory()->for($this->user))
            ->create(['stage' => 'won']);

        $this->actingAs($this->user)->post(route('deals.bulk'), [
            'action' => 'stage', 'stage' => 'proposal', 'ids' => [$won->id],
        ]);

        $this->assertSame('No deals were updated. 1 was skipped because they are already closed.', session('error'));
    }

    // ------------------------------------------------------------- outcomes

    public function test_a_stage_change_stamps_the_stage_clock(): void
    {
        $deal = Deal::factory()->for($this->user)->for(Customer::factory()->for($this->user))
            ->create(['stage' => 'proposal', 'created_at' => now()->subDays(40)]);

        $this->actingAs($this->user)->post(route('deals.bulk'), [
            'action' => 'stage', 'stage' => 'negotiation', 'ids' => [$deal->id],
        ]);

        // A mass update fires no observer, so the controller must do this.
        $this->assertTrue($deal->fresh()->stage_changed_at->isToday());
    }

    public function test_moving_deals_to_a_closed_stage_records_the_close_date(): void
    {
        $deal = Deal::factory()->for($this->user)->for(Customer::factory()->for($this->user))
            ->create(['stage' => 'proposal']);

        $this->actingAs($this->user)->post(route('deals.bulk'), [
            'action' => 'stage', 'stage' => 'won', 'ids' => [$deal->id],
        ]);

        $this->assertTrue($deal->fresh()->closed_at->isToday());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function stageMoves(): array
    {
        return [
            'open to open' => ['proposal', 'negotiation'],
            'open to closed' => ['proposal', 'won'],
            'onto the stage it is already in' => ['proposal', 'proposal'],
        ];
    }

    #[DataProvider('stageMoves')]
    public function test_bulk_and_single_stage_changes_leave_identical_state(string $from, string $to): void
    {
        $customer = Customer::factory()->for($this->user)->create();
        $history = [
            'stage' => $from,
            'created_at' => now()->subDays(40),
            'updated_at' => now()->subDays(40),
            'stage_changed_at' => now()->subDays(20),
        ];

        $single = Deal::factory()->for($this->user)->for($customer)->create($history);
        $bulk = Deal::factory()->for($this->user)->for($customer)->create($history);

        $this->freezeTime();

        $this->actingAs($this->user)->patch(route('deals.stage', $single), ['stage' => $to]);
        $this->actingAs($this->user)->post(route('deals.bulk'), [
            'action' => 'stage', 'stage' => $to, 'ids' => [$bulk->id],
        ]);

        $this->assertSame($to, $single->fresh()->stage->value);

        $columns = ['stage', 'stage_changed_at', 'closed_at', 'updated_at'];
        $this->assertEquals($single->fresh()->only($columns), $bulk->fresh()->only($columns));
    }

    public function test_bulk_delete_takes_the_activities_with_it(): void
    {
        $customer = Customer::factory()->for($this->user)->create();
        $deal = Deal::factory()->for($this->user)->for($customer)->create();

        Activity::factory()->for($this->user)->for($customer, 'subject')->create();
        Activity::factory()->for($this->user)->for($deal, 'subject')->create();

        $this->assertDatabaseCount('activities', 2);

        $this->actingAs($this->user)
            ->post(route('customers.bulk'), ['action' => 'delete', 'ids' => [$customer->id]]);

        // A mass delete fires no observer, so the cleanup happens in the
        // controller. Without it these rows would be orphaned.
        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('deals', 0);
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_an_empty_selection_is_handled_gracefully(): void
    {
        $customer = Customer::factory()->for($this->user)->create(['status' => 'active']);

        $this->actingAs($this->user)
            ->post(route('customers.bulk'), ['action' => 'deactivate', 'ids' => []])
            ->assertRedirect();

        $this->assertSame('Nothing was selected.', session('error'));
        $this->assertSame(CustomerStatus::Active, $customer->fresh()->status);
    }

    public function test_a_missing_ids_key_is_handled_gracefully(): void
    {
        $this->actingAs($this->user)
            ->post(route('customers.bulk'), ['action' => 'deactivate'])
            ->assertRedirect();

        $this->assertSame('Nothing was selected.', session('error'));
    }

    public function test_an_unknown_action_is_rejected(): void
    {
        $customer = Customer::factory()->for($this->user)->create(['status' => 'active']);

        $this->actingAs($this->user)
            ->post(route('customers.bulk'), ['action' => 'destroy_everything', 'ids' => [$customer->id]])
            ->assertSessionHasErrors('action');

        $this->assertSame(CustomerStatus::Active, $customer->fresh()->status);
    }

    public function test_a_stage_change_without_a_stage_is_rejected(): void
    {
        $deal = Deal::factory()->for($this->user)->for(Customer::factory()->for($this->user))
            ->create(['stage' => 'proposal']);

        $this->actingAs($this->user)
            ->post(route('deals.bulk'), ['action' => 'stage', 'ids' => [$deal->id]]);

        $this->assertSame('Choose a stage to move the deals to.', session('error'));
        $this->assertSame(DealStage::Proposal, $deal->fresh()->stage);
    }

    public function test_bulk_actions_require_authentication(): void
    {
        $this->post(route('customers.bulk'), ['action' => 'deactivate', 'ids' => [1]])
            ->assertRedirect(route('login'));
    }

    // ------------------------------------------------------------ efficiency

    public function test_the_query_count_does_not_scale_with_the_number_selected(): void
    {
        $customer = Customer::factory()->for($this->user)->create();
        $this->actingAs($this->user);

        $measure = function (int $count) use ($customer): int {
            Deal::query()->delete();

            $ids = [];
            for ($i = 0; $i < $count; $i++) {
                $ids[] = Deal::factory()->for($this->user)->for($customer)
                    ->create(['stage' => 'proposal'])->id;
            }

            $this->app->forgetScopedInstances();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->post(route('deals.bulk'), ['action' => 'stage', 'stage' => 'negotiation', 'ids' => $ids]);
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        $this->assertSame($measure(2), $measure(20), 'the bulk update runs a query per record');
    }
}
