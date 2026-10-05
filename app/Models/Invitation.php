<?php

namespace App\Models;

use Database\Factories\InvitationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Invitation extends Model
{
    /** @use HasFactory<InvitationFactory> */
    use HasFactory;

    /**
     * Only the label comes from a form. The team, the creator, the token hash
     * and every timestamp are set by issue() and the code that accepts or
     * revokes an invitation, never from request data.
     */
    protected $fillable = [
        'label',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * Issue an invitation to the creator's team.
     *
     * Returns the invitation and the raw token. The raw token exists only in
     * the return value: the row holds its SHA-256, so a copy of the database
     * cannot be used to join a team. The hash is enough for a lookup because
     * the token is long and random, so there is nothing to brute-force.
     *
     * @return array{0: self, 1: string}
     */
    public static function issue(User $creator, ?string $label = null): array
    {
        $raw = Str::random(40);

        $invitation = new static(['label' => $label]);
        $invitation->team()->associate($creator->team_id);
        $invitation->creator()->associate($creator);
        $invitation->token_hash = hash('sha256', $raw);
        // At least a day, so a misconfigured 0 or negative TTL cannot produce
        // invitations that are expired before anyone sees them.
        $invitation->expires_at = now()->addDays(max(1, (int) config('invitations.ttl_days')));
        $invitation->save();

        return [$invitation, $raw];
    }

    /**
     * The invitation for a raw token, whatever state it is in. Callers decide
     * what to do with a used, revoked or expired one through isUsable().
     */
    public static function findByToken(string $raw): ?self
    {
        return static::lookup($raw)?->first();
    }

    /**
     * The same lookup with the row locked, for the code that is about to change
     * it. Only meaningful inside a transaction.
     */
    public static function findByTokenForUpdate(string $raw): ?self
    {
        return static::lookup($raw)?->lockForUpdate()->first();
    }

    /**
     * The query for a raw token's hash, or null for an empty string, which can
     * never be a token.
     *
     * @return Builder<Invitation>|null
     */
    private static function lookup(string $raw): ?Builder
    {
        if ($raw === '') {
            return null;
        }

        return static::query()->where('token_hash', hash('sha256', $raw));
    }

    /**
     * Whether it can still be accepted: not used, not revoked, and not past
     * its expiry. At the expiry instant itself it is already expired.
     */
    public function isUsable(): bool
    {
        return $this->used_at === null
            && $this->revoked_at === null
            && $this->expires_at->isFuture();
    }

    /**
     * Where it stands, for display: used, revoked, expired or pending. Pending
     * is exactly isUsable(): the checks run in the same terms, so the instant
     * of expiry is already expired.
     */
    public function status(): string
    {
        if ($this->used_at !== null) {
            return 'used';
        }

        if ($this->revoked_at !== null) {
            return 'revoked';
        }

        if (! $this->expires_at->isFuture()) {
            return 'expired';
        }

        return 'pending';
    }

    /**
     * The team's invitations. The column is qualified so the scope still works
     * beside a join. Written here rather than through InheritsTeamFromUser,
     * whose creating hook reads a user() relation that invitations do not have.
     *
     * @param  Builder<Invitation>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where($this->qualifyColumn('team_id'), $user->team_id);
    }

    /**
     * Invitations that can still be accepted: the same conditions as
     * isUsable(), as a query.
     *
     * @param  Builder<Invitation>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('used_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now());
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function usedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'used_by');
    }
}
