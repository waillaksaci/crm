<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLeadRequest;
use App\Models\Lead;
use App\Services\LeadConversionService;
use DomainException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LeadController extends Controller
{
    use AuthorizesRequests;

    /**
     * The statuses a lead can be filtered by on the index page. Includes
     * "converted", unlike the statuses selectable on the create/edit form.
     */
    private const FILTERABLE_STATUSES = ['new', 'contacted', 'qualified', 'unqualified', 'converted'];

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Lead::class);

        $status = $request->query('status');

        $leads = $request->user()
            ->leads()
            ->when(
                in_array($status, self::FILTERABLE_STATUSES, true),
                fn ($query) => $query->where('status', $status)
            )
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return view('leads.index', compact('leads', 'status'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        $this->authorize('create', Lead::class);

        return view('leads.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreLeadRequest $request): RedirectResponse
    {
        $this->authorize('create', Lead::class);

        $lead = $request->user()->leads()->create($request->validated());

        return redirect()
            ->route('leads.show', $lead)
            ->with('success', 'Lead created.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Lead $lead): View
    {
        $this->authorize('view', $lead);

        return view('leads.show', compact('lead'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Lead $lead): View
    {
        $this->authorize('update', $lead);

        return view('leads.edit', compact('lead'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(StoreLeadRequest $request, Lead $lead): RedirectResponse
    {
        $this->authorize('update', $lead);

        $lead->update($request->validated());

        return redirect()
            ->route('leads.show', $lead)
            ->with('success', 'Lead updated.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Lead $lead): RedirectResponse
    {
        $this->authorize('delete', $lead);

        $lead->delete();

        return redirect()
            ->route('leads.index')
            ->with('success', 'Lead deleted.');
    }

    /**
     * Convert the specified lead into a customer.
     */
    public function convert(Request $request, Lead $lead, LeadConversionService $converter): RedirectResponse
    {
        $this->authorize('convert', $lead);

        $data = $request->validate([
            'deal_title' => ['nullable', 'string', 'max:255'],
            'deal_value' => ['nullable', 'numeric', 'min:0'],
        ]);

        $dealData = $data['deal_title'] ? [
            'title' => $data['deal_title'],
            'value' => $data['deal_value'] ?? 0,
        ] : null;

        try {
            $customer = $converter->convert($lead, $dealData);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('customers.show', $customer)
            ->with('success', 'Lead converted to customer.');
    }
}
