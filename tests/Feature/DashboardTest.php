<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dashboard_shows_counts_scoped_to_the_authenticated_user_not_global_totals(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        Customer::factory()->for($user)->count(2)->create(['status' => 'active']);
        Customer::factory()->for($otherUser)->count(5)->create(['status' => 'active']);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertViewHas('totalCustomers', 2);
        $response->assertViewHas('activeCustomers', 2);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function wonDealCounts(): array
    {
        return [
            'none' => [0, '0 deals'],
            'one' => [1, '1 deal'],
            'several' => [9, '9 deals'],
        ];
    }

    #[DataProvider('wonDealCounts')]
    public function test_the_won_tile_pluralises_its_deal_count(int $count, string $expected): void
    {
        $user = User::factory()->create();
        $this->wonDeals($user, $count, now());

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSeeText($expected);

        if ($count === 1) {
            $response->assertDontSeeText('1 deals');
        }
    }

    public function test_the_won_trend_is_hidden_when_this_month_has_too_few_deals(): void
    {
        $user = User::factory()->create();
        $this->wonDeals($user, 2, now());
        $this->wonDeals($user, 5, $this->lastMonth());

        // A closure, because assertViewHas with a null value only checks the
        // key exists and would pass whatever the change was.
        $this->actingAs($user)->get(route('dashboard'))
            ->assertViewHas('wonChange', fn ($change) => $change === null);
    }

    public function test_the_won_trend_is_hidden_when_last_month_has_too_few_deals(): void
    {
        $user = User::factory()->create();
        $this->wonDeals($user, 5, now());
        $this->wonDeals($user, 2, $this->lastMonth());

        // A closure, because assertViewHas with a null value only checks the
        // key exists and would pass whatever the change was.
        $this->actingAs($user)->get(route('dashboard'))
            ->assertViewHas('wonChange', fn ($change) => $change === null);
    }

    public function test_the_won_trend_is_shown_once_both_months_have_enough_deals(): void
    {
        $user = User::factory()->create();
        $this->wonDeals($user, 3, now(), 200);
        $this->wonDeals($user, 3, $this->lastMonth(), 100);

        $this->actingAs($user)->get(route('dashboard'))->assertViewHas('wonChange', 100.0);
    }

    private function wonDeals(User $user, int $count, Carbon $closedAt, float $value = 1000): void
    {
        $customer = Customer::factory()->for($user)->create();

        for ($i = 0; $i < $count; $i++) {
            // closed_at set explicitly is left alone by DealObserver.
            Deal::factory()->for($user)->for($customer)->create([
                'stage' => 'won',
                'value' => $value,
                'closed_at' => $closedAt,
            ]);
        }
    }

    private function lastMonth(): Carbon
    {
        return now()->subMonthNoOverflow()->startOfMonth()->addDays(2);
    }
}
