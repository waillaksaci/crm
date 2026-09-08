<?php

namespace App\Http\Controllers;

use App\Enums\LeadStatus;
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

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Lead::class);

        $status = LeadStatus::tryFrom((string) $request->query('status'));
        $filter = $request->query('filter');

        $leads = $request->user()
            ->leads()
            ->when(
                $status,
                fn ($query) => $query->where('status', $status)
            )
            // Filter the health page links to, sharing its scope.
            ->when($filter === 'neglected', fn ($query) => $query->neglected(14))
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return view('leads.index', compact('leads', 'status', 'filter'));
    }

    public function create(): View
    {
        $this->authorize('create', Lead::class);

        return view('leads.create');
    }

    public function store(StoreLeadRequest $request): RedirectResponse
    {
        $this->authorize('create', Lead::class);

        $lead = $request->user()->leads()->create($request->validated());

        return redirect()
            ->route('leads.show', $lead)
            ->with('success', 'Lead created.');
    }

    public function show(Lead $lead): View
    {
        $this->authorize('view', $lead);

        $lead->load('activities.user');

        return view('leads.show', compact('lead'));
    }

    public function edit(Lead $lead): View
    {
        $this->authorize('update', $lead);

        return view('leads.edit', compact('lead'));
    }

    public function update(StoreLeadRequest $request, Lead $lead): RedirectResponse
    {
        $this->authorize('update', $lead);

        $lead->update($request->validated());

        return redirect()
            ->route('leads.show', $lead)
            ->with('success', 'Lead updated.');
    }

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

        $dealData = ($data['deal_title'] ?? null) ? [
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
