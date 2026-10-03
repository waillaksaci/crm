<?php

namespace App\Http\Controllers;

use App\Enums\CustomerStatus;
use App\Http\Requests\StoreCustomerRequest;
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

class CustomerController extends Controller
{
    // Laravel's base controller no longer provides this, and $this->authorize()
    // below depends on it.
    use AuthorizesRequests;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Customer::class);

        // Scoped through the relationship, so the query can only ever return
        // rows belonging to the signed-in user.
        $customers = $this->filtered($request)->paginate(15)->withQueryString();

        return view('customers.index', compact('customers'));
    }

    public function create(): View
    {
        $this->authorize('create', Customer::class);

        return view('customers.create');
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        $this->authorize('create', Customer::class);

        $customer = $request->user()->customers()->create($request->validated());

        return redirect()
            ->route('customers.show', $customer)
            ->with('success', 'Customer created.');
    }

    public function show(Customer $customer): View
    {
        $this->authorize('view', $customer);

        $customer->load(['contacts', 'deals', 'activities.user']);

        return view('customers.show', compact('customer'));
    }

    public function edit(Customer $customer): View
    {
        $this->authorize('update', $customer);

        return view('customers.edit', compact('customer'));
    }

    public function update(StoreCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $this->authorize('update', $customer);

        $customer->update($request->validated());

        return redirect()
            ->route('customers.show', $customer)
            ->with('success', 'Customer updated.');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        $this->authorize('delete', $customer);

        $customer->delete();

        return redirect()
            ->route('customers.index')
            ->with('success', 'Customer deleted.');
    }

    /**
     * The list query, filters and all. Shared by index() and export() so the
     * rows on screen and the rows in the file are the same definition.
     *
     * @return Builder<Customer>
     */
    protected function filtered(Request $request)
    {
        // The health page links here with a filter naming the problem it
        // found. Both sides go through the same scopes, so its counts and
        // these rows cannot drift apart.
        $filter = $request->query('filter');
        $userId = $request->user()->id;

        // The user's team, not only the user: teammates' customers are listed
        // and exported too. The bulk action below starts from the same scope,
        // so reads and writes cannot disagree about which rows are in play.
        return Customer::visibleTo($request->user())
            ->withCount('deals')
            ->withCount('contacts')
            ->when($filter === 'unreachable', fn ($query) => $query->unreachable())
            ->when($filter === 'without_contacts', fn ($query) => $query->withoutContacts())
            ->when($filter === 'unreachable_contacts', fn ($query) => $query
                ->whereHas('contacts', fn ($contact) => $contact->unreachable()))
            ->when($filter === 'duplicate_contacts', fn ($query) => $query
                ->whereHas('contacts', fn ($contact) => $contact->duplicated($userId)))
            ->orderBy('company_name');
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Customer::class);

        return CsvExport::stream(
            CsvExport::filename('customers'),
            ['Company name', 'Email', 'Phone', 'Industry', 'Status', 'Contacts', 'Deals', 'Created'],
            $this->filtered($request),
            fn (Customer $customer) => [
                $customer->company_name,
                $customer->email,
                $customer->phone,
                $customer->industry,
                $customer->status->label(),
                $customer->contacts_count,
                $customer->deals_count,
                $customer->created_at?->format('Y-m-d'),
            ],
        );
    }

    /**
     * Bulk status change or delete.
     *
     * Ids are never trusted on their own: the query starts from the customers
     * visible to the signed-in user's team, so an id belonging to another team
     * simply does not match and is silently ignored. Rules a query cannot
     * express, ownership included for now, are then checked per record through
     * the policy.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['array'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['activate', 'deactivate', 'delete'])],
        ]);

        $ids = $data['ids'] ?? [];

        if ($ids === []) {
            return back()->with('error', __('Nothing was selected.'));
        }

        $user = $request->user();
        $ability = $data['action'] === 'delete' ? 'delete' : 'update';

        // Scoped to the team, then filtered by policy in memory. team_id is
        // selected because the policy runs on these partly-loaded models; a
        // column left out of the select reads as null there.
        $matched = Customer::visibleTo($user)->whereKey($ids)->get(['id', 'user_id', 'team_id']);
        $allowed = $matched->filter(fn (Customer $customer) => $user->can($ability, $customer));
        $keys = $allowed->modelKeys();

        if ($data['action'] === 'delete') {
            if ($keys !== []) {
                // A mass delete fires no model events, so the cleanup the
                // observer would have done is done here, in bulk.
                Activity::purgeForSubjects((new Deal)->getMorphClass(), Deal::query()->whereIn('customer_id', $keys)->select('id'));
                Activity::purgeForSubjects((new Customer)->getMorphClass(), $keys);

                Customer::visibleTo($user)->whereKey($keys)->delete();
            }

            $outcome = new BulkOutcome(count($keys), $matched->count() - count($keys), 'customer', 'customers', 'you cannot delete them', 'Deleted');
        } else {
            $status = $data['action'] === 'activate' ? CustomerStatus::Active : CustomerStatus::Inactive;

            if ($keys !== []) {
                Customer::visibleTo($user)->whereKey($keys)->update(['status' => $status]);
            }

            $outcome = new BulkOutcome(count($keys), $matched->count() - count($keys), 'customer', 'customers', 'you cannot edit them');
        }

        return back()->with($outcome->level(), $outcome->message());
    }
}
