<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-baseline gap-3 min-w-0">
                <h2 class="text-2xl font-semibold tracking-tight text-ink truncate">
                    {{ $customer->company_name }}
                </h2>

                <x-customer-status-badge :status="$customer->status" />

                {{-- Summed from the already-loaded deals relation, not a new query. --}}
                <span class="text-sm text-muted whitespace-nowrap">
                    ${{ number_format($customer->deals->sum('value'), 2) }} {{ __('in deals') }}
                </span>
            </div>

            <div class="flex items-center gap-4">
                <a href="{{ route('customers.index') }}" class="text-sm text-muted hover:text-ink">
                    {{ __('Back to customers') }}
                </a>

                <a href="{{ route('customers.edit', $customer) }}">
                    <x-secondary-button type="button">{{ __('Edit') }}</x-secondary-button>
                </a>

                <form method="POST" action="{{ route('customers.destroy', $customer) }}"
                    onsubmit="return confirm('{{ __('Delete this customer? This cannot be undone.') }}');">
                    @csrf
                    @method('DELETE')
                    <x-danger-button type="submit">{{ __('Delete') }}</x-danger-button>
                </form>
            </div>
        </div>
    </x-slot>

    <div class="pb-16">
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3 lg:items-start">

            <div class="lg:col-span-2 space-y-6">
                <div class="bg-surface border border-line overflow-hidden rounded-md">
                    <div class="px-6 pt-6 flex items-center justify-between">
                        <h3 class="text-base font-semibold text-ink">
                            {{ __('Contacts') }} <span class="text-sm font-normal text-muted">({{ $customer->contacts->count() }})</span>
                        </h3>

                        <a href="{{ route('contacts.create', $customer) }}">
                            <x-secondary-button type="button">{{ __('Add Contact') }}</x-secondary-button>
                        </a>
                    </div>

                    @if ($customer->contacts->isEmpty())
                        <div class="px-6 py-10">
                            <p class="text-sm text-muted">{{ __('No contacts for this customer.') }}</p>
                            <a href="{{ route('contacts.create', $customer) }}" class="mt-3 inline-block text-sm font-medium text-ink underline hover:no-underline">
                                {{ __('Add contact') }}
                            </a>
                        </div>
                    @else
                        <div class="mt-4 overflow-x-auto">
                            <table class="min-w-full divide-y divide-divider">
                                <thead>
                                    <tr>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Name') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Job title') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Email') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Phone') }}</th>
                                        <th scope="col" class="px-6 py-2 text-end text-xs font-medium text-muted">{{ __('Actions') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-divider">
                                    @foreach ($customer->contacts as $contact)
                                        <tr>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-ink">
                                                {{ $contact->first_name }} {{ $contact->last_name }}
                                                @if ($contact->is_primary)
                                                    <span class="ms-2 inline-flex items-center rounded px-1.5 py-0.5 text-xs font-medium bg-badge-slate/10 text-badge-slate">
                                                        {{ __('Primary') }}
                                                    </span>
                                                @endif
                                            </td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted">{{ $contact->job_title ?? '—' }}</td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted">{{ $contact->email ?? '—' }}</td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted">{{ $contact->phone ?? '—' }}</td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-end">
                                                <a href="{{ route('contacts.edit', $contact) }}" class="font-medium text-ink hover:underline">
                                                    {{ __('Edit') }}
                                                </a>
                                                <form method="POST" action="{{ route('contacts.destroy', $contact) }}"
                                                    class="inline"
                                                    onsubmit="return confirm('{{ __('Delete this contact? This cannot be undone.') }}');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="ms-3 text-badge-red hover:underline">
                                                        {{ __('Delete') }}
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                <div class="bg-surface border border-line overflow-hidden rounded-md">
                    <div class="px-6 pt-6">
                        <h3 class="text-base font-semibold text-ink">
                            {{ __('Deals') }} <span class="text-sm font-normal text-muted">({{ $customer->deals->count() }})</span>
                        </h3>
                    </div>

                    @if ($customer->deals->isEmpty())
                        <div class="px-6 py-10">
                            <p class="text-sm text-muted">{{ __('No deals for this customer.') }}</p>
                            <a href="{{ route('deals.create') }}" class="mt-3 inline-block text-sm font-medium text-ink underline hover:no-underline">
                                {{ __('New deal') }}
                            </a>
                        </div>
                    @else
                        <div class="mt-4 overflow-x-auto">
                            <table class="min-w-full divide-y divide-divider">
                                <thead>
                                    <tr>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Title') }}</th>
                                        <th scope="col" class="px-6 py-2 text-end text-xs font-medium text-muted">{{ __('Value') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Stage') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Expected close') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-divider">
                                    @foreach ($customer->deals as $deal)
                                        <tr>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm font-medium">
                                                <a href="{{ route('deals.show', $deal) }}" class="font-medium text-ink hover:underline">
                                                    {{ $deal->title }}
                                                </a>
                                            </td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-ink text-end">{{ number_format($deal->value, 2) }}</td>
                                            <td class="px-6 py-2 whitespace-nowrap">
                                                <x-deal-stage-badge :stage="$deal->stage" />
                                            </td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted">
                                                {{ $deal->expected_close_date?->format('M j, Y') ?? '—' }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                <x-activity-timeline :subject="$customer" type="customers" />
            </div>

            <div class="space-y-6">
                <div class="bg-surface border border-line overflow-hidden rounded-md">
                    <div class="p-6">
                        <h3 class="text-base font-semibold text-ink">{{ __('Details') }}</h3>

                        <dl class="mt-4 space-y-4">
                            <div>
                                <dt class="text-sm font-medium text-muted">{{ __('Email') }}</dt>
                                <dd class="mt-1 text-sm text-ink">{{ $customer->email ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted">{{ __('Phone') }}</dt>
                                <dd class="mt-1 text-sm text-ink">{{ $customer->phone ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted">{{ __('Website') }}</dt>
                                <dd class="mt-1 text-sm text-ink">
                                    @if ($customer->website)
                                        <a href="{{ $customer->website }}" target="_blank" rel="noopener noreferrer" class="font-medium text-ink hover:underline">
                                            {{ $customer->website }}
                                        </a>
                                    @else
                                        —
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted">{{ __('Industry') }}</dt>
                                <dd class="mt-1 text-sm text-ink">{{ $customer->industry ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted">{{ __('Address') }}</dt>
                                <dd class="mt-1 text-sm text-ink whitespace-pre-line">{{ $customer->address ?? '—' }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </div>

        </div>
    </div>
</x-app-layout>
