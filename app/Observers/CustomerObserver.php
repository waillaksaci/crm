<?php

namespace App\Observers;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;

class CustomerObserver
{
    /**
     * Activities point at their subject through a morph, which cannot carry a
     * foreign key, so nothing cleans them up on its own.
     */
    public function deleting(Customer $customer): void
    {
        // Deals are removed by the database cascade on deals.customer_id.
        // That happens below Eloquent, so DealObserver never runs for them and
        // their activities have to be cleared from here.
        Activity::purgeForSubjects((new Deal)->getMorphClass(), $customer->deals()->select('id'));
        Activity::purgeForSubjects($customer->getMorphClass(), [$customer->id]);
    }
}
