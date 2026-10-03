<?php

namespace App\Models;

use App\Enums\LeadStatus;
use App\Models\Concerns\InheritsTeamFromUser;
use App\Observers\LeadObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[ObservedBy(LeadObserver::class)]
class Lead extends Model
{
    /** @use HasFactory<\Database\Factories\LeadFactory> */
    use HasFactory, InheritsTeamFromUser;

    protected $fillable = [
        'name',
        'company',
        'email',
        'phone',
        'source',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => LeadStatus::class,
            'converted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return MorphMany<Activity, $this>
     */
    public function activities(): MorphMany
    {
        return $this->morphMany(Activity::class, 'subject');
    }

    /**
     * Still sitting in New after $days.
     *
     * @param  Builder<Lead>  $query
     */
    public function scopeNeglected(Builder $query, int $days): void
    {
        $query->where('status', LeadStatus::New)
            ->where('created_at', '<=', now()->subDays($days));
    }
}
