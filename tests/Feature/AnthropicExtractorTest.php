<?php

namespace Tests\Feature;

use App\Enums\DealStage;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\User;
use App\Services\MeetingNotes\AnthropicExtractor;
use App\Services\MeetingNotes\ExtractionFailed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class AnthropicExtractorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // No test may reach the real API, whatever it fakes.
        Http::preventStrayRequests();
    }

    protected function extractor(): AnthropicExtractor
    {
        return new AnthropicExtractor(
            apiKey: 'test-key',
            model: 'claude-haiku-4-5',
            timeout: 30,
            connectTimeout: 10,
            maxTokens: 4096,
        );
    }

    protected function deal(): Deal
    {
        $user = User::factory()->create();

        return Deal::factory()
            ->for($user)
            ->for(Customer::factory()->for($user))
            ->create(['stage' => 'prospecting', 'value' => 1000]);
    }

    /**
     * A response shaped the way the API actually returns one. The leading
     * thinking block is deliberate: an Opus model always returns them, so the
     * answer is never reliably content[0] if the model is ever switched.
     */
    protected function fakeAnswer(array $payload, string $stopReason = 'end_turn'): array
    {
        return [
            'content' => [
                ['type' => 'thinking', 'thinking' => ''],
                ['type' => 'text', 'text' => json_encode($payload)],
            ],
            'stop_reason' => $stopReason,
        ];
    }

    public function test_a_well_formed_response_produces_the_expected_suggestions(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response($this->fakeAnswer([
            'stage_changes' => [['to' => 'proposal', 'evidence' => 'sending the proposal Friday']],
            'budget_changes' => [['amount' => 12000, 'evidence' => 'budget is 12k']],
            'next_steps' => [['body' => 'Send the proposal', 'due_at' => '2026-10-09', 'evidence' => 'Friday']],
        ]))]);

        $result = $this->extractor()->extract('Budget is 12k, sending the proposal Friday.', $this->deal());

        $this->assertSame(3, $result->count());

        $this->assertSame(DealStage::Proposal, $result->stageChanges[0]->to);
        $this->assertSame(DealStage::Prospecting, $result->stageChanges[0]->from);
        $this->assertEquals(12000, $result->budgetChanges[0]->amount);
        $this->assertSame('Send the proposal', $result->nextSteps[0]->body);
        $this->assertSame('2026-10-09', $result->nextSteps[0]->dueAt->format('Y-m-d'));

        Http::assertSent(function (Request $request) {
            $body = $request->data();

            return $request->url() === 'https://api.anthropic.com/v1/messages'
                && $request->hasHeader('x-api-key', 'test-key')
                && $request->hasHeader('anthropic-version', '2023-06-01')
                && $body['model'] === 'claude-haiku-4-5'
                && $body['max_tokens'] === 4096;
        });
    }

    public function test_prose_instead_of_json_produces_an_empty_result(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'text', 'text' => "I'm sorry, I couldn't find anything actionable here."]],
            'stop_reason' => 'end_turn',
        ])]);

        $result = $this->extractor()->extract('Chatted about the weather.', $this->deal());

        $this->assertTrue($result->isEmpty());
        $this->assertSame(0, $result->count());
    }

    public function test_an_invalid_stage_is_dropped_but_valid_suggestions_are_kept(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response($this->fakeAnswer([
            'stage_changes' => [
                ['to' => 'not_a_stage', 'evidence' => 'hallucinated'],
                ['to' => 'negotiation', 'evidence' => 'talking terms'],
            ],
            'budget_changes' => [['amount' => 5000, 'evidence' => 'five thousand']],
        ]))]);

        $result = $this->extractor()->extract('Talking terms, five thousand.', $this->deal());

        // The bogus stage is gone; the good one and the budget survive.
        $this->assertCount(1, $result->stageChanges);
        $this->assertSame(DealStage::Negotiation, $result->stageChanges[0]->to);
        $this->assertCount(1, $result->budgetChanges);
        $this->assertSame(2, $result->count());
    }

    public function test_a_timeout_throws_extraction_failed(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        $this->expectException(ExtractionFailed::class);

        $this->extractor()->extract('Some notes.', $this->deal());
    }

    public function test_a_server_error_throws_extraction_failed(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response('', 500)]);

        try {
            $this->extractor()->extract('Some notes.', $this->deal());
            $this->fail('a 500 did not raise ExtractionFailed');
        } catch (ExtractionFailed $e) {
            $this->assertSame(500, $e->status);
            $this->assertSame('http_error', $e->kind);
        }
    }

    public function test_a_failure_log_contains_no_note_text(): void
    {
        $notes = 'Confidential: Acme are unhappy about the renewal price.';

        $captured = [];
        Log::listen(function (MessageLogged $entry) use (&$captured) {
            $captured[] = $entry->message.' '.json_encode($entry->context);
        });

        Http::fake(['api.anthropic.com/*' => Http::response('', 500)]);

        try {
            $this->extractor()->extract($notes, $this->deal());
        } catch (ExtractionFailed) {
            // The log is what is under test, not the exception.
        }

        // Guards the assertion below: it would pass trivially if nothing logged.
        $this->assertNotEmpty($captured, 'the failure was never logged');

        foreach ($captured as $line) {
            $this->assertStringNotContainsString('Confidential', $line);
            $this->assertStringNotContainsString('Acme', $line);
            $this->assertStringNotContainsString('renewal price', $line);
        }
    }

    public function test_the_review_page_renders_an_error_card_rather_than_failing(): void
    {
        config([
            'meeting-notes.extractor' => 'anthropic',
            'services.anthropic.key' => 'test-key',
        ]);

        Http::fake(['api.anthropic.com/*' => Http::response('', 500)]);

        $deal = $this->deal();
        $notes = 'Spoke to their CTO about timelines.';

        $response = $this->actingAs($deal->user)->post(
            route('deals.meeting-notes.review', $deal),
            ['notes' => $notes]
        );

        $response->assertOk();
        $response->assertSee('Suggestions unavailable');
        // The notes come back, so nothing has to be retyped.
        $response->assertSee($notes);
        $response->assertDontSee('Apply selected');

        $this->assertSame(0, $deal->activities()->count());
    }
}
