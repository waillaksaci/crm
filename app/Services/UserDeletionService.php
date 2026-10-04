<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UserDeletionService
{
    /**
     * Delete a user without losing the team's records.
     *
     * Their customers, leads, deals and activities go to the team's oldest
     * remaining member first, because the user_id foreign keys cascade and
     * would otherwise delete them, including deals that sit on a teammate's
     * customer. A user alone on their team takes the team with them.
     */
    public function delete(User $user): void
    {
        DB::transaction(function () use ($user) {
            // Every member is locked, so two members leaving at once take turns
            // and cannot both choose each other as successor.
            $members = User::query()
                ->where('team_id', $user->team_id)
                ->orderBy('created_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $successor = $members->firstWhere('id', '!=', $user->id);

            if ($successor === null) {
                // users.team_id has no cascade, so the user goes first. Their
                // records go with them through the user_id cascades.
                $user->delete();
                Team::query()->find($user->team_id)?->delete();

                return;
            }

            // Straight to the query builder: this is a change of owner, not an
            // edit, so no model events fire and updated_at stays as it was.
            // The successor is on the same team, so the team invariants hold.
            foreach ([Customer::class, Lead::class, Deal::class, Activity::class] as $model) {
                $model::query()->where('user_id', $user->id)->toBase()->update(['user_id' => $successor->id]);
            }

            $user->delete();
        });
    }
}
