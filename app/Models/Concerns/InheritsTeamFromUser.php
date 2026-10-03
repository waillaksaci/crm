<?php

namespace App\Models\Concerns;

use App\Models\Team;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For records that carry both a user_id and a team_id: the team is the owning
 * user's team, filled in when the record is created.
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
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
