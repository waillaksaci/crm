<?php

namespace Database\Seeders;

use App\Enums\TeamRole;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // team_id is not fillable, so the team is attached through the
        // relation, as in registration.
        $user = DB::transaction(function () {
            $user = new User([
                'name' => 'Demo User',
                'email' => 'demo@crm.test',
                'password' => 'password',
            ]);

            $user->team()->associate(Team::create(['name' => Team::nameFor('Demo User')]));
            $user->role = TeamRole::Owner;
            $user->save();

            return $user;
        });

        // email_verified_at is not in the model's $fillable list, so it is set
        // on the instance instead of being mass-assigned above.
        $user->email_verified_at = now();
        $user->save();

        // The relation stamps user_id itself, so ownership never travels
        // through a factory or a $fillable array. Model events are off here,
        // so the creating hook that normally fills team_id does not run and
        // each record is given its team explicitly.
        $customers = $this->createForTeam(
            $user->customers(),
            Customer::factory()->count(25)->raw(),
            $user->team_id,
        );

        foreach ($customers as $customer) {
            $contacts = Contact::factory()->count(rand(1, 3))->raw();
            $contacts[0]['is_primary'] = true;

            $customer->contacts()->createMany($contacts);

            // Guard the zero case: Factory::count(0)->raw() walks range(1, 0),
            // which counts *down* and would hand back two rows instead of none.
            if (($dealCount = rand(0, 3)) > 0) {
                foreach (Deal::factory()->count($dealCount)->raw() as $deal) {
                    // user_id comes from the relation; customer_id is fillable.
                    $deal = $user->deals()->make($deal + ['customer_id' => $customer->id]);
                    $deal->team_id = $user->team_id;

                    // Spread the history: a deal opened months ago, which then
                    // reached its current stage somewhere between then and now.
                    // Without this every deal would look brand new, and the
                    // stuck-in-stage signal would never fire in demo data.
                    $deal->created_at = fake()->dateTimeBetween('-5 months', '-2 days');
                    $deal->updated_at = $deal->created_at;

                    // closed_at and stage_changed_at are not fillable, and
                    // DealObserver leaves an explicitly set value alone, so
                    // assigning them here dates the deal rather than stamping
                    // everything with today.
                    if ($deal->stage->isClosed()) {
                        $deal->closed_at = $this->recentCloseDate($deal->created_at);
                        $deal->stage_changed_at = $deal->closed_at;
                    } else {
                        $deal->stage_changed_at = fake()->dateTimeBetween($deal->created_at, 'now');
                    }

                    $deal->save();
                }
            }
        }

        $leads = $this->createForTeam(
            $user->leads(),
            Lead::factory()->count(20)->raw(),
            $user->team_id,
        );

        // converted_at and customer_id are deliberately not fillable on Lead,
        // so they are set on the instance rather than mass-assigned.
        $leads->random(4)->each(function (Lead $lead) use ($customers) {
            $lead->status = 'converted';
            $lead->converted_at = fake()->dateTimeBetween('-3 months', 'now');
            $lead->customer()->associate($customers->random());
            $lead->save();
        });

        $this->call(ActivitySeeder::class);
    }

    /**
     * What createMany() does, plus the team. team_id is not fillable, so it is
     * set on each instance before it is saved.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return EloquentCollection<int, Model>
     */
    protected function createForTeam(HasMany $relation, array $rows, int $teamId): EloquentCollection
    {
        return $relation->getRelated()->newCollection(array_map(function (array $row) use ($relation, $teamId) {
            $model = $relation->make($row);
            $model->team_id = $teamId;
            $model->save();

            return $model;
        }, $rows));
    }

    /**
     * A close date within the last couple of months, weighted so the current
     * month always has some wins for the dashboard to compare against last
     * month's. A flat spread would leave the current month near-empty early
     * in the month.
     */
    protected function recentCloseDate(\DateTimeInterface $notBefore): \DateTimeInterface
    {
        $earliest = Carbon::parse($notBefore);
        $monthStart = now()->startOfMonth();

        // Weighted so the current month always has wins for the dashboard to
        // compare against last month's, and never dated before the deal
        // existed now that creation dates are spread.
        $start = fake()->boolean(40) && $earliest->lessThan($monthStart)
            ? $monthStart
            : ($earliest->greaterThan(now()->subWeeks(9)) ? $earliest : now()->subWeeks(9));

        return fake()->dateTimeBetween($start, 'now');
    }
}
