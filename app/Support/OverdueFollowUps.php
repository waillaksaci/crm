<?php

namespace App\Support;

use App\Models\Activity;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Support\Collection;

/**
 * The authenticated user's overdue follow-ups, resolved once per request.
 *
 * The header renders on every page and the dashboard shows the same figure,
 * so both read through this instead of each running their own COUNT.
 */
class OverdueFollowUps
{
    /**
     * The user the memoised values belong to, so a container reused across
     * requests (Octane) cannot serve one user's count to another.
     */
    protected ?int $userId = null;

    protected ?int $count = null;

    /** @var Collection<int, Activity>|null */
    protected ?Collection $recent = null;

    public function __construct(protected AuthFactory $auth) {}

    /**
     * How many follow-ups are past due. One aggregate query per request.
     */
    public function count(): int
    {
        $this->forgetIfUserChanged();

        if ($this->count !== null) {
            return $this->count;
        }

        $user = $this->auth->guard()->user();

        return $this->count = $user
            ? $user->activities()->overdue()->count()
            : 0;
    }

    /**
     * The most recently due overdue follow-ups, newest due first.
     *
     * Skips the query entirely when the count is zero, which is the common
     * case and keeps quiet pages at the cost of the count alone.
     *
     * @return Collection<int, Activity>
     */
    public function recent(int $limit = 8): Collection
    {
        $this->forgetIfUserChanged();

        if ($this->recent !== null) {
            return $this->recent;
        }

        if ($this->count() === 0) {
            return $this->recent = new Collection;
        }

        return $this->recent = $this->auth->guard()->user()
            ->activities()
            ->overdue()
            ->with('subject')
            ->orderByDesc('due_at')
            ->limit($limit)
            ->get();
    }

    protected function forgetIfUserChanged(): void
    {
        $id = $this->auth->guard()->id();

        if ($id !== $this->userId) {
            $this->userId = $id;
            $this->count = null;
            $this->recent = null;
        }
    }
}
