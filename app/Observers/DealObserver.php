<?php

namespace App\Observers;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\User;
use LogicException;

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
        // StoreDealRequest already limits customer_id to the team's customers;
        // this holds the rule for every other way a deal is saved.
        if ($deal->isDirty(['user_id', 'customer_id', 'team_id'])) {
            // The owner's team is always read from user_id: on update team_id is
            // already loaded and would hide a change of owner. The creating hook
            // that fills team_id runs after this, so on create the deal's team
            // falls back to its owner's.
            $ownerTeam = User::query()->whereKey($deal->user_id)->value('team_id');
            $dealTeam = $deal->team_id ?? $ownerTeam;
            $customerTeam = Customer::query()->whereKey($deal->customer_id)->value('team_id');

            if ($ownerTeam === null || $dealTeam === null || $customerTeam === null
                || (int) $ownerTeam !== (int) $dealTeam
                || (int) $dealTeam !== (int) $customerTeam) {
                throw new LogicException("A deal's owner and customer must belong to the deal's team.");
            }
        }

        if (! $deal->isDirty('stage')) {
            return;
        }

        $stamps = Deal::stageChangeStamps($deal->stage, $deal->closed_at);

        // When the stage moved, note when. An explicitly set value is left
        // alone so the seeder can date historical deals; on a new deal the
        // clock starts at its creation rather than at import time.
        if (! $deal->isDirty('stage_changed_at')) {
            $deal->stage_changed_at = $deal->exists
                ? $stamps['stage_changed_at']
                : ($deal->created_at ?? $stamps['stage_changed_at']);
        }

        $deal->closed_at = $stamps['closed_at'];
    }
}
