<?php

namespace App\Observers;

use App\Models\Deal;

class DealObserver
{
    /**
     * Stand in for the cascade a polymorphic foreign key cannot provide.
     *
     * Only fires when a deal is deleted through Eloquent. A deal removed by
     * the database cascade from its customer is handled in CustomerObserver.
     */
    public function deleting(Deal $deal): void
    {
        $deal->activities()->delete();
    }
}
