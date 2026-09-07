<?php

namespace App\Models;

use App\Enums\DealStage;
use Carbon\Carbon;
use App\Observers\DealObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[ObservedBy(DealObserver::class)]
class Deal extends Model
{
    /** @use HasFactory<\Database\Factories\DealFactory> */
    use HasFactory;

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
     * Whole days since the last activity on this deal, for the attention
     * panel. Requires the last_activity_at aggregate to have been selected.
     */
    public function staleDays(): int
    {
        return (int) Carbon::parse($this->last_activity_at)
            ->startOfDay()
            ->diffInDays(now()->startOfDay());
    }
}
