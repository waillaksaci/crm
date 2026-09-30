<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Enums\DealHealth;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApplyMeetingNotesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A deal owned by $user, with a customer owned by the same user — the
     * DealObserver refuses any other combination.
     */
    protected function dealFor(User $user, array $attributes = []): Deal
    {
        return Deal::factory()
            ->for($user)
            ->for(Customer::factory()->for($user))
            ->create($attributes + [
                'stage' => 'prospecting',
                'value' => 1000,
                // Far enough out that the "closing soon while early" health
                // signal stays quiet and cannot skew the health assertions.
                'expected_close_date' => now()->addDays(60)->format('Y-m-d'),
            ]);
    }

    /**
     * The hidden fields the review view carries, as the user would have seen
     * them, plus whatever the test is actually exercising.
     */
    protected function payload(Deal $deal, array $overrides = []): array
    {
        return array_replace([
            'notes' => 'Spoke to their CTO. Budget: $5,000.',
            'seen_stage' => $deal->stage->value,
            'seen_stage_changed_at' => $deal->stage_changed_at?->toIso8601String(),
        ], $overrides);
    }

    public function test_only_accepted_suggestions_are_written(): void
    {
        $user = User::factory()->create();
        $deal = $this->dealFor($user);

        $response = $this->actingAs($user)->post(
            route('deals.meeting-notes.apply', $deal),
            $this->payload($deal, [
                'stage_changes' => [['accepted' => '1', 'to' => 'proposal']],
                // No accepted key: the box was left unchecked, but the inputs
                // still submit their values.
                'budget_changes' => [['amount' => '5000']],
                'next_steps' => [['body' => 'Call back', 'due_at' => now()->addDays(3)->format('Y-m-d')]],
            ])
        );

        $response->assertRedirect(route('deals.show', $deal));

        $deal->refresh();

        $this->assertSame('proposal', $deal->stage->value);
        $this->assertEquals(1000, $deal->value);

        // Only the notes themselves; the unchecked next step was not created.
        $this->assertSame(1, $deal->activities()->count());
        $this->assertSame(ActivityType::Meeting, $deal->activities()->sole()->type);
    }

    public function test_an_edited_value_is_used_rather_than_the_suggested_one(): void
    {
        $user = User::factory()->create();
        $deal = $this->dealFor($user);

        $this->actingAs($user)->post(
            route('deals.meeting-notes.apply', $deal),
            $this->payload($deal, [
                'budget_changes' => [['accepted' => '1', 'amount' => '7777.77']],
            ])
        );

        $this->assertEquals(7777.77, $deal->refresh()->value);
    }

    public function test_a_stale_stage_change_is_skipped_while_the_rest_applies(): void
    {
        $user = User::factory()->create();
        $deal = $this->dealFor($user);

        // What the user saw when they asked for suggestions.
        $seen = $this->payload($deal);

        // Meanwhile, in another tab.
        $deal->update(['stage' => 'qualification']);

        $response = $this->actingAs($user)->post(
            route('deals.meeting-notes.apply', $deal),
            $seen + [
                'stage_changes' => [['accepted' => '1', 'to' => 'proposal']],
                'budget_changes' => [['accepted' => '1', 'amount' => '4200']],
            ]
        );

        $response->assertRedirect(route('deals.show', $deal));
        $response->assertSessionHas('error');

        $deal->refresh();

        // The stage the other tab set, not the one the suggestion wanted.
        $this->assertSame('qualification', $deal->stage->value);
        $this->assertEquals(4200, $deal->value);
        $this->assertStringContainsString('moved since you reviewed it', session('error'));
    }

    public function test_a_won_deal_refuses_an_accepted_stage_change(): void
    {
        $user = User::factory()->create();
        $deal = $this->dealFor($user, ['stage' => 'won']);

        $response = $this->actingAs($user)->post(
            route('deals.meeting-notes.apply', $deal),
            $this->payload($deal, [
                'stage_changes' => [['accepted' => '1', 'to' => 'lost']],
            ])
        );

        $response->assertForbidden();

        $this->assertSame('won', $deal->refresh()->stage->value);
        // The whole apply is one transaction, so the notes rolled back too.
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_another_users_deal_cannot_be_applied_to(): void
    {
        $user = User::factory()->create();
        $othersDeal = $this->dealFor(User::factory()->create());

        $response = $this->actingAs($user)->post(
            route('deals.meeting-notes.apply', $othersDeal),
            $this->payload($othersDeal, [
                'budget_changes' => [['accepted' => '1', 'amount' => '1']],
            ])
        );

        $response->assertForbidden();

        $this->assertEquals(1000, $othersDeal->refresh()->value);
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_an_invalid_stage_value_fails_validation(): void
    {
        $user = User::factory()->create();
        $deal = $this->dealFor($user);

        $response = $this->actingAs($user)->post(
            route('deals.meeting-notes.apply', $deal),
            $this->payload($deal, [
                'stage_changes' => [['accepted' => '1', 'to' => 'not_a_stage']],
            ])
        );

        $response->assertSessionHasErrors('stage_changes.0.to');

        $this->assertSame('prospecting', $deal->refresh()->stage->value);
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_an_accepted_row_with_a_blank_field_fails_validation(): void
    {
        $user = User::factory()->create();
        $deal = $this->dealFor($user);

        $response = $this->actingAs($user)->post(
            route('deals.meeting-notes.apply', $deal),
            $this->payload($deal, [
                'next_steps' => [['accepted' => '1', 'body' => '']],
            ])
        );

        $response->assertSessionHasErrors('next_steps.0.body');
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_a_blank_field_in_an_unaccepted_row_is_not_an_error(): void
    {
        $user = User::factory()->create();
        $deal = $this->dealFor($user);

        // The user cleared a field and then unticked the row. Nothing is being
        // asked of it, so it should not be theirs to fix.
        $response = $this->actingAs($user)->post(
            route('deals.meeting-notes.apply', $deal),
            $this->payload($deal, [
                'next_steps' => [['body' => '']],
                'budget_changes' => [['amount' => '']],
                'stage_changes' => [['to' => '']],
            ])
        );

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('deals.show', $deal));
        $this->assertSame(1, $deal->activities()->count());
    }

    public function test_the_notes_are_logged_even_when_nothing_is_accepted(): void
    {
        $user = User::factory()->create();
        $deal = $this->dealFor($user);

        $response = $this->actingAs($user)->post(
            route('deals.meeting-notes.apply', $deal),
            $this->payload($deal, ['notes' => 'Just writing up the call.'])
        );

        $response->assertRedirect(route('deals.show', $deal));
        // Logging notes and ticking nothing is a success, not a failed apply.
        $response->assertSessionHas('success');

        $activity = $deal->activities()->sole();

        $this->assertSame('Just writing up the call.', $activity->body);
        $this->assertSame(ActivityType::Meeting, $activity->type);
        $this->assertSame($user->id, $activity->user_id);

        // Nothing on the deal itself moved.
        $this->assertSame('prospecting', $deal->refresh()->stage->value);
        $this->assertEquals(1000, $deal->value);
    }

    public function test_applying_a_next_step_improves_the_deals_health(): void
    {
        $user = User::factory()->create();
        $deal = $this->dealFor($user);

        // Nothing scheduled, so the deal is already carrying a signal.
        $this->assertSame(DealHealth::AtRisk, $deal->loadAggregatesForHealth()->healthScore());

        $this->actingAs($user)->post(
            route('deals.meeting-notes.apply', $deal),
            $this->payload($deal, [
                'next_steps' => [[
                    'accepted' => '1',
                    'body' => 'Send the proposal',
                    'due_at' => now()->addDays(3)->format('Y-m-d'),
                ]],
            ])
        );

        // A fresh instance: healthSignals() memoises per model.
        $fresh = Deal::query()->findOrFail($deal->id)->loadAggregatesForHealth();

        $this->assertSame(DealHealth::Healthy, $fresh->healthScore());
        $this->assertTrue($deal->activities()->pending()->exists());
    }
}
