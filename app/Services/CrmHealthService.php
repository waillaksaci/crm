<?php

namespace App\Services;

use App\Enums\HealthSeverity;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\User;

class CrmHealthService
{
    /** A deal with nothing logged for this long is stale. */
    protected const STALE_DEAL_DAYS = 30;

    /** A lead still in New after this long has been left. */
    protected const NEGLECTED_LEAD_DAYS = 14;

    /**
     * Count every check over one user's team and score the result.
     *
     * Scoring, stated plainly: each check knows the population it applies to
     * (all customers, all contacts, open deals, and so on). A check's dirty
     * share is count / population, so a check against a population of one
     * cannot outweigh one against a population of a thousand. Those shares are
     * averaged weighted by severity, and the score is what is left:
     *
     *     score = 100 * (1 - sum(share * weight) / sum(weight))
     *
     * Checks whose population is empty are left out of both sums, so a CRM
     * with no leads yet is not marked down for having no good ones. With no
     * records at all there is nothing to be wrong, and the score is 100.
     * Rounded to a whole number: the inputs are counts, and a decimal place
     * would suggest a precision this does not have.
     *
     * @return array{score: int, issues: array<int, array{key: string, title: string, count: int, severity: HealthSeverity, why: string, route: string}>, totals: array<string, int>}
     */
    public function report(User $user): array
    {
        $totals = $this->totals($user);
        $checks = $this->checks($user, $totals);

        $weighted = 0.0;
        $weightTotal = 0;

        foreach ($checks as $check) {
            if ($check['population'] === 0) {
                continue;
            }

            $weight = $check['severity']->weight();
            $weighted += ($check['count'] / $check['population']) * $weight;
            $weightTotal += $weight;
        }

        $score = $weightTotal === 0
            ? 100
            : (int) round((1 - $weighted / $weightTotal) * 100);

        $issues = array_values(array_filter($checks, fn (array $check) => $check['count'] > 0));

        // population is scoring machinery, not something the page shows.
        $issues = array_map(
            fn (array $check) => array_diff_key($check, ['population' => null]),
            $issues
        );

        usort(
            $issues,
            fn (array $a, array $b) => [$b['severity']->weight(), $b['count']] <=> [$a['severity']->weight(), $a['count']]
        );

        return ['score' => $score, 'issues' => $issues, 'totals' => $totals];
    }

    /**
     * Population sizes, four aggregate queries. Open deals are counted
     * separately because most deal checks only apply to deals still in play.
     *
     * @return array<string, int>
     */
    protected function totals(User $user): array
    {
        return [
            'customers' => Customer::visibleTo($user)->count(),
            'contacts' => Contact::visibleTo($user)->count(),
            'deals' => Deal::visibleTo($user)->count(),
            'open_deals' => Deal::visibleTo($user)->open()->count(),
            'leads' => Lead::visibleTo($user)->count(),
        ];
    }

    /**
     * One query per check, each scoped to the user's team.
     *
     * @param  array<string, int>  $totals
     * @return array<int, array{key: string, title: string, count: int, population: int, severity: HealthSeverity, why: string, route: string}>
     */
    protected function checks(User $user, array $totals): array
    {
        return [
            [
                'key' => 'unreachable_customers',
                'title' => __('Customers with no email or phone'),
                'count' => Customer::visibleTo($user)->unreachable()->count(),
                'population' => $totals['customers'],
                'severity' => HealthSeverity::Critical,
                'why' => __('There is no way to contact these companies at all.'),
                'route' => route('customers.index', ['filter' => 'unreachable']),
            ],
            [
                'key' => 'customers_without_contacts',
                'title' => __('Customers with no contacts'),
                'count' => Customer::visibleTo($user)->withoutContacts()->count(),
                'population' => $totals['customers'],
                'severity' => HealthSeverity::Critical,
                'why' => __('Nobody is recorded at these companies to actually call.'),
                'route' => route('customers.index', ['filter' => 'without_contacts']),
            ],
            [
                'key' => 'deals_without_next_step',
                'title' => __('Open deals with no next action'),
                'count' => Deal::visibleTo($user)->open()->withoutNextStep()->count(),
                'population' => $totals['open_deals'],
                'severity' => HealthSeverity::Critical,
                'why' => __('Nothing is scheduled, so these deals rely on someone remembering.'),
                'route' => route('deals.index', ['filter' => 'without_next_step']),
            ],
            [
                'key' => 'stale_deals',
                'title' => __('Open deals with no recent activity'),
                'count' => Deal::visibleTo($user)->open()->stale(self::STALE_DEAL_DAYS)->count(),
                'population' => $totals['open_deals'],
                'severity' => HealthSeverity::Warning,
                'why' => __('Nothing has been logged against these for :days days.', ['days' => self::STALE_DEAL_DAYS]),
                'route' => route('deals.index', ['filter' => 'stale']),
            ],
            [
                'key' => 'neglected_leads',
                'title' => __('Leads left in New'),
                'count' => Lead::visibleTo($user)->neglected(self::NEGLECTED_LEAD_DAYS)->count(),
                'population' => $totals['leads'],
                'severity' => HealthSeverity::Warning,
                'why' => __('These have sat untouched for over :days days and are going cold.', ['days' => self::NEGLECTED_LEAD_DAYS]),
                'route' => route('leads.index', ['filter' => 'neglected']),
            ],
            [
                'key' => 'unreachable_contacts',
                'title' => __('Contacts with no email or phone'),
                'count' => Contact::visibleTo($user)->unreachable()->count(),
                'population' => $totals['contacts'],
                'severity' => HealthSeverity::Warning,
                'why' => __('A name on its own cannot be contacted.'),
                'route' => route('customers.index', ['filter' => 'unreachable_contacts']),
            ],
            [
                'key' => 'duplicate_contacts',
                'title' => __('Duplicate contacts'),
                'count' => Contact::visibleTo($user)->duplicated($user)->count(),
                'population' => $totals['contacts'],
                'severity' => HealthSeverity::Minor,
                'why' => __('These share an email address, or a first and last name, with another contact.'),
                'route' => route('customers.index', ['filter' => 'duplicate_contacts']),
            ],
            [
                'key' => 'deals_without_close_date',
                'title' => __('Open deals with no expected close date'),
                'count' => Deal::visibleTo($user)->open()->withoutCloseDate()->count(),
                'population' => $totals['open_deals'],
                'severity' => HealthSeverity::Minor,
                'why' => __('Without a date these cannot be forecast or chased.'),
                'route' => route('deals.index', ['filter' => 'without_close_date']),
            ],
        ];
    }
}
