<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-baseline gap-3 min-w-0">
                <h2 class="text-2xl font-semibold tracking-tight text-ink dark:text-ink-dark truncate">
                    {{ $customer->company_name }}
                </h2>

                <x-customer-status-badge :status="$customer->status" />

                {{-- Summed from the already-loaded deals relation, not a new query. --}}
                <span class="text-sm text-muted dark:text-muted-dark whitespace-nowrap">
                    ${{ number_format($customer->deals->sum('value'), 2) }} {{ __('in deals') }}
                </span>
            </div>

            <div class="flex items-center gap-4">
                <a href="{{ route('customers.index') }}" class="text-sm text-muted dark:text-muted-dark hover:text-ink dark:hover:text-ink-dark">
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
                <div class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">
                    <div class="px-6 pt-6 flex items-center justify-between">
                        <h3 class="text-base font-semibold text-ink dark:text-ink-dark">
                            {{ __('Contacts') }} <span class="text-sm font-normal text-muted dark:text-muted-dark">({{ $customer->contacts->count() }})</span>
                        </h3>

                        <a href="{{ route('contacts.create', $customer) }}">
                            <x-secondary-button type="button">{{ __('Add Contact') }}</x-secondary-button>
                        </a>
                    </div>

                    @if ($customer->contacts->isEmpty())
                        <div class="px-6 py-10">
                            <p class="text-sm text-muted dark:text-muted-dark">{{ __('No contacts for this customer.') }}</p>
                            <a href="{{ route('contacts.create', $customer) }}" class="mt-3 inline-block text-sm font-medium text-primary-strong dark:text-primary-dark-strong underline hover:no-underline">
                                {{ __('Add contact') }}
                            </a>
                        </div>
                    @else
                        <div class="mt-4 overflow-x-auto">
                            <table class="min-w-full divide-y divide-line dark:divide-line-dark">
                                <thead>
                                    <tr>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Name') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Job title') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Email') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Phone') }}</th>
                                        <th scope="col" class="px-6 py-2 text-end text-xs font-medium text-muted dark:text-muted-dark">{{ __('Actions') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line dark:divide-line-dark">
                                    @foreach ($customer->contacts as $contact)
                                        <tr>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-ink dark:text-ink-dark">
                                                {{ $contact->first_name }} {{ $contact->last_name }}
                                                @if ($contact->is_primary)
                                                    <span class="ms-2 inline-flex items-center rounded px-1.5 py-0.5 text-xs font-medium bg-badge-neutral-tint dark:bg-badge-dark-neutral-tint text-badge-neutral-text dark:text-badge-dark-neutral-text">
                                                        {{ __('Primary') }}
                                                    </span>
                                                @endif
                                            </td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">{{ $contact->job_title ?? '—' }}</td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">{{ $contact->email ?? '—' }}</td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">{{ $contact->phone ?? '—' }}</td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-end">
                                                <a href="{{ route('contacts.edit', $contact) }}" class="font-medium text-primary-strong dark:text-primary-dark-strong hover:underline">
                                                    {{ __('Edit') }}
                                                </a>
                                                <form method="POST" action="{{ route('contacts.destroy', $contact) }}"
                                                    class="inline"
                                                    onsubmit="return confirm('{{ __('Delete this contact? This cannot be undone.') }}');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="ms-3 text-error dark:text-error-dark hover:underline">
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

                <div class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">
                    <div class="px-6 pt-6">
                        <h3 class="text-base font-semibold text-ink dark:text-ink-dark">
                            {{ __('Deals') }} <span class="text-sm font-normal text-muted dark:text-muted-dark">({{ $customer->deals->count() }})</span>
                        </h3>
                    </div>

                    @if ($customer->deals->isEmpty())
                        <div class="px-6 py-10">
                            <p class="text-sm text-muted dark:text-muted-dark">{{ __('No deals for this customer.') }}</p>
                            <a href="{{ route('deals.create') }}" class="mt-3 inline-block text-sm font-medium text-primary-strong dark:text-primary-dark-strong underline hover:no-underline">
                                {{ __('New deal') }}
                            </a>
                        </div>
                    @else
                        <div class="mt-4 overflow-x-auto">
                            <table class="min-w-full divide-y divide-line dark:divide-line-dark">
                                <thead>
                                    <tr>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Title') }}</th>
                                        <th scope="col" class="px-6 py-2 text-end text-xs font-medium text-muted dark:text-muted-dark">{{ __('Value') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Stage') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Expected close') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line dark:divide-line-dark">
                                    @foreach ($customer->deals as $deal)
                                        <tr>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm font-medium">
                                                <a href="{{ route('deals.show', $deal) }}" class="font-medium text-primary-strong dark:text-primary-dark-strong hover:underline">
                                                    {{ $deal->title }}
                                                </a>
                                            </td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-ink dark:text-ink-dark text-end tabular-nums">{{ number_format($deal->value, 2) }}</td>
                                            <td class="px-6 py-2 whitespace-nowrap">
                                                <x-deal-stage-badge :stage="$deal->stage" />
                                            </td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">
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
                <div class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">
                    <div class="p-6">
                        <h3 class="text-base font-semibold text-ink dark:text-ink-dark">{{ __('Details') }}</h3>

                        <dl class="mt-4 space-y-4">
                            <div>
                                <dt class="text-sm font-medium text-muted dark:text-muted-dark">{{ __('Email') }}</dt>
                                <dd class="mt-1 text-sm text-ink dark:text-ink-dark">{{ $customer->email ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted dark:text-muted-dark">{{ __('Phone') }}</dt>
                                <dd class="mt-1 text-sm text-ink dark:text-ink-dark">{{ $customer->phone ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted dark:text-muted-dark">{{ __('Website') }}</dt>
                                <dd class="mt-1 text-sm text-ink dark:text-ink-dark">
                                    @if ($customer->website)
                                        <a href="{{ $customer->website }}" target="_blank" rel="noopener noreferrer" class="font-medium text-primary-strong dark:text-primary-dark-strong hover:underline">
                                            {{ $customer->website }}
                                        </a>
                                    @else
                                        —
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted dark:text-muted-dark">{{ __('Industry') }}</dt>
                                <dd class="mt-1 text-sm text-ink dark:text-ink-dark">{{ $customer->industry ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted dark:text-muted-dark">{{ __('Address') }}</dt>
                                <dd class="mt-1 text-sm text-ink dark:text-ink-dark whitespace-pre-line">{{ $customer->address ?? '—' }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </div>

        </div>
    </div>
</x-app-layout>
