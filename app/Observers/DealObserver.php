<?php

namespace App\Observers;

use App\Models\Activity;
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
        Activity::purgeForSubjects($deal->getMorphClass(), [$deal->id]);
    }

    /**
     * Record when a deal closed, and when it last changed stage.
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

        // When the stage moved, note when. An explicitly set value is left
        // alone so the seeder can date historical deals; on a new deal the
        // clock starts at its creation rather than at import time.
        if (! $deal->isDirty('stage_changed_at')) {
            $deal->stage_changed_at = $deal->exists
                ? now()
                : ($deal->created_at ?? now());
        }

        if (! $deal->stage->isClosed()) {
            $deal->closed_at = null;
        } elseif ($deal->closed_at === null) {
            $deal->closed_at = now();
        }
    }
}
