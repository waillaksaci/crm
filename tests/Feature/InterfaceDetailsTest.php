<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The small things the interface says without being asked: where a deal sits
 * in the pipeline, which colour a bar or a dot takes, what stays hidden until
 * asked for, and what an error page admits to. All through rendered markup.
 */
class InterfaceDetailsTest extends TestCase
{
    use RefreshDatabase;

    private const STAGES = ['Prospecting', 'Qualification', 'Proposal', 'Negotiation', 'Won', 'Lost'];

    private User $user;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        // Older than this month, so it never counts as a new customer.
        $this->customer = Customer::factory()->for($this->user)->create(['created_at' => now()->subMonths(2)]);
    }

    /**
     * The close date is pinned far out so a deal never lands in the
     * closing-soon list by accident; the factory spreads it over six months.
     */
    private function deal(array $attributes = []): Deal
    {
        return Deal::factory()->for($this->user)->for($this->customer)->create(array_merge([
            'stage' => 'proposal',
            'expected_close_date' => now()->addMonths(6)->toDateString(),
        ], $attributes));
    }

    private function dashboard(): string
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($this->user)->get(route('dashboard'))->assertOk()->getContent();
    }

    /** The part of a page from one piece of text up to the next. */
    private function between(string $html, string $from, string $to): string
    {
        $start = strpos($html, $from);
        $this->assertNotFalse($start, "\"{$from}\" is not on the page");

        $end = strpos($html, $to, $start);
        $this->assertNotFalse($end, "\"{$to}\" does not follow \"{$from}\"");

        return substr($html, $start, $end - $start);
    }

    // ---------------------------------------------------------- stage track

    /**
     * The track on a deal's page, one entry per step in the order drawn:
     * its label, whether it is marked current, the note read out for it and
     * the classes on its bar.
     *
     * @return list<array{label: string, current: bool, note: ?string, bar: string}>
     */
    private function track(Deal $deal): array
    {
        $html = $this->actingAs($this->user)->get(route('deals.show', $deal))->assertOk()->getContent();

        $this->assertSame(1, preg_match('#<ol aria-label="Deal stage".*?</ol>#s', $html, $track), 'no stage track on the deal page');

        preg_match_all(
            '#<li([^>]*)>\s*<span class="([^"]*)"></span>\s*<span class="[^"]*">\s*(\w+)\s*(?:<span class="sr-only">([^<]*)</span>)?#s',
            $track[0],
            $steps,
            PREG_SET_ORDER,
        );

        return array_map(fn (array $step) => [
            'label' => $step[3],
            'current' => str_contains($step[1], 'aria-current="step"'),
            'note' => $step[4] ?? null,
            'bar' => $step[2],
        ], $steps);
    }

    public function test_the_stage_track_marks_exactly_the_current_stage(): void
    {
        $steps = $this->track($this->deal(['stage' => 'proposal']));

        $this->assertSame(self::STAGES, array_column($steps, 'label'), 'the six stages, in order');
        $this->assertSame(
            ['Proposal'],
            array_column(array_filter($steps, fn (array $step) => $step['current']), 'label'),
            'aria-current="step" belongs on the current stage and nowhere else',
        );
    }

    public function test_stages_before_the_current_one_are_passed_and_later_ones_not_reached(): void
    {
        $notes = array_column($this->track($this->deal(['stage' => 'proposal'])), 'note', 'label');

        $this->assertSame([
            'Prospecting' => '(passed)',
            'Qualification' => '(passed)',
            'Proposal' => null,
            'Negotiation' => '(not reached)',
            'Won' => '(not reached)',
            'Lost' => '(not reached)',
        ], $notes);
    }

    public function test_a_lost_deal_did_not_pass_through_won(): void
    {
        $steps = $this->track($this->deal(['stage' => 'lost']));

        $this->assertSame([
            'Prospecting' => '(passed)',
            'Qualification' => '(passed)',
            'Proposal' => '(passed)',
            'Negotiation' => '(passed)',
            'Won' => '(not reached)',
            'Lost' => null,
        ], array_column($steps, 'note', 'label'));

        $this->assertTrue($steps[5]['current'], 'Lost is the current step');
        $this->assertStringContainsString('bg-muted dark:bg-muted-dark', $steps[5]['bar'], 'a lost deal ends in muted');
        $this->assertStringNotContainsString('bg-', $steps[4]['bar'], 'Won is outlined on a lost deal, not filled');
    }

    public function test_a_won_deal_fills_its_track_in_success(): void
    {
        $steps = $this->track($this->deal(['stage' => 'won']));

        foreach (array_slice($steps, 0, 5) as $step) {
            $this->assertStringContainsString('bg-success dark:bg-success-dark', $step['bar'], "{$step['label']} on a won deal");
        }

        $this->assertTrue($steps[4]['current'], 'Won is the current step');
        $this->assertStringNotContainsString('bg-', $steps[5]['bar'], 'Lost is outlined on a won deal');
    }

    // -------------------------------------------------------- pipeline bars

    public function test_the_pipeline_bars_colour_the_two_endings_apart_from_open_stages(): void
    {
        foreach (['proposal', 'won', 'lost'] as $stage) {
            $this->deal(['stage' => $stage, 'value' => 1000]);
        }

        $card = $this->between($this->dashboard(), 'Pipeline by Stage', 'Recent Activity');

        preg_match_all('#<span class="w-24 shrink-0 text-sm[^"]*">(\w+)</span>.*?<div class="h-full rounded ([^"]*)"#s', $card, $bars, PREG_SET_ORDER);
        $fills = array_column($bars, 2, 1);

        $this->assertSame(self::STAGES, array_keys($fills), 'one bar per stage');
        $this->assertSame('bg-success dark:bg-success-dark', $fills['Won']);
        $this->assertSame('bg-muted dark:bg-muted-dark', $fills['Lost']);
        $this->assertSame('bg-primary dark:bg-primary-dark', $fills['Proposal']);
    }

    // ------------------------------------------------------ needs attention

    /**
     * The panel's list items in the order drawn: the classes on the dot, the
     * item's text, and whether it waits behind the "Show all" button.
     *
     * @return list<array{dot: string, text: string, extra: bool}>
     */
    private function attentionItems(string $panel): array
    {
        preg_match_all('#<li\b([^>]*)>\s*<span class="([^"]*)"></span>(.*?)</li>#s', $panel, $items, PREG_SET_ORDER);

        return array_map(fn (array $item) => [
            'dot' => $item[2],
            'text' => trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($item[3]), ENT_QUOTES | ENT_HTML5))),
            'extra' => str_contains($item[1], 'x-show="expanded"'),
        ], $items);
    }

    private function attentionPanel(): string
    {
        return $this->between($this->dashboard(), 'Needs attention', 'Pipeline by Stage');
    }

    /** Open deals nobody has logged anything on, biggest first. */
    private function staleDeals(int $count): void
    {
        foreach (range(1, $count) as $number) {
            $this->deal([
                'title' => sprintf('Stale deal %02d', $number),
                'value' => 100000 - $number * 1000,
            ]);
        }
    }

    public function test_an_overdue_follow_up_takes_the_error_dot_and_a_stale_deal_the_warning_dot(): void
    {
        Activity::factory()->for($this->user)->for($this->customer, 'subject')->create([
            'created_at' => now()->subDays(5),
            'due_at' => now()->subDays(3),
        ]);
        $this->deal(['title' => 'Gone quiet']);

        $items = $this->attentionItems($this->attentionPanel());

        $this->assertCount(2, $items);

        $this->assertStringContainsString('follow-up overdue by 3 days', $items[0]['text']);
        $this->assertStringContainsString('bg-error dark:bg-error-dark', $items[0]['dot']);

        $this->assertStringContainsString('Gone quiet', $items[1]['text']);
        $this->assertStringContainsString('no activity ever logged', $items[1]['text']);
        $this->assertStringContainsString('bg-warning dark:bg-warning-dark', $items[1]['dot']);
        $this->assertStringNotContainsString('bg-error', $items[1]['dot']);
    }

    public function test_items_beyond_the_eighth_wait_behind_a_show_all_button(): void
    {
        $this->staleDeals(10);

        $panel = $this->attentionPanel();
        $items = $this->attentionItems($panel);

        // All ten are in the page, so the list is whole without JavaScript.
        $this->assertCount(10, $items);
        foreach ($items as $index => $item) {
            $this->assertStringContainsString(sprintf('Stale deal %02d', $index + 1), $item['text']);
        }

        // Only the ninth and tenth are held back, each by its own x-show.
        $this->assertSame(
            [false, false, false, false, false, false, false, false, true, true],
            array_column($items, 'extra'),
        );

        $this->assertSame(1, preg_match('#<button\b([^>]*)>\s*Show all 10\s*</button>#s', $panel, $button), 'no "Show all 10" button');
        $this->assertStringContainsString('aria-expanded="false"', $button[1]);
        $this->assertStringContainsString(':aria-expanded="expanded.toString()"', $button[1]);
        $this->assertStringContainsString("'Show fewer'", $button[1], 'the button names its other state');

        // The button only works with Alpine, so it stays hidden without it.
        $this->assertStringContainsString('x-cloak', $button[1]);
    }

    public function test_eight_items_need_no_button(): void
    {
        $this->staleDeals(8);

        $panel = $this->attentionPanel();
        $items = $this->attentionItems($panel);

        $this->assertCount(8, $items);
        $this->assertNotContains(true, array_column($items, 'extra'), 'nothing is held back');
        $this->assertStringNotContainsString('<button', $panel);
        $this->assertStringNotContainsString('Show all', $panel);
    }

    public function test_the_header_counts_the_items_listed_when_more_follow_ups_are_overdue_than_fit(): void
    {
        // Eleven are overdue and the panel lists eight of them.
        Activity::factory()->for($this->user)->for($this->customer, 'subject')->count(11)->create([
            'created_at' => now()->subDays(5),
            'due_at' => now()->subDays(3),
        ]);
        $this->deal(['title' => 'Gone quiet']);

        $panel = $this->attentionPanel();
        $items = $this->attentionItems($panel);

        $this->assertSame(1, preg_match('#(\d+) things? needs? attention#', $panel, $header), 'no count in the panel header');

        $this->assertCount(9, $items, 'eight follow-ups and the stale deal');
        $this->assertSame(count($items), (int) $header[1], 'the header promises exactly what the list holds');
        $this->assertSame(1, preg_match('#<button\b[^>]*>\s*Show all 9\s*</button>#s', $panel), '"Show all" names the same number');
    }

    // ---------------------------------------------------------------- trend

    /** The Customers tile, which is where the customer trend is drawn. */
    private function customersTile(): string
    {
        return $this->between($this->dashboard(), 'Customers</p>', 'Open Pipeline');
    }

    public function test_a_change_of_zero_shows_no_trend(): void
    {
        // The only customer predates this month: 1 before, 1 now, 0.0%.
        $tile = $this->customersTile();

        $this->assertStringNotContainsString('%', $tile);
        $this->assertStringNotContainsString('↑', $tile);
        $this->assertStringNotContainsString('↓', $tile);
    }

    public function test_a_positive_change_shows_its_trend(): void
    {
        Customer::factory()->for($this->user)->count(3)->create(['created_at' => now()->subMonths(2)]);
        Customer::factory()->for($this->user)->create(['created_at' => now()]);

        // Four before this month and five now.
        $tile = $this->customersTile();

        $this->assertStringContainsString('+25.0%', $tile);
        $this->assertStringContainsString('↑', $tile);
    }

    // ------------------------------------------------------ initials avatar

    private function avatar(string $name): string
    {
        return trim(Blade::render('<x-initials-avatar :name="$name" />', ['name' => $name]));
    }

    public function test_the_avatar_takes_one_letter_from_a_single_name(): void
    {
        $avatar = $this->avatar('Ada');

        $this->assertSame('A', trim(strip_tags($avatar)));
        $this->assertStringContainsString('aria-hidden="true"', $avatar);
    }

    public function test_the_avatar_takes_the_first_and_last_initials_of_a_longer_name(): void
    {
        $this->assertSame('AL', trim(strip_tags($this->avatar('Ada King Lovelace'))));
    }

    public function test_an_empty_name_renders_no_avatar(): void
    {
        $this->assertSame('', $this->avatar(''));
        $this->assertSame('', $this->avatar('   '));
    }

    // ---------------------------------------------------------- deal header

    public function test_the_deal_title_is_also_a_title_attribute_for_when_it_truncates(): void
    {
        $deal = $this->deal(['title' => 'Acme & Sons renewal']);

        $html = $this->actingAs($this->user)->get(route('deals.show', $deal))->assertOk()->getContent();

        $this->assertSame(
            1,
            preg_match('#<h2\b[^>]*\stitle="Acme &amp; Sons renewal"[^>]*>\s*Acme &amp; Sons renewal\s*</h2>#', $html),
            'the h2 does not carry the deal title as its title attribute',
        );
    }

    // ---------------------------------------------------------- error pages

    /** What every error page shows, and what none may. */
    private function assertPlainErrorPage(string $html, string $sentence): void
    {
        $this->assertSame(1, preg_match('#<h1\b[^>]*>(.*?)</h1>#s', $html, $heading), 'an error page has one sentence, as its h1');
        $this->assertSame($sentence, trim($heading[1]));

        // The brand mark, as drawn by the brand-mark component.
        $this->assertStringContainsString('<rect width="32" height="32" rx="7"', $html);

        foreach (['Exception', 'Stack trace', 'vendor/', '.php', $this->user->email, $this->user->name] as $leak) {
            $this->assertStringNotContainsString($leak, $html, "an error page must not show \"{$leak}\"");
        }
    }

    public function test_a_missing_url_gets_the_not_found_page_and_a_guest_is_sent_to_log_in(): void
    {
        $html = $this->get('/no/such/page')->assertNotFound()->getContent();

        $this->assertPlainErrorPage($html, 'This page could not be found.');
        $this->assertStringContainsString('href="'.route('login').'"', $html);
        $this->assertStringNotContainsString(route('dashboard'), $html);
    }

    public function test_a_denied_action_gets_the_no_access_page_with_a_way_back_to_the_dashboard(): void
    {
        // A closed deal's stage cannot be changed, even by its own team.
        $won = $this->deal(['stage' => 'won']);

        $html = $this->actingAs($this->user)
            ->patch(route('deals.stage', $won), ['stage' => 'negotiation'])
            ->assertForbidden()
            ->getContent();

        $this->assertPlainErrorPage($html, 'You do not have access to this page.');
        $this->assertStringContainsString('href="'.route('dashboard').'"', $html);
    }

    // -------------------------------------------------------- members page

    /**
     * Whatever sits between the end of the members table and the end of its
     * card: nothing when there is one page, the pagination strip otherwise.
     */
    private function afterMembersTable(int $members): string
    {
        $team = Team::factory()->create();
        $owner = User::factory()->owner()->for($team)->create();
        User::factory()->count($members - 1)->for($team)->create();

        $html = $this->actingAs($owner)->get(route('team.members.index'))->assertOk()->getContent();

        $this->assertSame(1, preg_match('#</table>\s*</div>(.*?)</div>\s*</div>\s*</main>#s', $html, $after), 'no members table on the page');

        return trim($after[1]);
    }

    public function test_a_single_page_of_members_has_no_pagination_strip(): void
    {
        $this->assertSame('', $this->afterMembersTable(3));
    }

    public function test_a_second_page_of_members_brings_the_pagination_strip(): void
    {
        $after = $this->afterMembersTable(26);

        $this->assertStringStartsWith('<div', $after);
        $this->assertStringContainsString('aria-label="Pagination Navigation"', $after);
    }

    // ---------------------------------------------------------- list pages

    /**
     * @return array<string, array{string}>
     */
    public static function lists(): array
    {
        return [
            'customers' => ['customers'],
            'leads' => ['leads'],
            'deals' => ['deals'],
        ];
    }

    /**
     * A list page holding $rows records, reduced to whatever follows its
     * table inside the card: nothing on a single page, the pagination strip
     * once there is a second.
     */
    private function afterListTable(string $list, int $rows): string
    {
        match ($list) {
            // setUp has already made one customer.
            'customers' => Customer::factory()->for($this->user)->count($rows - 1)->create(),
            'leads' => Lead::factory()->for($this->user)->count($rows)->create(),
            'deals' => Deal::factory()->for($this->user)->for($this->customer)->count($rows)->create(),
        };

        $html = $this->actingAs($this->user)->get(route("{$list}.index"))->assertOk()->getContent();

        $this->assertSame(1, preg_match('#</table>(.*?)</main>#s', $html, $after), "no table on the {$list} page");

        // Drop the closing tags of the wrappers on either side; an empty strip
        // still leaves its opening tag behind.
        return trim(preg_replace('#^(\s*</div>)+|(\s*</div>)+\s*$#', '', $after[1]));
    }

    #[DataProvider('lists')]
    public function test_a_single_page_of_a_list_has_no_pagination_strip(string $list): void
    {
        $this->assertSame('', $this->afterListTable($list, 3));
    }

    #[DataProvider('lists')]
    public function test_a_second_page_of_a_list_brings_the_pagination_strip(string $list): void
    {
        // Twenty-six is more than any of the three pages holds.
        $after = $this->afterListTable($list, 26);

        $this->assertStringStartsWith('<div', $after);
        $this->assertStringContainsString('aria-label="Pagination Navigation"', $after);
    }

    // ---------------------------------------------------------- shared header

    public function test_the_header_folds_its_search_behind_a_button_that_reports_its_state(): void
    {
        $html = $this->dashboard();

        $this->assertSame(1, preg_match('#<button\b([^>]*\bdata-search-toggle\b[^>]*)>#s', $html, $toggle), 'no search toggle in the header');
        $this->assertStringContainsString('aria-label="Search"', $toggle[1]);
        $this->assertStringContainsString('aria-expanded="false"', $toggle[1], 'closed until Alpine says otherwise');
        $this->assertStringContainsString(':aria-expanded="searchOpen.toString()"', $toggle[1], 'the state is bound, not fixed');
        $this->assertStringContainsString('aria-controls="header-search"', $toggle[1]);
        $this->assertStringContainsString('lg:hidden', $toggle[1], 'the button is for below lg only');
    }

    public function test_the_folded_search_is_the_whole_search_box_and_the_only_desktop_one(): void
    {
        $html = $this->dashboard();

        // What the button controls: one element, holding the field and the
        // panel its results land in.
        $this->assertSame(1, substr_count($html, 'id="header-search"'));
        $box = $this->between($html, 'id="header-search"', 'data-search-toggle');

        $this->assertSame(1, preg_match('#<input\b([^>]*\bid="global-search"[^>]*)>#s', $box, $field), 'no search field inside what the button controls');
        $this->assertStringContainsString('type="search"', $field[1]);
        $this->assertStringContainsString('data-search-input', $field[1]);
        $this->assertStringContainsString('data-search-url="'.route('search').'"', $field[1]);
        $this->assertStringContainsString('aria-controls="global-search-results"', $field[1]);
        $this->assertStringContainsString('id="global-search-results"', $box);
        $this->assertStringContainsString('<label for="global-search"', $box);

        // Folded, not duplicated: the same box serves lg and up.
        $this->assertSame(1, substr_count($html, 'id="global-search"'));
    }

    public function test_the_user_menu_trigger_shows_initials_and_keeps_the_name_for_screen_readers(): void
    {
        $ada = User::factory()->create(['name' => 'Ada King Lovelace']);

        $html = $this->actingAs($ada)->get(route('dashboard'))->assertOk()->getContent();

        $this->assertSame(
            1,
            preg_match(
                '#<button type="button"[^>]*>\s*<span aria-hidden="true" class="([^"]*)">AL</span>\s*<span class="sr-only lg:not-sr-only">Ada King Lovelace</span>#s',
                $html,
                $trigger,
            ),
            'the user menu trigger does not hold the avatar followed by the name',
        );
        $this->assertStringContainsString('lg:hidden', $trigger[1], 'the initials give way to the name from lg up');
    }
}
