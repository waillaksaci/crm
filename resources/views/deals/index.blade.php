<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('Deals') }}
            </h2>

            <div class="flex items-center gap-4">
                <a href="{{ route('deals.pipeline') }}" class="text-sm text-gray-600 hover:text-gray-900">
                    {{ __('View Pipeline') }}
                </a>

                <a href="{{ route('deals.create') }}">
                    <x-primary-button>{{ __('New Deal') }}</x-primary-button>
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">

                <form method="GET" action="{{ route('deals.index') }}"
                    class="px-6 py-4 border-b border-gray-200 flex flex-wrap items-end gap-4">
                    <div>
                        <x-input-label for="stage" value="Stage" />
                        <select id="stage" name="stage"
                            class="mt-1 block border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm">
                            <option value="">{{ __('All stages') }}</option>
                            <option value="prospecting" @selected($stage === 'prospecting')>Prospecting</option>
                            <option value="qualification" @selected($stage === 'qualification')>Qualification</option>
                            <option value="proposal" @selected($stage === 'proposal')>Proposal</option>
                            <option value="negotiation" @selected($stage === 'negotiation')>Negotiation</option>
                            <option value="won" @selected($stage === 'won')>Won</option>
                            <option value="lost" @selected($stage === 'lost')>Lost</option>
                        </select>
                    </div>

                    <div>
                        <x-input-label for="customer" value="Customer" />
                        <select id="customer" name="customer"
                            class="mt-1 block border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm">
                            <option value="">{{ __('All customers') }}</option>
                            @foreach ($customers as $customer)
                                <option value="{{ $customer->id }}" @selected((string) $customerId === (string) $customer->id)>
                                    {{ $customer->company_name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <x-secondary-button type="submit">{{ __('Filter') }}</x-secondary-button>

                    @if ($stage || $customerId)
                        <a href="{{ route('deals.index') }}" class="text-sm text-gray-600 hover:text-gray-900">
                            {{ __('Clear filters') }}
                        </a>
                    @endif
                </form>

                @if ($deals->isEmpty())
                    <div class="p-6 text-center">
                        <p class="text-sm text-gray-500">
                            {{ __('No deals found.') }}
                        </p>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-start text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('Title') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('Customer') }}</th>
                                    <th scope="col" class="px-6 py-3 text-end text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('Value') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('Stage') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('Expected close') }}</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                @foreach ($deals as $deal)
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                            <a href="{{ route('deals.show', $deal) }}" class="text-indigo-600 hover:text-indigo-900">
                                                {{ $deal->title }}
                                            </a>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <a href="{{ route('customers.show', $deal->customer) }}" class="text-indigo-600 hover:text-indigo-900">
                                                {{ $deal->customer->company_name }}
                                            </a>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 text-end">${{ number_format($deal->value, 2) }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <x-deal-stage-badge :stage="$deal->stage" />
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            {{ $deal->expected_close_date?->format('M j, Y') ?? '—' }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="px-6 py-4 border-t border-gray-200">
                        {{ $deals->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
