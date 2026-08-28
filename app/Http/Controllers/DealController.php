<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDealRequest;
use App\Models\Deal;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DealController extends Controller
{
    use AuthorizesRequests;

    /**
     * The valid pipeline stages, in pipeline order.
     */
    private const STAGES = ['prospecting', 'qualification', 'proposal', 'negotiation', 'won', 'lost'];

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Deal::class);

        $stage = $request->query('stage');
        $customerId = $request->query('customer');

        $deals = $request->user()
            ->deals()
            ->with('customer')
            ->when(
                in_array($stage, self::STAGES, true),
                fn ($query) => $query->where('stage', $stage)
            )
            ->when(
                $customerId,
                fn ($query) => $query->where('customer_id', $customerId)
            )
            ->orderBy('expected_close_date')
            ->paginate(20)
            ->withQueryString();

        $customers = $request->user()->customers()->orderBy('company_name')->get();

        return view('deals.index', compact('deals', 'stage', 'customerId', 'customers'));
    }

    /**
     * Display the deals pipeline, grouped by stage.
     */
    public function pipeline(Request $request): View
    {
        $this->authorize('viewAny', Deal::class);

        $deals = $request->user()->deals()->with('customer')->get();

        $board = collect(self::STAGES)->mapWithKeys(function (string $stage) use ($deals) {
            $stageDeals = $deals->where('stage', $stage);

            return [$stage => [
                'deals' => $stageDeals,
                'count' => $stageDeals->count(),
                'total' => $stageDeals->sum('value'),
            ]];
        });

        return view('deals.pipeline', compact('board'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): View
    {
        $this->authorize('create', Deal::class);

        $customers = $request->user()->customers()->orderBy('company_name')->get();

        return view('deals.create', compact('customers'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreDealRequest $request): RedirectResponse
    {
        $this->authorize('create', Deal::class);

        $deal = $request->user()->deals()->create($request->validated());

        return redirect()
            ->route('deals.show', $deal)
            ->with('success', 'Deal created.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Deal $deal): View
    {
        $this->authorize('view', $deal);

        $deal->load('customer');

        return view('deals.show', compact('deal'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, Deal $deal): View
    {
        $this->authorize('update', $deal);

        $customers = $request->user()->customers()->orderBy('company_name')->get();

        return view('deals.edit', compact('deal', 'customers'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(StoreDealRequest $request, Deal $deal): RedirectResponse
    {
        $this->authorize('update', $deal);

        $deal->update($request->validated());

        return redirect()
            ->route('deals.show', $deal)
            ->with('success', 'Deal updated.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Deal $deal): RedirectResponse
    {
        $this->authorize('delete', $deal);

        $deal->delete();

        return redirect()
            ->route('deals.index')
            ->with('success', 'Deal deleted.');
    }

    /**
     * Update the stage of the specified deal.
     */
    public function updateStage(Request $request, Deal $deal): RedirectResponse
    {
        $this->authorize('changeStage', $deal);

        $data = $request->validate([
            'stage' => ['required', 'in:'.implode(',', self::STAGES)],
        ]);

        $deal->update($data);

        return back()->with('success', 'Deal stage updated.');
    }
}
