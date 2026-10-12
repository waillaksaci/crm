<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-baseline gap-3">
                <h2 class="text-2xl font-semibold tracking-tight text-ink dark:text-ink-dark">
                    {{ __('Customers') }}
                </h2>

                <span class="text-sm text-muted dark:text-muted-dark">{{ number_format($customers->total()) }}</span>
            </div>

            <div class="flex items-center gap-4">
                <a href="{{ route('customers.export', request()->query()) }}"
                    class="text-sm text-muted dark:text-muted-dark hover:text-ink dark:hover:text-ink-dark">
                    {{ __('Export CSV') }}
                </a>

                <a href="{{ route('customers.create') }}">
                    <x-primary-button>{{ __('New Customer') }}</x-primary-button>
                </a>
            </div>
        </div>
    </x-slot>

    <div class="pb-16">
        <div>
            <div class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden rounded-md">
                @if ($customers->isEmpty())
                    <div class="px-6 py-16 text-center">
                        <p class="text-sm text-muted dark:text-muted-dark">{{ __('No customers yet.') }}</p>
                        <a href="{{ route('customers.create') }}" class="mt-3 inline-block text-sm font-medium text-primary-strong dark:text-primary-dark-strong underline hover:no-underline">
                            {{ __('New customer') }}
                        </a>
                    </div>
                @else
                    <x-bulk-actions :action="route('customers.bulk')" noun="customers" id="bulk-customers">
                        <x-slot name="actions">
                            <x-bulk-action-button form="bulk-customers" action="activate">{{ __('Set active') }}</x-bulk-action-button>
                            <x-bulk-action-button form="bulk-customers" action="deactivate">{{ __('Set inactive') }}</x-bulk-action-button>
                            <x-bulk-action-button form="bulk-customers" action="delete" noun="customers"
                                confirm="{{ __('Delete :count :noun? This cannot be undone.') }}"
                                class="text-error dark:text-error-dark">{{ __('Delete') }}</x-bulk-action-button>
                        </x-slot>

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-line dark:divide-line-dark">
                                <thead>
                                    <tr>
                                        <th scope="col" class="px-6 py-2 w-8"><x-bulk-checkbox all form="bulk-customers" /></th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Company') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Email') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Phone') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Industry') }}</th>
                                        <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted dark:text-muted-dark">{{ __('Status') }}</th>
                                        <th scope="col" class="px-6 py-2 text-end text-xs font-medium text-muted dark:text-muted-dark">{{ __('Deals') }}</th>
                                        <th scope="col" class="px-6 py-2 text-end text-xs font-medium text-muted dark:text-muted-dark">{{ __('Contacts') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line dark:divide-line-dark">
                                    @foreach ($customers as $customer)
                                        <tr class="hover:bg-canvas dark:hover:bg-canvas-dark">
                                            <td class="px-6 py-2 w-8"><x-bulk-checkbox :id="$customer->id" form="bulk-customers" /></td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm font-medium">
                                                <a href="{{ route('customers.show', $customer) }}" class="font-medium text-primary-strong dark:text-primary-dark-strong hover:underline">
                                                    {{ $customer->company_name }}
                                                </a>
                                            </td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">{{ $customer->email ?? '—' }}</td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">{{ $customer->phone ?? '—' }}</td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark">{{ $customer->industry ?? '—' }}</td>
                                            <td class="px-6 py-2 whitespace-nowrap">
                                                <x-customer-status-badge :status="$customer->status" />
                                            </td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark text-end tabular-nums">{{ $customer->deals_count }}</td>
                                            <td class="px-6 py-2 whitespace-nowrap text-sm text-muted dark:text-muted-dark text-end tabular-nums">{{ $customer->contacts_count }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </x-bulk-actions>

                    @if ($customers->hasPages())
                        <div class="px-6 py-4 border-t border-line dark:border-line-dark">
                            {{ $customers->links() }}
                        </div>
                    @endif
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
