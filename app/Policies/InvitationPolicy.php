<?php

namespace App\Policies;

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
     * team's, and it can still be accepted. A used, expired or already
     * revoked invitation has nothing left to revoke.
     */
    public function revoke(User $user, Invitation $invitation): bool
    {
        return $invitation->team_id === $user->team_id && $invitation->isUsable();
    }
}
