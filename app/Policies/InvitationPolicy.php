<?php

namespace App\Policies;

use App\Enums\TeamRole;
use App\Models\Invitation;
use App\Models\User;

class InvitationPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can revoke the invitation: it is their
     * team's, it can still be accepted, and they either created it or own the
     * team. A used, expired or already revoked invitation has nothing left to
     * revoke. One whose creator has left (created_by is null) can be revoked
     * only by an owner.
     *
     * The role is the authenticated user's as loaded for this request. In v1
     * the only role change is promotion by succession, so a role gone stale
     * mid-request can only deny, never allow.
     */
    public function revoke(User $user, Invitation $invitation): bool
    {
        return $invitation->team_id === $user->team_id
            && $invitation->isUsable()
            && ($user->role === TeamRole::Owner
                || ($invitation->created_by !== null && $invitation->created_by === $user->id));
    }
}
