<?php

namespace App\Models;

use App\Enums\ActivityType;
use Database\Factories\ActivityFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

class Activity extends Model
{
    /** @use HasFactory<ActivityFactory> */
    use HasFactory;

    /**
     * user_id and the subject columns are deliberately absent: ownership and
     * the subject are set through their relations, never mass-assigned.
     */
    protected $fillable = [
        'type',
        'body',
        'due_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => ActivityType::class,
            'due_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * The policy checks the subject on the way in; this holds the rules for
     * every other way an activity is saved. user_id is the author, and a
     * teammate may log on a record that is not theirs, so what must hold is
     * about teams: the author is on the subject's team, and the activity
     * carries the subject's team.
     */
    protected static function booted(): void
    {
        static::saving(function (Activity $activity) {
            if (! $activity->isDirty(['user_id', 'subject_type', 'subject_id', 'team_id'])) {
                return;
            }

            // Both queried fresh rather than read from a loaded relation, which
            // could describe the subject or the author before it was changed.
            $subject = $activity->subject()->first();
            $authorTeam = User::query()->whereKey($activity->user_id)->value('team_id');

            if ($subject === null || $authorTeam === null || (int) $authorTeam !== (int) $subject->team_id) {
                throw new LogicException("An activity's author must belong to its subject's team.");
            }

            // On create team_id is still null here: the creating hook below runs
            // after this and fills it from the subject, so it is the subject's
            // by construction. Set explicitly, or on any later save, it is checked.
            if ($activity->team_id !== null && (int) $activity->team_id !== (int) $subject->team_id) {
                throw new LogicException('An activity must carry the team of its subject.');
            }
        });

        // An activity belongs to the team of the record it is logged against.
        // Queried fresh for the same reason as above. With no subject the
        // column stays null and the insert fails on NOT NULL.
        static::creating(function (Activity $activity) {
            if ($activity->team_id === null) {
                $activity->team_id = $activity->subject()->first()?->team_id;
            }
        });
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * Activities belonging to the user's team: their own and their teammates'.
     * The column is qualified so the scope still works beside a join.
     *
     * @param  Builder<Activity>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where($this->qualifyColumn('team_id'), $user->team_id);
    }

    /**
     * Follow-ups that are still ahead of us.
     *
     * @param  Builder<Activity>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->whereNotNull('due_at')
            ->where('due_at', '>', now())
            ->whereNull('completed_at');
    }

    /**
     * Follow-ups whose due date has passed without being completed.
     *
     * @param  Builder<Activity>  $query
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->whereNotNull('due_at')
            ->where('due_at', '<=', now())
            ->whereNull('completed_at');
    }

    /**
     * Whether this activity is a follow-up still waiting to be done.
     */
    public function isOutstanding(): bool
    {
        return $this->due_at !== null && $this->completed_at === null;
    }

    /**
     * A display name for whatever this activity is attached to.
     *
     * Polymorphic columns carry no foreign key, so a subject deleted out from
     * under its activities leaves subject() returning null. Both helpers below
     * tolerate that rather than fataling in a view.
     */
    public function subjectLabel(): ?string
    {
        $label = match (true) {
            $this->subject instanceof Customer => $this->subject->company_name,
            $this->subject instanceof Lead => $this->subject->name,
            $this->subject instanceof Deal => $this->subject->title,
            default => null,
        };

        // Blank is the same as absent as far as the views are concerned: a
        // whitespace-only title would otherwise pass an @if and leave an
        // empty link beside its separator.
        return filled(trim((string) $label)) ? $label : null;
    }

    /**
     * The show route for this activity's subject, or null if it is gone.
     */
    public function subjectUrl(): ?string
    {
        return match (true) {
            $this->subject instanceof Customer => route('customers.show', $this->subject),
            $this->subject instanceof Lead => route('leads.show', $this->subject),
            $this->subject instanceof Deal => route('deals.show', $this->subject),
            default => null,
        };
    }

    /**
     * Delete the activities hanging off the given subjects.
     *
     * A morph carries no foreign key, so nothing cleans these up on its own.
     * Observers call this for one record; bulk deletes call it for many, and
     * because both go through here they cannot drift apart.
     *
     * @param  array<int, int>|\Illuminate\Database\Eloquent\Builder<*>|\Illuminate\Database\Query\Builder  $subjectIds
     */
    public static function purgeForSubjects(string $subjectType, $subjectIds): int
    {
        if (is_array($subjectIds) && $subjectIds === []) {
            return 0;
        }

        return static::query()
            ->where('subject_type', $subjectType)
            ->whereIn('subject_id', $subjectIds)
            ->delete();
    }
}
