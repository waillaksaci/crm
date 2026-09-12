<?php

namespace App\Http\Controllers;

use App\Enums\CustomerStatus;
use App\Enums\DealStage;
use App\Enums\LeadStatus;
use App\Support\OverdueFollowUps;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /** An open deal is stale once nothing has been logged against it for this long. */
    protected const STALE_AFTER_DAYS = 14;

    /** A deal closing inside this window wants a next step booked. */
    protected const CLOSING_WITHIN_DAYS = 7;

    /** A lead left in New this long has been neglected. */
    protected const NEGLECTED_AFTER_DAYS = 3;

    /** Rows fetched per detection. The panel is a prompt, not a report. */
    protected const ATTENTION_LIMIT = 10;

    /** Won deals each month needs before the month-over-month move means anything. */
    protected const MIN_DEALS_FOR_TREND = 3;

    /**
     * Display the dashboard.
     */
    public function index(Request $request, OverdueFollowUps $overdue): View
    {
        $user = $request->user();

        $closedStages = array_filter(DealStage::cases(), fn (DealStage $stage) => $stage->isClosed());

        $monthStart = now()->startOfMonth();
        $lastMonthStart = now()->subMonthNoOverflow()->startOfMonth();
        $lastMonthEnd = now()->subMonthNoOverflow()->endOfMonth();

        // Total, active, and how many arrived this month — one pass.
        $customerStats = $user->customers()
            ->selectRaw(
                'COUNT(*) as total,
                 SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as active,
                 SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as added_this_month',
                [CustomerStatus::Active->value, $monthStart]
            )
            ->first();

        $openPipelineValue = $user->deals()
            ->whereNotIn('stage', $closedStages)
            ->sum('value');

        // This month and last month side by side, so the won tile can show a
        // real month-over-month move without a second round trip.
        $wonStats = $user->deals()
            ->where('stage', DealStage::Won)
            ->selectRaw(
                'SUM(CASE WHEN closed_at >= ? THEN 1 ELSE 0 END) as this_count,
                 COALESCE(SUM(CASE WHEN closed_at >= ? THEN value ELSE 0 END), 0) as this_total,
                 SUM(CASE WHEN closed_at >= ? AND closed_at <= ? THEN 1 ELSE 0 END) as last_count,
                 COALESCE(SUM(CASE WHEN closed_at >= ? AND closed_at <= ? THEN value ELSE 0 END), 0) as last_total',
                [$monthStart, $monthStart, $lastMonthStart, $lastMonthEnd, $lastMonthStart, $lastMonthEnd]
            )
            ->first();

        $activeLeadsCount = $user->leads()
            ->whereNotIn('status', [LeadStatus::Converted, LeadStatus::Unqualified])
            ->count();

        // Count and value per stage, for the breakdown bars.
        $dealsByStage = $user->deals()
            ->selectRaw('stage, COUNT(*) as count, COALESCE(SUM(value), 0) as total')
            ->groupBy('stage')
            ->get()
            ->keyBy(fn ($row) => $row->stage->value);

        // --- Attention panel -------------------------------------------
        // Each detection is one scoped query. Overdue commitments come from
        // the request-scoped aggregate the header bell already resolved, so
        // they add nothing here.
        $overdueFollowUpsCount = $overdue->count();
        $overdueActivities = $overdue->recent();

        // Follow-ups still ahead of us but landing before midnight.
        $dueTodayActivities = $user->activities()
            ->whereNotNull('due_at')
            ->whereNull('completed_at')
            ->whereBetween('due_at', [now(), now()->endOfDay()])
            ->with('subject')
            ->orderBy('due_at')
            ->limit(self::ATTENTION_LIMIT)
            ->get();

        // Open deals with nothing logged in a fortnight. "No activity at all"
        // needs no separate branch: a deal with none has no activity newer
        // than the cutoff either. withMax adds a subquery, not a round trip.
        $staleDeals = $user->deals()
            ->whereNotIn('stage', $closedStages)
            ->withMax('activities as last_activity_at', 'created_at')
            ->whereDoesntHave(
                'activities',
                fn ($activity) => $activity->where('created_at', '>', now()->subDays(self::STALE_AFTER_DAYS))
            )
            // A deal with a follow-up already booked is not neglected, whatever
            // its last log says. Same query, and it keeps the panel from
            // calling one deal both cold and due today.
            ->whereDoesntHave('activities', fn ($activity) => $activity
                ->whereNotNull('due_at')
                ->whereNull('completed_at')
                ->where('due_at', '>', now()))
            ->orderByDesc('value')
            ->limit(self::ATTENTION_LIMIT)
            ->get();

        // Closing within the week with no follow-up booked.
        $closingWithoutNextStep = $user->deals()
            ->whereNotIn('stage', $closedStages)
            ->whereNotNull('expected_close_date')
            ->whereBetween('expected_close_date', [now()->startOfDay(), now()->addDays(self::CLOSING_WITHIN_DAYS)->endOfDay()])
            ->whereDoesntHave('activities', fn ($activity) => $activity
                ->whereNotNull('due_at')
                ->whereNull('completed_at')
                ->where('due_at', '>', now()))
            ->orderBy('expected_close_date')
            ->limit(self::ATTENTION_LIMIT)
            ->get();

        // Leads nobody has moved off New.
        $neglectedLeads = $user->leads()
            ->where('status', LeadStatus::New)
            ->where('created_at', '<=', now()->subDays(self::NEGLECTED_AFTER_DAYS))
            ->oldest()
            ->limit(self::ATTENTION_LIMIT)
            ->get();

        // Each deal earns one row, at its highest urgency: a deal that is both
        // cold and closing this week is listed as cold, not twice.
        $closingWithoutNextStep = $closingWithoutNextStep
            ->reject(fn ($deal) => $staleDeals->contains('id', $deal->id))
            ->values();

        $attentionCount = $overdueFollowUpsCount
            + $staleDeals->count()
            + $closingWithoutNextStep->count()
            + $neglectedLeads->count()
            + $dueTodayActivities->count();

        $recentActivities = $user->activities()
            ->with('subject')
            ->latest()
            ->limit(8)
            ->get();

        $upcomingDeals = $user->deals()
            ->with('customer')
            ->whereNotIn('stage', $closedStages)
            ->whereNotNull('expected_close_date')
            ->orderBy('expected_close_date')
            ->limit(6)
            ->get();

        $customersBefore = (int) $customerStats->total - (int) $customerStats->added_this_month;

        return view('dashboard', [
            'totalCustomers' => (int) $customerStats->total,
            'activeCustomers' => (int) $customerStats->active,
            'customersChange' => $this->percentageChange(
                (int) $customerStats->total,
                $customersBefore,
            ),
            'openPipelineValue' => (float) $openPipelineValue,
            'wonThisMonthCount' => (int) $wonStats->this_count,
            'wonThisMonthValue' => (float) $wonStats->this_total,
            // A percentage built on one or two deals swings wildly on a single
            // close, so the move is only shown once both months have enough.
            'wonChange' => min((int) $wonStats->this_count, (int) $wonStats->last_count) >= self::MIN_DEALS_FOR_TREND
                ? $this->percentageChange((float) $wonStats->this_total, (float) $wonStats->last_total)
                : null,
            'activeLeadsCount' => $activeLeadsCount,
            'dealsByStage' => $dealsByStage,
            'pipelineTotal' => (float) $dealsByStage->sum('total'),
            'overdueFollowUpsCount' => $overdueFollowUpsCount,
            'overdueActivities' => $overdueActivities,
            'dueTodayActivities' => $dueTodayActivities,
            'staleDeals' => $staleDeals,
            'closingWithoutNextStep' => $closingWithoutNextStep,
            'neglectedLeads' => $neglectedLeads,
            'attentionCount' => $attentionCount,
            'recentActivities' => $recentActivities,
            'upcomingDeals' => $upcomingDeals,
        ]);
    }

    /**
     * Movement from $prior to $current as a percentage.
     *
     * Null whenever either side is zero: with no prior there is nothing to
     * divide by, and with nothing in the current period the honest -100% is
     * just noise beside a tile already reading zero.
     */
    protected function percentageChange(float $current, float $prior): ?float
    {
        if ($prior <= 0.0 || $current <= 0.0) {
            return null;
        }

        return round(($current - $prior) / $prior * 100, 1);
    }
}
