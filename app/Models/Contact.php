<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class Contact extends Model
{
    /** @use HasFactory<\Database\Factories\ContactFactory> */
    use HasFactory;

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'phone',
        'job_title',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Make this contact the sole primary contact for its customer.
     */
    public function makePrimary(): void
    {
        DB::transaction(function () {
            $this->customer->contacts()
                ->where('id', '!=', $this->id)
                ->update(['is_primary' => false]);

            $this->update(['is_primary' => true]);
        });
    }

    /**
     * Contacts belonging to one user, reached through their customers.
     *
     * @param  Builder<Contact>  $query
     */
    public function scopeOfUser(Builder $query, int $userId): void
    {
        $query->whereIn('customer_id', Customer::query()->where('user_id', $userId)->select('id'));
    }

    /**
     * Shares an email, or a first and last name, with another of this user's
     * contacts. One correlated EXISTS rather than grouping, so the count is
     * of the contacts involved rather than of the duplicate groups.
     *
     * @param  Builder<Contact>  $query
     */
    public function scopeDuplicated(Builder $query, int $userId): void
    {
        $query->whereExists(function ($sub) use ($userId) {
            $sub->selectRaw('1')
                ->from('contacts as duplicate')
                ->join('customers as duplicate_customer', 'duplicate_customer.id', '=', 'duplicate.customer_id')
                ->where('duplicate_customer.user_id', $userId)
                ->whereColumn('duplicate.id', '!=', 'contacts.id')
                ->where(fn ($match) => $match
                    ->where(fn ($byEmail) => $byEmail
                        ->whereNotNull('contacts.email')
                        ->where('contacts.email', '!=', '')
                        ->whereRaw('lower(duplicate.email) = lower(contacts.email)'))
                    ->orWhereRaw('lower(duplicate.first_name) = lower(contacts.first_name) and lower(duplicate.last_name) = lower(contacts.last_name)'));
        });
    }

    /**
     * No email and no phone.
     *
     * @param  Builder<Contact>  $query
     */
    public function scopeUnreachable(Builder $query): void
    {
        $query
            ->where(fn ($q) => $q->whereNull('email')->orWhere('email', ''))
            ->where(fn ($q) => $q->whereNull('phone')->orWhere('phone', ''));
    }
}
