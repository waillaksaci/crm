<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContactRequest;
use App\Models\Contact;
use App\Models\Customer;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ContactController extends Controller
{
    use AuthorizesRequests;

    /**
     * Show the form for creating a new contact for the given customer.
     */
    public function create(Customer $customer): View
    {
        $this->authorize('create', [Contact::class, $customer]);

        return view('contacts.create', compact('customer'));
    }

    /**
     * Store a newly created contact for the given customer.
     */
    public function store(StoreContactRequest $request, Customer $customer): RedirectResponse
    {
        $this->authorize('create', [Contact::class, $customer]);

        $data = $request->validated();
        $isPrimary = $request->boolean('is_primary');
        unset($data['is_primary']);

        $contact = $customer->contacts()->create($data);

        if ($isPrimary || $customer->contacts()->count() === 1) {
            $contact->makePrimary();
        }

        return redirect()
            ->route('customers.show', $customer)
            ->with('success', 'Contact added.');
    }

    /**
     * Show the form for editing the specified contact.
     */
    public function edit(Contact $contact): View
    {
        $this->authorize('update', $contact);

        return view('contacts.edit', compact('contact'));
    }

    /**
     * Update the specified contact in storage.
     */
    public function update(StoreContactRequest $request, Contact $contact): RedirectResponse
    {
        $this->authorize('update', $contact);

        $data = $request->validated();
        $isPrimary = $request->boolean('is_primary');
        unset($data['is_primary']);

        $contact->update($data);

        if ($isPrimary) {
            $contact->makePrimary();
        }

        return redirect()
            ->route('customers.show', $contact->customer)
            ->with('success', 'Contact updated.');
    }

    /**
     * Remove the specified contact from storage.
     */
    public function destroy(Contact $contact): RedirectResponse
    {
        $this->authorize('delete', $contact);

        $customer = $contact->customer;

        $contact->delete();

        return redirect()
            ->route('customers.show', $customer)
            ->with('success', 'Contact deleted.');
    }
}
