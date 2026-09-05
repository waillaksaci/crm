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
                'SUM(CASE WHEN updated_at >= ? THEN 1 ELSE 0 END) as this_count,
                 COALESCE(SUM(CASE WHEN updated_at >= ? THEN value ELSE 0 END), 0) as this_total,
                 COALESCE(SUM(CASE WHEN updated_at >= ? AND updated_at <= ? THEN value ELSE 0 END), 0) as last_total',
                [$monthStart, $monthStart, $lastMonthStart, $lastMonthEnd]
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

        // Shared with the header's bell: resolved once per request.
        $overdueFollowUpsCount = $overdue->count();

        $upcomingActivities = $user->activities()
            ->pending()
            ->with('subject')
            ->orderBy('due_at')
            ->limit(5)
            ->get();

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
            // Growth of the customer base this month. Null when there is no
            // prior base to compare against, so the tile omits the indicator.
            'customersChange' => $customersBefore > 0
                ? round((int) $customerStats->added_this_month / $customersBefore * 100, 1)
                : null,
            'openPipelineValue' => (float) $openPipelineValue,
            'wonThisMonthCount' => (int) $wonStats->this_count,
            'wonThisMonthValue' => (float) $wonStats->this_total,
            'wonChange' => (float) $wonStats->last_total > 0
                ? round(((float) $wonStats->this_total - (float) $wonStats->last_total) / (float) $wonStats->last_total * 100, 1)
                : null,
            'activeLeadsCount' => $activeLeadsCount,
            'dealsByStage' => $dealsByStage,
            'pipelineTotal' => (float) $dealsByStage->sum('total'),
            'overdueFollowUpsCount' => $overdueFollowUpsCount,
            'upcomingActivities' => $upcomingActivities,
            'recentActivities' => $recentActivities,
            'upcomingDeals' => $upcomingDeals,
        ]);
    }
}
