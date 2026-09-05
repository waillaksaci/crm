<?php

namespace Database\Seeders;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $user = User::create([
            'name' => 'Demo User',
            'email' => 'demo@crm.test',
            'password' => 'password',
        ]);

        // email_verified_at is not in the model's $fillable list, so it is set
        // on the instance instead of being mass-assigned above.
        $user->email_verified_at = now();
        $user->save();

        // createMany() on the relation stamps user_id itself, so ownership
        // never travels through a factory or a $fillable array.
        $customers = $user->customers()->createMany(
            Customer::factory()->count(25)->raw()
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

                    // closed_at is not fillable, and DealObserver only stamps
                    // it when it is still null, so setting it here dates the
                    // deal instead of everything closing today.
                    if ($deal->stage->isClosed()) {
                        $deal->closed_at = $this->recentCloseDate();
                    }

                    $deal->save();
                }
            }
        }

        $leads = $user->leads()->createMany(
            Lead::factory()->count(20)->raw()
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
     * A close date within the last couple of months, weighted so the current
     * month always has some wins for the dashboard to compare against last
     * month's. A flat spread would leave the current month near-empty early
     * in the month.
     */
    protected function recentCloseDate(): \DateTimeInterface
    {
        $monthStart = now()->startOfMonth();

        return fake()->boolean(40)
            ? fake()->dateTimeBetween($monthStart, 'now')
            : fake()->dateTimeBetween('-9 weeks', $monthStart);
    }
}
