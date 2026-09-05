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

    /**
     * Record when a deal closed.
     *
     * Runs on create and update, so a deal that starts life won is stamped
     * too. Won -> lost keeps the original close time (it never reopened);
     * moving back to an open stage clears it, and closing again stamps anew.
     * An explicitly set closed_at is left alone, which is what lets the
     * seeder date historical deals.
     */
    public function saving(Deal $deal): void
    {
        if (! $deal->isDirty('stage')) {
            return;
        }

        if (! $deal->stage->isClosed()) {
            $deal->closed_at = null;
        } elseif ($deal->closed_at === null) {
            $deal->closed_at = now();
        }
    }
}
