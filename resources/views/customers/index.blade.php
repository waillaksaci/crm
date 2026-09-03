<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-baseline gap-3">
                <h2 class="text-2xl font-semibold tracking-tight text-ink">
                    {{ __('Customers') }}
                </h2>

                <span class="text-sm text-muted">{{ number_format($customers->total()) }}</span>
            </div>

            <a href="{{ route('customers.create') }}">
                <x-primary-button>{{ __('New Customer') }}</x-primary-button>
            </a>
        </div>
    </x-slot>

    <div class="pb-16">
        <div>
            <div class="bg-surface border border-line overflow-hidden rounded-md">
                @if ($customers->isEmpty())
                    <div class="px-6 py-16 text-center">
                        <p class="text-sm text-muted">{{ __('No customers yet.') }}</p>
                        <a href="{{ route('customers.create') }}" class="mt-3 inline-block text-sm font-medium text-ink underline hover:no-underline">
                            {{ __('New customer') }}
                        </a>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-divider">
                            <thead>
                                <tr>
                                    <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Company') }}</th>
                                    <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Email') }}</th>
                                    <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Phone') }}</th>
                                    <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Industry') }}</th>
                                    <th scope="col" class="px-6 py-2 text-start text-xs font-medium text-muted">{{ __('Status') }}</th>
                                    <th scope="col" class="px-6 py-2 text-end text-xs font-medium text-muted">{{ __('Deals') }}</th>
                                    <th scope="col" class="px-6 py-2 text-end text-xs font-medium text-muted">{{ __('Contacts') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-divider">
                                @foreach ($customers as $customer)
                                    <tr class="hover:bg-canvas">
                                        <td class="px-6 py-2 whitespace-nowrap text-sm font-medium">
                                            <a href="{{ route('customers.show', $customer) }}" class="font-medium text-ink hover:underline">
                                                {{ $customer->company_name }}
                                            </a>
                                        </td>
                                        <td class="px-6 py-2 whitespace-nowrap text-sm text-muted">{{ $customer->email ?? '—' }}</td>
                                        <td class="px-6 py-2 whitespace-nowrap text-sm text-muted">{{ $customer->phone ?? '—' }}</td>
                                        <td class="px-6 py-2 whitespace-nowrap text-sm text-muted">{{ $customer->industry ?? '—' }}</td>
                                        <td class="px-6 py-2 whitespace-nowrap">
                                            <x-customer-status-badge :status="$customer->status" />
                                        </td>
                                        <td class="px-6 py-2 whitespace-nowrap text-sm text-muted text-end">{{ $customer->deals_count }}</td>
                                        <td class="px-6 py-2 whitespace-nowrap text-sm text-muted text-end">{{ $customer->contacts_count }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="px-6 py-4 border-t border-divider">
                        {{ $customers->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
