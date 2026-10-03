<?php

namespace App\Models;

use App\Enums\DealHealth;
use App\Enums\DealStage;
use App\Models\Concerns\InheritsTeamFromUser;
use App\Observers\DealObserver;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[ObservedBy(DealObserver::class)]
class Deal extends Model
{
    /** @use HasFactory<\Database\Factories\DealFactory> */
    use HasFactory, InheritsTeamFromUser;

    protected $fillable = [
        'title',
        'value',
        'stage',
        'expected_close_date',
        'customer_id',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'stage' => DealStage::class,
            'expected_close_date' => 'date',
            'closed_at' => 'datetime',
            'stage_changed_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphMany<Activity, $this>
     */
    public function activities(): MorphMany
    {
        return $this->morphMany(Activity::class, 'subject');
    }

    /**
     * The lifecycle columns written when a deal moves into $stage, given the
     * close date it already has. Won -> lost keeps the original close time
     * (it never reopened); an open stage clears it; closing stamps anew.
     *
     * DealObserver applies this to a single save and the bulk stage change
     * to many rows at once, so the two cannot drift apart.
     *
     * @return array{stage_changed_at: Carbon, closed_at: ?Carbon}
     */
    public static function stageChangeStamps(DealStage $stage, ?Carbon $closedAt): array
    {
        return [
            'stage_changed_at' => now(),
            'closed_at' => $stage->isClosed() ? ($closedAt ?? now()) : null,
        ];
    }

    /**
     * Whole days since the last activity on this deal, for the attention
     * panel. Requires the last_activity_at aggregate to have been selected.
     */
    public function staleDays(): int
    {
        return (int) Carbon::parse($this->last_activity_at)
            ->startOfDay()
            ->diffInDays(now()->startOfDay());
    }

    /** Nothing logged for this long counts against the deal. */
    protected const STALE_AFTER_DAYS = 14;

    /** A close date inside this window wants the deal past the early stages. */
    protected const CLOSING_SOON_DAYS = 7;

    /** Sitting in one stage this long suggests it is not moving. */
    protected const SAME_STAGE_DAYS = 30;

    /** Points at or above this are critical; anything above zero is at risk. */
    protected const CRITICAL_AT = 3;

    /** @var array<int, array{points: int, reason: string}>|null */
    protected ?array $healthSignals = null;

    /**
     * Load what healthScore() needs as subqueries, so a list of deals costs
     * the same as one. Without it the model falls back to querying per deal.
     */
    public function scopeWithHealth(Builder $query): void
    {
        $query
            ->withMax('activities as last_activity_at', 'created_at')
            ->withExists(['activities as has_upcoming_activity' => fn ($activity) => $activity
                ->whereNotNull('due_at')
                ->whereNull('completed_at')
                ->where('due_at', '>', now())]);
    }

    /**
     * Fill in the health aggregates for a single already-loaded deal, so the
     * show page gets the same two subqueries the lists get.
     */
    public function loadAggregatesForHealth(): static
    {
        return $this->loadMax('activities as last_activity_at', 'created_at')
            ->loadExists(['activities as has_upcoming_activity' => fn ($activity) => $activity
                ->whereNotNull('due_at')
                ->whereNull('completed_at')
                ->where('due_at', '>', now())]);
    }

    /**
     * How the deal is doing, or null once it is won or lost: a closed deal
     * has no health left to assess.
     */
    public function healthScore(): ?DealHealth
    {
        if ($this->stage->isClosed()) {
            return null;
        }

        $points = array_sum(array_column($this->healthSignals(), 'points'));

        return match (true) {
            $points >= self::CRITICAL_AT => DealHealth::Critical,
            $points > 0 => DealHealth::AtRisk,
            default => DealHealth::Healthy,
        };
    }

    /**
     * The signals that fired, in plain language, so the rating can explain
     * itself rather than just showing a colour. Empty for a closed deal.
     *
     * @return array<int, string>
     */
    public function reasons(): array
    {
        if ($this->stage->isClosed()) {
            return [];
        }

        return array_column($this->healthSignals(), 'reason');
    }

    /**
     * @return array<int, array{points: int, reason: string}>
     */
    protected function healthSignals(): array
    {
        if ($this->healthSignals !== null) {
            return $this->healthSignals;
        }

        $signals = [];
        $lastActivity = $this->lastActivityAt();

        // Measured from creation when nothing has been logged, so a deal
        // opened this morning is not condemned for having no history yet.
        $quietSince = $lastActivity ?? $this->created_at;
        $quietDays = (int) $quietSince?->copy()->startOfDay()->diffInDays(now()->startOfDay());

        if ($quietSince && $quietDays >= self::STALE_AFTER_DAYS) {
            $signals[] = [
                'points' => 2,
                'reason' => $lastActivity
                    ? __('No activity for :days days', ['days' => $quietDays])
                    : __('Nothing logged since it was created :days days ago', ['days' => $quietDays]),
            ];
        }

        if (! $this->hasUpcomingActivity()) {
            $signals[] = ['points' => 1, 'reason' => __('No next step scheduled')];
        }

        if ($this->closingSoonWhileEarly()) {
            $signals[] = [
                'points' => 3,
                'reason' => __('Closes :when but still in :stage', [
                    'when' => $this->expected_close_date->diffForHumans(now()->startOfDay()),
                    'stage' => $this->stage->label(),
                ]),
            ];
        }

        // stage_changed_at is stamped by DealObserver when the stage actually
        // moves, so unlike updated_at an unrelated edit no longer resets it.
        $stageDays = (int) $this->stage_changed_at?->copy()->startOfDay()->diffInDays(now()->startOfDay());

        if ($this->stage_changed_at && $stageDays >= self::SAME_STAGE_DAYS) {
            $signals[] = [
                'points' => 2,
                'reason' => __('In :stage for :days days', [
                    'stage' => $this->stage->label(),
                    'days' => $stageDays,
                ]),
            ];
        }

        return $this->healthSignals = $signals;
    }

    protected function closingSoonWhileEarly(): bool
    {
        return $this->expected_close_date !== null
            && in_array($this->stage, [DealStage::Prospecting, DealStage::Qualification], true)
            && $this->expected_close_date->lessThanOrEqualTo(now()->addDays(self::CLOSING_SOON_DAYS)->endOfDay());
    }

    /**
     * Prefers the withHealth() aggregate, then an already-loaded relation,
     * and only queries as a last resort.
     */
    protected function lastActivityAt(): ?Carbon
    {
        if (array_key_exists('last_activity_at', $this->attributes)) {
            return $this->last_activity_at ? Carbon::parse($this->last_activity_at) : null;
        }

        if ($this->relationLoaded('activities')) {
            return $this->activities->max('created_at');
        }

        return $this->activities()->max('created_at')
            ? Carbon::parse($this->activities()->max('created_at'))
            : null;
    }

    protected function hasUpcomingActivity(): bool
    {
        if (array_key_exists('has_upcoming_activity', $this->attributes)) {
            return (bool) $this->has_upcoming_activity;
        }

        if ($this->relationLoaded('activities')) {
            return $this->activities
                ->contains(fn ($activity) => $activity->due_at !== null
                    && $activity->completed_at === null
                    && $activity->due_at->isFuture());
        }

        return $this->activities()
            ->whereNotNull('due_at')
            ->whereNull('completed_at')
            ->where('due_at', '>', now())
            ->exists();
    }

    /**
     * Still in play: neither won nor lost.
     *
     * @param  Builder<Deal>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $closed = array_filter(DealStage::cases(), fn (DealStage $stage) => $stage->isClosed());

        $query->whereNotIn('stage', $closed);
    }

    /**
     * No follow-up booked: nothing due in the future and still outstanding.
     *
     * @param  Builder<Deal>  $query
     */
    public function scopeWithoutNextStep(Builder $query): void
    {
        $query->whereDoesntHave('activities', fn ($activity) => $activity
            ->whereNotNull('due_at')
            ->whereNull('completed_at')
            ->where('due_at', '>', now()));
    }

    /**
     * Nothing logged for $days. Covers deals with no activity at all, which
     * have nothing newer than the cutoff either.
     *
     * @param  Builder<Deal>  $query
     */
    public function scopeStale(Builder $query, int $days): void
    {
        $query->whereDoesntHave('activities', fn ($activity) => $activity
            ->where('created_at', '>', now()->subDays($days)));
    }

    /**
     * @param  Builder<Deal>  $query
     */
    public function scopeWithoutCloseDate(Builder $query): void
    {
        $query->whereNull('expected_close_date');
    }
}
