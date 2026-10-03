<?php

namespace App\Http\Controllers;

use App\Enums\LeadStatus;
use App\Http\Requests\StoreLeadRequest;
use App\Models\Activity;
use App\Models\Lead;
use App\Services\LeadConversionService;
use App\Support\BulkOutcome;
use App\Support\CsvExport;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Lead::class);

        $status = LeadStatus::tryFrom((string) $request->query('status'));

        $leads = $this->filtered($request)->paginate(15)->withQueryString();

        return view('leads.index', compact('leads', 'status'));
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

    /**
     * The list query, filters and all. Shared by index() and export().
     *
     * @return Builder<Lead>
     */
    protected function filtered(Request $request)
    {
        $status = LeadStatus::tryFrom((string) $request->query('status'));
        $filter = $request->query('filter');

        // The user's team, not only the user: teammates' leads are listed and
        // exported too. Reads and the bulk writes below start from the same
        // scope, so they cannot disagree about which rows are in play.
        return Lead::visibleTo($request->user())
            ->when(
                $status,
                fn ($query) => $query->where('status', $status)
            )
            // Filter the health page links to, sharing its scope.
            ->when($filter === 'neglected', fn ($query) => $query->neglected(14))
            ->orderByDesc('created_at');
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Lead::class);

        return CsvExport::stream(
            CsvExport::filename('leads'),
            ['Name', 'Company', 'Email', 'Phone', 'Source', 'Status', 'Created', 'Converted'],
            $this->filtered($request),
            fn (Lead $lead) => [
                $lead->name,
                $lead->company,
                $lead->email,
                $lead->phone,
                $lead->source,
                $lead->status->label(),
                $lead->created_at?->format('Y-m-d'),
                $lead->converted_at?->format('Y-m-d'),
            ],
        );
    }

    /**
     * Bulk status change or delete. Converted leads are excluded by the
     * policy, which forbids editing or deleting them, and are reported as
     * skipped rather than dropped without a word.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['array'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['contacted', 'qualified', 'unqualified', 'delete'])],
        ]);

        $ids = $data['ids'] ?? [];

        if ($ids === []) {
            return back()->with('error', __('Nothing was selected.'));
        }

        $user = $request->user();
        $ability = $data['action'] === 'delete' ? 'delete' : 'update';

        // team_id is selected because the policy check below runs on these
        // partly-loaded models; a column left out reads as null there.
        $matched = Lead::visibleTo($user)->whereKey($ids)->get(['id', 'user_id', 'team_id', 'status']);
        $allowed = $matched->filter(fn (Lead $lead) => $user->can($ability, $lead));
        $keys = $allowed->modelKeys();

        if ($data['action'] === 'delete') {
            if ($keys !== []) {
                Activity::purgeForSubjects((new Lead)->getMorphClass(), $keys);

                Lead::visibleTo($user)->whereKey($keys)->delete();
            }

            $outcome = new BulkOutcome(count($keys), $matched->count() - count($keys), 'lead', 'leads', 'they have already been converted', 'Deleted');
        } else {
            if ($keys !== []) {
                Lead::visibleTo($user)->whereKey($keys)->update(['status' => LeadStatus::from($data['action'])]);
            }

            $outcome = new BulkOutcome(count($keys), $matched->count() - count($keys), 'lead', 'leads', 'they have already been converted');
        }

        return back()->with($outcome->level(), $outcome->message());
    }
}
