<?php

namespace App\Policies;

use App\Enums\TeamRole;
use App\Models\User;

class UserPolicy
{
    /**
     * Determine whether the user can list their team's members. Every member
     * can; the query, not this check, limits the list to their own team.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the actor can remove the target from their team: the
     * actor owns the team, the target is on the same team, is someone else,
     * and is not an owner.
     *
     * Nothing is read from the database: the answer depends only on the two
     * models passed in. Whatever removes a member must therefore pass rows it
     * has locked under the team's range lock, not the session user, so the
     * check is made on the roles and teams as they are at that moment.
     */
    public function remove(User $actor, User $target): bool
    {
        return $actor->role === TeamRole::Owner
            && $actor->team_id === $target->team_id
            && $actor->id !== $target->id
            && $target->role !== TeamRole::Owner;
    }
}
