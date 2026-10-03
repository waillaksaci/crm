<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

class ActivitySeeder extends Seeder
{
    /**
     * Log activities against every customer, lead and deal that does not have
     * any yet, so this can run over an existing database without duplicating.
     */
    /**
     * How many outstanding follow-ups should already be past their due date,
     * so the dashboard's overdue card has something to show.
     */
    public const OVERDUE_FOLLOW_UPS = 6;

    public function run(): void
    {
        foreach (Customer::with('user')->get() as $customer) {
            $this->seedFor($customer, rand(2, 5));
        }

        foreach (Lead::with('user')->get() as $lead) {
            $this->seedFor($lead, rand(0, 3));
        }

        foreach (Deal::with('user')->get() as $deal) {
            $this->seedFor($deal, rand(1, 4));
        }

        $this->seedOverdueFollowUps(self::OVERDUE_FOLLOW_UPS);
    }

    /**
     * Top the overdue follow-ups up to $target. Counting what already exists
     * keeps this from piling more on when the seeder runs a second time, and
     * makes the number deterministic rather than a roll of the dice.
     */
    protected function seedOverdueFollowUps(int $target): void
    {
        $needed = $target - Activity::overdue()->count();

        if ($needed < 1) {
            return;
        }

        $subjects = collect()
            ->concat(Customer::with('user')->get())
            ->concat(Lead::with('user')->get())
            ->concat(Deal::with('user')->get())
            ->filter(fn (Model $subject) => $subject->user !== null);

        foreach ($subjects->shuffle()->take($needed) as $subject) {
            Activity::factory()
                ->for($subject->user)
                ->for($subject, 'subject')
                ->state(['team_id' => $subject->team_id])
                ->overdue()
                ->create();
        }
    }

    /**
     * Log $count activities against one subject, spread over the past 60 days
     * by the factory. Roughly a quarter also get one upcoming follow-up.
     */
    public function seedFor(Model $subject, int $count, ?User $user = null): void
    {
        $user ??= $subject->user;

        if ($user === null || $count < 1 || $subject->activities()->exists()) {
            return;
        }

        // Model events are off when this runs from DatabaseSeeder, so the hook
        // that takes the team from the subject does not; set it here.
        $factory = Activity::factory()
            ->for($user)
            ->for($subject, 'subject')
            ->state(['team_id' => $subject->team_id]);

        $followUps = rand(1, 4) === 1 ? 1 : 0;

        // Guard the zero case: count(0) walks range(1, 0) and yields two rows.
        if (($plain = $count - $followUps) > 0) {
            $factory->count($plain)->create();
        }

        if ($followUps > 0) {
            $factory->upcoming()->create();
        }
    }
}
