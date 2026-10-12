<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The members page, through HTTP: who is listed, in what order, and how each
 * row reads. Removing a member has its own tests.
 */
class TeamMembersPageTest extends TestCase
{
    use RefreshDatabase;

    protected Team $team;

    protected User $owner;

    protected User $me;

    protected User $teammate;

    protected User $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create();
        $this->owner = User::factory()->owner()->for($this->team)->create();
        $this->me = User::factory()->for($this->team)->create();
        $this->teammate = User::factory()->for($this->team)->create();
        $this->outsider = User::factory()->create();
    }

    /**
     * Straight to the table, so the model's timestamps don't overwrite it.
     */
    protected function joinedAt(User $user, ?string $at): void
    {
        DB::table('users')->where('id', $user->id)->update(['created_at' => $at]);
    }

    protected function page(User $as, int $page = 1): string
    {
        return $this->actingAs($as)
            ->get(route('team.members.index', ['page' => $page]))
            ->assertOk()
            ->getContent();
    }

    /**
     * The table's rows, each as the text of its cells: name, email, role,
     * joined, actions. Entities are decoded, so a name like O'Reilly
     * compares as written; escaping has its own test on the raw markup.
     * Elements marked aria-hidden, such as the initials avatar, are dropped
     * first: they are decoration, not part of what the cell says.
     *
     * @return list<list<string>>
     */
    protected function rows(string $html): array
    {
        $this->assertSame(1, preg_match('#<tbody[^>]*>(.*?)</tbody>#s', $html, $body), 'no table on the page');
        preg_match_all('#<tr[^>]*>(.*?)</tr>#s', $body[1], $rows);

        return array_map(function (string $row) {
            preg_match_all('#<td[^>]*>(.*?)</td>#s', $row, $cells);

            return array_map(
                function (string $cell) {
                    $cell = preg_replace('#<(\w+)\b[^>]*\saria-hidden="true"[^>]*>.*?</\1>#s', '', $cell);

                    return html_entity_decode(trim(preg_replace('/\s+/', ' ', strip_tags($cell))), ENT_QUOTES | ENT_HTML5);
                },
                $cells[1],
            );
        }, $rows[1]);
    }

    protected function rowFor(string $html, User $user): array
    {
        $matches = array_values(array_filter($this->rows($html), fn (array $cells) => $cells[1] === $user->email));
        $this->assertCount(1, $matches, "no single row for {$user->email}");

        return $matches[0];
    }

    protected function headerCount(string $html): string
    {
        $this->assertSame(1, preg_match('#Team members\s*</h2>\s*<span[^>]*>([\d,]+)</span>#', $html, $m), 'no count in the header');

        return $m[1];
    }

    /**
     * Whether each link to the route is styled active, in page order: the
     * sidebar's first, then the top bar's. The nav link components mark the
     * active one with the primary tint.
     *
     * @return list<bool>
     */
    protected function navStates(string $html, string $route): array
    {
        preg_match_all('#<a\s[^>]*href="'.preg_quote(route($route), '#').'"[^>]*>#', $html, $links);

        return array_map(fn (string $tag) => str_contains($tag, 'bg-primary/10'), $links[0]);
    }

    // ------------------------------------------------------------- who

    public function test_only_the_viewers_team_is_listed(): void
    {
        $html = $this->page($this->me);

        $emails = array_column($this->rows($html), 1);
        sort($emails);
        $expected = [$this->owner->email, $this->me->email, $this->teammate->email];
        sort($expected);

        $this->assertSame($expected, $emails, 'the list is not exactly the viewer\'s team');
        $this->assertStringNotContainsString($this->outsider->email, $html);
        $this->assertStringNotContainsString(e($this->outsider->name), $html);
    }

    public function test_a_plain_member_may_view_the_page_and_a_guest_may_not(): void
    {
        $this->actingAs($this->me)->get(route('team.members.index'))->assertOk();

        auth()->logout();

        $this->get(route('team.members.index'))->assertRedirect(route('login'));
    }

    // ----------------------------------------------------------- order

    public function test_members_are_listed_in_succession_order(): void
    {
        $later = User::factory()->for($this->team)->create();

        // Id order is owner, me, teammate, later; succession order is not.
        $this->joinedAt($this->owner, '2026-03-01 10:00:00');
        $this->joinedAt($this->me, '2026-01-01 09:00:00');
        $this->joinedAt($this->teammate, null);
        $this->joinedAt($later, '2026-01-01 09:00:00');

        $emails = array_column($this->rows($this->page($this->me)), 1);

        $this->assertSame(
            [$this->teammate->email, $this->me->email, $later->email, $this->owner->email],
            $emails,
            'members are not in succession order (no join date first, then joined, then id)',
        );
    }

    // ------------------------------------------------------------- rows

    public function test_exactly_one_you_badge_on_the_viewers_row(): void
    {
        $html = $this->page($this->me);

        $badge = '#<span[^>]*>\s*You\s*</span>#';
        $this->assertSame(1, preg_match_all($badge, $html), 'not exactly one "You" badge');

        $this->assertSame($this->me->name.' You', $this->rowFor($html, $this->me)[0]);
        $this->assertSame($this->owner->name, $this->rowFor($html, $this->owner)[0]);
        $this->assertSame($this->teammate->name, $this->rowFor($html, $this->teammate)[0]);
    }

    public function test_roles_are_labelled_and_join_dates_formatted(): void
    {
        $this->joinedAt($this->owner, '2026-03-01 10:00:00');
        $this->joinedAt($this->me, '2026-01-15 09:00:00');
        $this->joinedAt($this->teammate, null);

        $html = $this->page($this->me);

        $this->assertSame(['Owner', 'Mar 1, 2026'], array_slice($this->rowFor($html, $this->owner), 2, 2), 'owner row');
        $this->assertSame(['Member', 'Jan 15, 2026'], array_slice($this->rowFor($html, $this->me), 2, 2), 'member row');
        $this->assertSame(['Member', '—'], array_slice($this->rowFor($html, $this->teammate), 2, 2), 'row with no join date');
    }

    public function test_a_name_is_shown_escaped(): void
    {
        $this->teammate->forceFill(['name' => '<b>Bold</b> Teammate'])->save();

        $html = $this->page($this->me);

        $this->assertStringNotContainsString('<b>Bold</b>', $html);
        $this->assertStringContainsString('&lt;b&gt;Bold&lt;/b&gt; Teammate', $html);
    }

    // ------------------------------------------------------- pagination

    public function test_the_list_is_paginated_at_25_with_the_team_total_in_the_header(): void
    {
        User::factory()->count(23)->for($this->team)->create();
        $this->assertSame(26, User::query()->where('team_id', $this->team->id)->count());

        $first = $this->page($this->me);
        $second = $this->page($this->me, 2);

        $this->assertCount(25, $this->rows($first), 'rows on page 1');
        $this->assertCount(1, $this->rows($second), 'rows on page 2');
        $this->assertSame('26', $this->headerCount($first), 'header count on page 1');
        $this->assertSame('26', $this->headerCount($second), 'header count on page 2');
    }

    // -------------------------------------------------------------- nav

    public function test_the_members_link_is_in_both_navs_and_active_only_on_the_members_page(): void
    {
        $members = $this->page($this->me);
        $this->assertSame([true, true], $this->navStates($members, 'team.members.index'), 'Members links on the members page');
        $this->assertSame([false, false], $this->navStates($members, 'team.invitations.index'), 'Invitations links on the members page');

        $invitations = $this->actingAs($this->me)->get(route('team.invitations.index'))->assertOk()->getContent();
        $this->assertSame([false, false], $this->navStates($invitations, 'team.members.index'), 'Members links on the invitations page');
        $this->assertSame([true, true], $this->navStates($invitations, 'team.invitations.index'), 'Invitations links on the invitations page');
    }
}
