<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\User;
use App\Services\MeetingNotes\ExtractionResult;
use App\Services\MeetingNotes\MeetingNotesExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeetingNotesTest extends TestCase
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
            ]);
    }

    public function test_reviewing_notes_changes_nothing_on_the_deal(): void
    {
        $user = User::factory()->create();
        $deal = $this->dealFor($user);

        // Wording the stub extractor reacts to, so the assertions below are
        // about suggestions being withheld rather than never made.
        $response = $this->actingAs($user)->post(route('deals.meeting-notes.review', $deal), [
            'notes' => 'Great call. They want to close this quarter. Budget: $5,000.',
        ]);

        $response->assertOk();
        $response->assertViewIs('deals.meeting-notes.review');

        // Guards the test itself: "nothing changed" would pass trivially if
        // the extractor had produced nothing to change.
        $this->assertGreaterThan(0, $response->viewData('result')->count());

        $deal->refresh();

        $this->assertSame('prospecting', $deal->stage->value);
        $this->assertEquals(1000, $deal->value);
        $this->assertSame(0, $deal->activities()->count());
    }

    public function test_another_users_deal_cannot_be_reviewed(): void
    {
        $user = User::factory()->create();
        $othersDeal = $this->dealFor(User::factory()->create());

        $response = $this->actingAs($user)->post(route('deals.meeting-notes.review', $othersDeal), [
            'notes' => 'Trying to read someone elses call notes.',
        ]);

        $response->assertForbidden();
    }

    public function test_notes_are_required(): void
    {
        $user = User::factory()->create();
        $deal = $this->dealFor($user);

        $response = $this->actingAs($user)->post(route('deals.meeting-notes.review', $deal), [
            'notes' => '',
        ]);

        $response->assertSessionHasErrors('notes');
    }

    public function test_a_result_with_no_suggestions_renders_a_message(): void
    {
        $user = User::factory()->create();
        $deal = $this->dealFor($user);

        // The stub always offers a follow-up, so the empty branch needs an
        // extractor that finds nothing. This also proves the container
        // binding is what the controller resolves.
        $this->swap(MeetingNotesExtractor::class, new class implements MeetingNotesExtractor
        {
            public function extract(string $notes, Deal $deal): ExtractionResult
            {
                return new ExtractionResult;
            }
        });

        $response = $this->actingAs($user)->post(route('deals.meeting-notes.review', $deal), [
            'notes' => 'Nothing actionable in here.',
        ]);

        $response->assertOk();
        $this->assertTrue($response->viewData('result')->isEmpty());
        $response->assertSee('No suggestions');
        $response->assertDontSee('Apply selected');
    }

    public function test_notes_longer_than_the_cap_are_rejected(): void
    {
        $user = User::factory()->create();
        $deal = $this->dealFor($user);

        $response = $this->actingAs($user)->post(route('deals.meeting-notes.review', $deal), [
            'notes' => str_repeat('a', config('meeting-notes.max_notes_length') + 1),
        ]);

        $response->assertSessionHasErrors('notes');
    }
}
