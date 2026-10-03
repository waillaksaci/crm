<?php

namespace App\Models\Concerns;

use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For records that carry both a user_id and a team_id: the team is the owning
 * user's team, filled in when the record is created, and visibleTo() limits a
 * query to the records of a user's team.
 *
 * The model must have a user() relation. team_id is not fillable on any of
 * these models, so it is never taken from request data.
 */
trait InheritsTeamFromUser
{
    protected static function bootInheritsTeamFromUser(): void
    {
        static::creating(function (Model $model) {
            // Only fills a gap, so an explicit team_id (the seeders set one)
            // is left alone. With no user the column stays null and the insert
            // fails on NOT NULL, rather than guessing a team.
            if ($model->team_id === null) {
                $model->team_id = $model->user?->team_id;
            }
        });
    }

    /**
     * Records belonging to the user's team: their own and their teammates'.
     * The column is qualified so the scope still works beside a join.
     *
     * @param  Builder<static>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where($this->qualifyColumn('team_id'), $user->team_id);
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
