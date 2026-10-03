<?php

namespace App\Models;

use App\Enums\CustomerStatus;
use App\Models\Concerns\InheritsTeamFromUser;
use App\Observers\CustomerObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[ObservedBy(CustomerObserver::class)]
class Customer extends Model
{
    /** @use HasFactory<\Database\Factories\CustomerFactory> */
    use HasFactory, InheritsTeamFromUser;

    protected $fillable = [
        'company_name',
        'email',
        'phone',
        'website',
        'industry',
        'address',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => CustomerStatus::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    /**
     * @return MorphMany<Activity, $this>
     */
    public function activities(): MorphMany
    {
        return $this->morphMany(Activity::class, 'subject');
    }

    /**
     * Nobody recorded to actually call.
     *
     * @param  Builder<Customer>  $query
     */
    public function scopeWithoutContacts(Builder $query): void
    {
        $query->whereDoesntHave('contacts');
    }

    /**
     * No email and no phone: no way to reach them at all. Empty strings count
     * as missing, since a blank form field stores one rather than null.
     *
     * @param  Builder<Customer>  $query
     */
    public function scopeUnreachable(Builder $query): void
    {
        $query
            ->where(fn ($q) => $q->whereNull('email')->orWhere('email', ''))
            ->where(fn ($q) => $q->whereNull('phone')->orWhere('phone', ''));
    }
}
