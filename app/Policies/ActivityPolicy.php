<?php

namespace App\Policies;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ActivityPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Activity $activity): bool
    {
        return $activity->user_id === $user->id;
    }

    /**
     * Determine whether the user can log an activity against the given
     * subject. Any of the three subjects carries its owner on user_id.
     */
    public function create(User $user, Model $subject): bool
    {
        return $subject->user_id === $user->id;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Activity $activity): bool
    {
        return $activity->user_id === $user->id;
    }

    /**
     * Determine whether the user can mark a follow-up complete.
     */
    public function complete(User $user, Activity $activity): bool
    {
        return $activity->user_id === $user->id;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Activity $activity): bool
    {
        return $activity->user_id === $user->id;
    }
}
