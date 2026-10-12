<?php

namespace App\Services;

use App\Enums\TeamRole;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Deletes users without losing their team's records.
 *
 * Nothing is read from the User passed in except its id: its team_id may be
 * stale by the time the transaction runs. The team is read fresh, and the
 * team's members are then locked with one range lock and nothing else. Two
 * members leaving at once queue on that lock; locking the leaver's own row
 * first and then the range would let each hold the row the other needs, and
 * deadlock on MySQL.
 */
class UserDeletionService
{
    /**
     * Delete a user without losing the team's records.
     *
     * Their customers, leads, deals and activities go to the team's oldest
     * remaining member first, because the user_id foreign keys cascade and
     * would otherwise delete them, including deals that sit on a teammate's
     * customer. A user alone on their team takes the team with them.
     *
     * If no member other than the leaver is an owner, the successor becomes
     * one in the same transaction, so a team with members always has an
     * owner. A member leaving a team that has an owner changes no roles. The
     * promotion leaves the successor's updated_at alone: it is a hand-over
     * made by the system, like the record transfer, not an edit.
     *
     * The team_id is read without a lock and only trusted once the leaver is
     * found among the locked members: if they changed team in between, the
     * deletion fails and nothing is changed. A user who is already gone is
     * left as they are.
     *
     * @throws RuntimeException when the user changed team while being deleted
     */
    public function delete(User $user): void
    {
        // Three attempts: an invitation accept or a lead conversion can deadlock this.
        DB::transaction(function () use ($user) {
            $teamId = User::query()->whereKey($user->id)->value('team_id');

            if ($teamId === null) {
                return;
            }

            // The only lock this service takes.
            $members = User::query()
                ->where('team_id', $teamId)
                ->orderBy('created_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $leaver = $members->firstWhere('id', $user->id);

            if ($leaver === null) {
                throw new RuntimeException('The user changed team while being deleted.');
            }

            $successor = $members->firstWhere('id', '!=', $leaver->id);

            if ($successor === null) {
                // users.team_id has no cascade, so the user goes first. Their
                // records go with them through the user_id cascades.
                $leaver->delete();
                Team::query()->find($teamId)?->delete();

                return;
            }

            // Straight to the query builder: this is a change of owner, not an
            // edit, so no model events fire and updated_at stays as it was.
            // The successor is on the same team, so the team invariants hold.
            foreach ([Customer::class, Lead::class, Deal::class, Activity::class] as $model) {
                $model::query()->where('user_id', $leaver->id)->toBase()->update(['user_id' => $successor->id]);
            }

            // Judged on the locked rows, never on the leaver's role: an owner
            // leaving and a team that somehow had no owner end the same way.
            // toBase() again, so the successor's updated_at is left alone.
            $ownerRemains = $members->contains(
                fn (User $member) => $member->id !== $leaver->id && $member->role === TeamRole::Owner,
            );

            if (! $ownerRemains) {
                User::query()->whereKey($successor->id)->toBase()->update(['role' => TeamRole::Owner->value]);
            }

            $leaver->delete();
        }, attempts: 3);
    }
}
