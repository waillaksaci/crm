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

    /**
     * A customer with contacts always has exactly one primary. Removing or
     * demoting the primary hands the role on rather than leaving none.
     */
    protected static function booted(): void
    {
        static::deleted(function (Contact $contact) {
            if ($contact->is_primary) {
                $contact->handOnPrimary();
            }
        });

        static::updated(function (Contact $contact) {
            if ($contact->wasChanged('is_primary') && ! $contact->is_primary) {
                $contact->handOnPrimary();
            }
        });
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
            // Locking the whole set first means two promotions for the same
            // customer queue up behind each other instead of interleaving.
            static::lockContactsOf($this->customer_id);

            static::query()
                ->where('customer_id', $this->customer_id)
                ->whereKeyNot($this->id)
                ->update(['is_primary' => false]);

            $this->update(['is_primary' => true]);
        });
    }

    /**
     * After this contact stopped being primary, promote the oldest other
     * contact. With no other contact to take it, this one keeps the role.
     */
    protected function handOnPrimary(): void
    {
        DB::transaction(function () {
            $contacts = static::lockContactsOf($this->customer_id);

            if ($contacts->contains('is_primary', true)) {
                return;
            }

            $successor = $contacts->firstWhere('id', '!=', $this->id);

            if ($successor === null) {
                if (! $this->exists) {
                    return;
                }

                $successor = $this;

                // Keep the in-memory model in step with the row, without
                // saving it again and re-entering the updated hook.
                $this->forceFill(['is_primary' => true])->syncOriginalAttribute('is_primary');
            }

            // A query update fires no model events, so this cannot recurse.
            static::query()->whereKey($successor->id)->update(['is_primary' => true]);
        });
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, Contact>
     */
    protected static function lockContactsOf(int $customerId)
    {
        return static::query()
            ->where('customer_id', $customerId)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'is_primary']);
    }

    /**
     * Contacts of the customers visible to the user's team. A contact has no
     * team_id of its own; it follows its customer. One query: the customers
     * are a subquery.
     *
     * @param  Builder<Contact>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn('contacts.customer_id', Customer::visibleTo($user)->select('customers.id'));
    }

    /**
     * Shares an email, or a first and last name, with another contact of the
     * user's team. One correlated EXISTS rather than grouping, so the count is
     * of the contacts involved rather than of the duplicate groups.
     *
     * Only the other contact is looked for across the team. The contact being
     * tested is not limited here: callers pair this with visibleTo(), or reach
     * contacts through the team's customers, as the health report and the
     * customer list filter both do. Left unlimited, a contact of another team
     * that happened to match one of the user's would be flagged too.
     *
     * @param  Builder<Contact>  $query
     */
    public function scopeDuplicated(Builder $query, User $user): void
    {
        $query->whereExists(function ($sub) use ($user) {
            $sub->selectRaw('1')
                ->from('contacts as duplicate')
                ->join('customers as duplicate_customer', 'duplicate_customer.id', '=', 'duplicate.customer_id')
                ->where('duplicate_customer.team_id', $user->team_id)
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
