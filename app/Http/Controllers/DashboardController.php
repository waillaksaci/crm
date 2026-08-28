<?php

namespace App\Http\Controllers;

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

        $customerStats = $user->customers()
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active")
            ->first();

        $openPipelineValue = $user->deals()
            ->whereNotIn('stage', ['won', 'lost'])
            ->sum('value');

        $wonThisMonth = $user->deals()
            ->where('stage', 'won')
            ->whereBetween('updated_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->selectRaw('COUNT(*) as count, COALESCE(SUM(value), 0) as total')
            ->first();

        $activeLeadsCount = $user->leads()
            ->whereNotIn('status', ['converted', 'unqualified'])
            ->count();

        $leadStats = $user->leads()
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN status = 'converted' THEN 1 ELSE 0 END) as converted")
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
            ->whereNotIn('stage', ['won', 'lost'])
            ->whereNotNull('expected_close_date')
            ->orderBy('expected_close_date')
            ->limit(5)
            ->get();

        $newLeads = $user->leads()
            ->where('status', 'new')
            ->latest()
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
        ]);
    }
}
