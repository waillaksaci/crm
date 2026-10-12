<?php

namespace App\Services;

use App\Enums\TeamRole;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Invitation;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Removes a member from their team without deleting their account.
 *
 * Nothing is read from the actor passed in except their id, and the target is
 * only an id. Both are looked for among the team's members once those are
 * locked, with the same single range lock UserDeletionService takes, so a
 * removal and a member leaving queue on it rather than deadlocking. The
 * policy is then asked about those locked rows, never about the session user.
 */
class MemberRemovalService
{
    /**
     * Remove the target from the actor's team.
     *
     * Their customers, leads, deals and activities stay on the team and go to
     * the actor, through the query builder as in account deletion, so no
     * model events fire and updated_at stays as it was. Invitations they
     * created that can still be accepted are revoked: they hold those links,
     * and could otherwise sign up again into the team they were removed from.
     * They keep their account, on a new team of their own that they own, as
     * a solo signup would.
     *
     * @throws AuthorizationException when the actor is not on the team they were read on, or may not remove the target
     * @throws ModelNotFoundException when the target is not a member of the actor's team
     */
    public function remove(User $actor, int $targetId): User
    {
        // Three attempts: an invitation accept or a lead conversion can deadlock this.
        return DB::transaction(function () use ($actor, $targetId) {
            $teamId = User::query()->whereKey($actor->id)->value('team_id');

            if ($teamId === null) {
                throw new AuthorizationException;
            }

            // The only lock this service takes: the same query and order as
            // UserDeletionService's.
            $members = User::query()
                ->where('team_id', $teamId)
                ->orderBy('created_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $lockedActor = $members->firstWhere('id', $actor->id);

            if ($lockedActor === null) {
                throw new AuthorizationException;
            }

            $target = $members->firstWhere('id', $targetId);

            if ($target === null) {
                throw (new ModelNotFoundException)->setModel(User::class, [$targetId]);
            }

            Gate::forUser($lockedActor)->authorize('remove', $target);

            // A change of owner, not an edit, as in account deletion. The
            // actor is on the same team, so the team invariants hold.
            foreach ([Customer::class, Lead::class, Deal::class, Activity::class] as $model) {
                $model::query()->where('user_id', $target->id)->toBase()->update(['user_id' => $lockedActor->id]);
            }

            // revoked_at and updated_at, the columns revoking one by hand
            // writes.
            Invitation::query()
                ->where('team_id', $teamId)
                ->where('created_by', $target->id)
                ->pending()
                ->update(['revoked_at' => now()]);

            // Last, so every write above is made while they are still on the
            // team.
            $team = Team::create(['name' => Team::nameFor($target->name)]);
            $target->forceFill(['team_id' => $team->id, 'role' => TeamRole::Owner])->save();

            return $target;
        }, attempts: 3);
    }
}
