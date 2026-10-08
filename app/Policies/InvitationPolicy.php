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
     * a role changes in two ways: promotion by succession, and removal, which
     * makes the removed member the owner of a new team of their own. Neither
     * can leave a stale role that allows more: a member's stale role is still
     * a member's, and removal revokes the usable invitations the removed
     * member created on the old team in the same transaction, so the locked
     * re-check in the controller denies them. A role gone stale mid-request
     * can only deny, never allow.
     */
    public function revoke(User $user, Invitation $invitation): bool
    {
        return $invitation->team_id === $user->team_id
            && $invitation->isUsable()
            && ($user->role === TeamRole::Owner
                || ($invitation->created_by !== null && $invitation->created_by === $user->id));
    }
}
