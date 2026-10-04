<?php

namespace App\Http\Controllers;

use App\Enums\DealStage;
use App\Http\Requests\StoreDealRequest;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Support\BulkOutcome;
use App\Support\CsvExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DealController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Deal::class);

        $stage = DealStage::tryFrom((string) $request->query('stage'));
        $customerId = $request->query('customer');

        $deals = $this->filtered($request)->paginate(20)->withQueryString();

        // The "filter by customer" choices are the team's customers, the same
        // ones whose deals the list can now contain. The create and edit forms
        // below stay on the user's own, because a deal's customer must still
        // belong to the deal's user.
        $customers = Customer::visibleTo($request->user())->orderBy('company_name')->get();

        return view('deals.index', compact('deals', 'stage', 'customerId', 'customers'));
    }

    /**
     * Display the deals pipeline, grouped by stage.
     */
    public function pipeline(Request $request): View
    {
        $this->authorize('viewAny', Deal::class);

        // The team's deals, so the board and its stage totals match the list.
        $deals = Deal::visibleTo($request->user())->with('customer')->withHealth()->get();

        $board = collect(DealStage::cases())->mapWithKeys(function (DealStage $stage) use ($deals) {
            $stageDeals = $deals->where('stage', $stage);

            return [$stage->value => [
                'stage' => $stage,
                'deals' => $stageDeals,
                'count' => $stageDeals->count(),
                'total' => $stageDeals->sum('value'),
            ]];
        });

        return view('deals.pipeline', compact('board'));
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Deal::class);

        $customers = Customer::visibleTo($request->user())->orderBy('company_name')->get();

        return view('deals.create', compact('customers'));
    }

    public function store(StoreDealRequest $request): RedirectResponse
    {
        $this->authorize('create', Deal::class);

        $deal = $request->user()->deals()->create($request->validated());

        return redirect()
            ->route('deals.show', $deal)
            ->with('success', 'Deal created.');
    }

    public function show(Deal $deal): View
    {
        $this->authorize('view', $deal);

        $deal->load(['customer', 'activities.user']);
        $deal->loadAggregatesForHealth();

        return view('deals.show', compact('deal'));
    }

    public function edit(Request $request, Deal $deal): View
    {
        $this->authorize('update', $deal);

        $customers = Customer::visibleTo($request->user())->orderBy('company_name')->get();

        return view('deals.edit', compact('deal', 'customers'));
    }

    public function update(StoreDealRequest $request, Deal $deal): RedirectResponse
    {
        $this->authorize('update', $deal);

        $deal->update($request->validated());

        return redirect()
            ->route('deals.show', $deal)
            ->with('success', 'Deal updated.');
    }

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
            'stage' => ['required', Rule::enum(DealStage::class)],
        ]);

        $deal->update($data);

        return back()->with('success', 'Deal stage updated.');
    }

    /**
     * The list query, filters and all. Shared by index() and export().
     *
     * @return Builder<Deal>
     */
    protected function filtered(Request $request)
    {
        $stage = DealStage::tryFrom((string) $request->query('stage'));
        $customerId = $request->query('customer');
        $filter = $request->query('filter');

        // The user's team, not only the user: teammates' deals are listed and
        // exported too. The bulk action below starts from the same scope, so
        // reads and writes cannot disagree about which rows are in play.
        return Deal::visibleTo($request->user())
            ->with('customer')
            ->withHealth()
            ->when($stage, fn ($query) => $query->where('stage', $stage))
            ->when($customerId, fn ($query) => $query->where('customer_id', $customerId))
            // Filters the health page links to, sharing its scopes.
            ->when($filter === 'without_next_step', fn ($query) => $query->open()->withoutNextStep())
            ->when($filter === 'stale', fn ($query) => $query->open()->stale(30))
            ->when($filter === 'without_close_date', fn ($query) => $query->open()->withoutCloseDate())
            ->orderByRaw('expected_close_date is null')
            ->orderBy('expected_close_date');
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Deal::class);

        return CsvExport::stream(
            CsvExport::filename('deals'),
            ['Title', 'Customer', 'Value', 'Stage', 'Expected close date', 'Created'],
            $this->filtered($request),
            fn (Deal $deal) => [
                $deal->title,
                $deal->customer?->company_name,
                number_format((float) $deal->value, 2, '.', ''),
                $deal->stage->label(),
                $deal->expected_close_date?->format('Y-m-d'),
                $deal->created_at?->format('Y-m-d'),
            ],
        );
    }

    /**
     * Bulk stage change or delete. changeStage refuses a won or lost deal, so
     * those are skipped and counted rather than quietly left alone.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['array'],
            'ids.*' => ['integer'],
            'action' => ['required', 'string'],
            'stage' => ['nullable', Rule::enum(DealStage::class)],
        ]);

        if (! in_array($data['action'], ['stage', 'delete'], true)) {
            return back()->with('error', __('Unknown action.'));
        }

        $ids = $data['ids'] ?? [];

        if ($ids === []) {
            return back()->with('error', __('Nothing was selected.'));
        }

        if ($data['action'] === 'stage' && ($data['stage'] ?? null) === null) {
            return back()->with('error', __('Choose a stage to move the deals to.'));
        }

        $user = $request->user();
        $ability = $data['action'] === 'delete' ? 'delete' : 'changeStage';

        // team_id is selected because the policy check below runs on these
        // partly-loaded models; a column left out reads as null there.
        $matched = Deal::visibleTo($user)->whereKey($ids)->get(['id', 'user_id', 'team_id', 'stage']);
        $allowed = $matched->filter(fn (Deal $deal) => $user->can($ability, $deal));
        $keys = $allowed->modelKeys();

        if ($data['action'] === 'delete') {
            if ($keys !== []) {
                Activity::purgeForSubjects((new Deal)->getMorphClass(), $keys);

                Deal::visibleTo($user)->whereKey($keys)->delete();
            }

            $outcome = new BulkOutcome(count($keys), $matched->count() - count($keys), 'deal', 'deals', 'you cannot delete them', 'Deleted');
        } else {
            $stage = DealStage::from($data['stage']);

            if ($keys !== []) {
                // A mass update fires no observer, so the stamps it would have
                // applied come from the same definition. Deals already in the
                // stage are left out, as the observer ignores a save that does
                // not move the stage. No row has a closed_at to keep, because
                // changeStage only lets open deals through.
                Deal::visibleTo($user)->whereKey($keys)->where('stage', '!=', $stage)->update([
                    'stage' => $stage,
                    ...Deal::stageChangeStamps($stage, null),
                ]);
            }

            $outcome = new BulkOutcome(count($keys), $matched->count() - count($keys), 'deal', 'deals', 'they are already closed');
        }

        return back()->with($outcome->level(), $outcome->message());
    }
}
