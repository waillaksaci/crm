<?php

namespace App\Http\Controllers;

use App\Enums\CustomerStatus;
use App\Enums\DealStage;
use App\Enums\LeadStatus;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Display the dashboard.
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        $closedStages = array_filter(DealStage::cases(), fn (DealStage $stage) => $stage->isClosed());

        $customerStats = $user->customers()
            ->selectRaw('COUNT(*) as total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as active', [CustomerStatus::Active->value])
            ->first();

        $openPipelineValue = $user->deals()
            ->whereNotIn('stage', $closedStages)
            ->sum('value');

        $wonThisMonth = $user->deals()
            ->where('stage', DealStage::Won)
            ->whereBetween('updated_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->selectRaw('COUNT(*) as count, COALESCE(SUM(value), 0) as total')
            ->first();

        $activeLeadsCount = $user->leads()
            ->whereNotIn('status', [LeadStatus::Converted, LeadStatus::Unqualified])
            ->count();

        $leadStats = $user->leads()
            ->selectRaw('COUNT(*) as total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as converted', [LeadStatus::Converted->value])
            ->first();

        $conversionRate = $leadStats->total > 0
            ? round($leadStats->converted / $leadStats->total * 100, 1)
            : 0.0;

        $dealsByStage = $user->deals()
            ->selectRaw('stage, COUNT(*) as count')
            ->groupBy('stage')
            ->pluck('count', 'stage');

        $upcomingDeals = $user->deals()
            ->with('customer')
            ->whereNotIn('stage', $closedStages)
            ->whereNotNull('expected_close_date')
            ->orderBy('expected_close_date')
            ->limit(5)
            ->get();

        $newLeads = $user->leads()
            ->where('status', LeadStatus::New)
            ->latest()
            ->limit(5)
            ->get();

        $overdueFollowUpsCount = $user->activities()->overdue()->count();

        $upcomingActivities = $user->activities()
            ->pending()
            ->with('subject')
            ->orderBy('due_at')
            ->limit(5)
            ->get();

        $recentCustomers = $user->customers()
            ->latest()
            ->limit(5)
            ->get();

        return view('dashboard', [
            'totalCustomers' => (int) $customerStats->total,
            'activeCustomers' => (int) $customerStats->active,
            'openPipelineValue' => (float) $openPipelineValue,
            'wonThisMonthCount' => (int) $wonThisMonth->count,
            'wonThisMonthValue' => (float) $wonThisMonth->total,
            'activeLeadsCount' => $activeLeadsCount,
            'conversionRate' => $conversionRate,
            'dealsByStage' => $dealsByStage,
            'upcomingDeals' => $upcomingDeals,
            'newLeads' => $newLeads,
            'recentCustomers' => $recentCustomers,
            'overdueFollowUpsCount' => $overdueFollowUpsCount,
            'upcomingActivities' => $upcomingActivities,
        ]);
    }
}
