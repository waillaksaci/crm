<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SearchController extends Controller
{
    /** Anything shorter than this matches too much to be useful. */
    protected const MIN_LENGTH = 2;

    /** Per type, so no single kind of record crowds out the rest. */
    protected const LIMIT = 5;

    /** Safe in both MySQL and SQLite string literals, unlike a backslash. */
    protected const LIKE_ESCAPE = '!';

    /**
     * Search the records of the authenticated user's team and return the
     * grouped results partial the header dropdown injects.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $term = trim((string) $request->query('q', ''));

        if (mb_strlen($term) < self::MIN_LENGTH) {
            return view('search.results', [
                'term' => $term,
                'tooShort' => true,
                'customers' => collect(),
                'contacts' => collect(),
                'leads' => collect(),
                'deals' => collect(),
            ]);
        }

        $like = '%'.$this->escapeLike($term).'%';

        $customers = Customer::visibleTo($user)
            ->where(fn ($query) => $this->matchAny($query, ['company_name', 'email', 'industry'], $like))
            ->orderBy('company_name')
            ->limit(self::LIMIT)
            ->get(['id', 'company_name', 'industry', 'email']);

        // Contacts have no team of their own; they belong to it through their
        // customer. visibleTo() takes the customers as a subquery, so this
        // stays one trip.
        $contacts = Contact::visibleTo($user)
            ->where(fn ($query) => $this->matchAny($query, ['first_name', 'last_name', 'email'], $like))
            ->with('customer:id,company_name')
            ->orderBy('last_name')
            ->limit(self::LIMIT)
            ->get(['id', 'customer_id', 'first_name', 'last_name', 'email']);

        $leads = Lead::visibleTo($user)
            ->where(fn ($query) => $this->matchAny($query, ['name', 'company', 'email'], $like))
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get(['id', 'name', 'company', 'email', 'status']);

        $deals = Deal::visibleTo($user)
            ->where(fn ($query) => $this->matchAny($query, ['title'], $like))
            ->orderByDesc('value')
            ->limit(self::LIMIT)
            ->get(['id', 'title', 'value', 'stage']);

        return view('search.results', compact('term', 'customers', 'contacts', 'leads', 'deals'))
            ->with('tooShort', false);
    }

    /**
     * OR a LIKE across several columns.
     *
     * Written raw so the ESCAPE clause travels with it: MySQL treats a
     * backslash as the escape character by default and SQLite has none at
     * all, so relying on the default would behave differently in tests than
     * in production. The column names are literals from the callers above,
     * never request data.
     *
     * @param  array<int, string>  $columns
     */
    protected function matchAny(Builder $query, array $columns, string $like): void
    {
        foreach ($columns as $index => $column) {
            $sql = $column." LIKE ? ESCAPE '".self::LIKE_ESCAPE."'";

            $index === 0
                ? $query->whereRaw($sql, [$like])
                : $query->orWhereRaw($sql, [$like]);
        }
    }

    /**
     * Neutralise LIKE wildcards so a term containing % or _ matches literally.
     */
    protected function escapeLike(string $term): string
    {
        $e = self::LIKE_ESCAPE;

        return str_replace([$e, '%', '_'], [$e.$e, $e.'%', $e.'_'], $term);
    }
}
