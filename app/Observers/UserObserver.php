<?php

namespace App\Observers;

use App\Models\User;
use LogicException;

class UserObserver
{
    /**
     * The user_id foreign keys cascade, so deleting a user who still owns
     * records would silently delete records their teammates work on. A user
     * with teammates has to hand their records over first, which is what
     * UserDeletionService does.
     */
    public function deleting(User $user): void
    {
        $hasTeammates = User::query()
            ->where('team_id', $user->team_id)
            ->whereKeyNot($user->id)
            ->exists();

        if (! $hasTeammates) {
            return;
        }

        if ($user->customers()->exists()
            || $user->leads()->exists()
            || $user->deals()->exists()
            || $user->activities()->exists()) {
            throw new LogicException('A user with teammates must hand over their records before being deleted.');
        }
    }
}
