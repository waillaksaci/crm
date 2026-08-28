<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Dashboard') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            {{-- Stat cards --}}
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <p class="text-sm font-medium text-gray-500">{{ __('Customers') }}</p>
                    <p class="mt-1 text-2xl font-semibold text-gray-900">{{ number_format($totalCustomers) }}</p>
                    <p class="mt-1 text-xs text-gray-500">{{ number_format($activeCustomers) }} {{ __('active') }}</p>
                </div>

                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <p class="text-sm font-medium text-gray-500">{{ __('Open Pipeline') }}</p>
                    <p class="mt-1 text-2xl font-semibold text-gray-900">${{ number_format($openPipelineValue, 2) }}</p>
                    <p class="mt-1 text-xs text-gray-500">{{ __('deals not yet won or lost') }}</p>
                </div>

                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <p class="text-sm font-medium text-gray-500">{{ __('Won This Month') }}</p>
                    <p class="mt-1 text-2xl font-semibold text-gray-900">${{ number_format($wonThisMonthValue, 2) }}</p>
                    <p class="mt-1 text-xs text-gray-500">{{ number_format($wonThisMonthCount) }} {{ __('deals') }}</p>
                </div>

                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <p class="text-sm font-medium text-gray-500">{{ __('Active Leads') }}</p>
                    <p class="mt-1 text-2xl font-semibold text-gray-900">{{ number_format($activeLeadsCount) }}</p>
                    <p class="mt-1 text-xs text-gray-500">{{ __('not converted or unqualified') }}</p>
                </div>

                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <p class="text-sm font-medium text-gray-500">{{ __('Conversion Rate') }}</p>
                    <p class="mt-1 text-2xl font-semibold text-gray-900">{{ number_format($conversionRate, 1) }}%</p>
                    <p class="mt-1 text-xs text-gray-500">{{ __('leads converted to customers') }}</p>
                </div>
            </div>

            {{-- Pipeline breakdown --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-medium text-gray-900">{{ __('Deals by Stage') }}</h3>

                <div class="mt-4 flex flex-wrap gap-3">
                    @forelse (['prospecting', 'qualification', 'proposal', 'negotiation', 'won', 'lost'] as $stage)
                        <div class="flex items-center gap-2 px-3 py-1.5 rounded-md bg-gray-50 border border-gray-200">
                            <x-deal-stage-badge :stage="$stage" />
                            <span class="text-sm font-medium text-gray-700">{{ $dealsByStage->get($stage, 0) }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-gray-500">{{ __('No deals yet.') }}</p>
                    @endforelse
                </div>
            </div>

            {{-- Lists --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">

                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 pb-0">
                        <h3 class="text-lg font-medium text-gray-900">{{ __('Upcoming Deals') }}</h3>
                    </div>

                    @if ($upcomingDeals->isEmpty())
                        <p class="p-6 text-sm text-gray-500">{{ __('No upcoming deals.') }}</p>
                    @else
                        <ul class="mt-4 divide-y divide-gray-200">
                            @foreach ($upcomingDeals as $deal)
                                <li class="px-6 py-3">
                                    <a href="{{ route('deals.show', $deal) }}" class="block hover:bg-gray-50 -mx-6 -my-3 px-6 py-3">
                                        <p class="text-sm font-medium text-indigo-600">{{ $deal->title }}</p>
                                        <p class="mt-1 text-xs text-gray-500">{{ $deal->customer->company_name }}</p>
                                        <div class="mt-1 flex items-center justify-between">
                                            <span class="text-xs text-gray-500">
                                                {{ $deal->expected_close_date->format('M j, Y') }}
                                            </span>
                                            <span class="text-sm font-semibold text-gray-900">
                                                ${{ number_format($deal->value, 2) }}
                                            </span>
                                        </div>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 pb-0">
                        <h3 class="text-lg font-medium text-gray-900">{{ __('New Leads') }}</h3>
                    </div>

                    @if ($newLeads->isEmpty())
                        <p class="p-6 text-sm text-gray-500">{{ __('No new leads.') }}</p>
                    @else
                        <ul class="mt-4 divide-y divide-gray-200">
                            @foreach ($newLeads as $lead)
                                <li class="px-6 py-3">
                                    <a href="{{ route('leads.show', $lead) }}" class="block hover:bg-gray-50 -mx-6 -my-3 px-6 py-3">
                                        <p class="text-sm font-medium text-indigo-600">{{ $lead->name }}</p>
                                        <p class="mt-1 text-xs text-gray-500">{{ $lead->company ?? '—' }}</p>
                                        <p class="mt-1 text-xs text-gray-500">{{ $lead->created_at->diffForHumans() }}</p>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 pb-0">
                        <h3 class="text-lg font-medium text-gray-900">{{ __('Recent Customers') }}</h3>
                    </div>

                    @if ($recentCustomers->isEmpty())
                        <p class="p-6 text-sm text-gray-500">{{ __('No customers yet.') }}</p>
                    @else
                        <ul class="mt-4 divide-y divide-gray-200">
                            @foreach ($recentCustomers as $customer)
                                <li class="px-6 py-3">
                                    <a href="{{ route('customers.show', $customer) }}" class="block hover:bg-gray-50 -mx-6 -my-3 px-6 py-3">
                                        <p class="text-sm font-medium text-indigo-600">{{ $customer->company_name }}</p>
                                        <p class="mt-1 text-xs text-gray-500">{{ $customer->created_at->diffForHumans() }}</p>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

            </div>

        </div>
    </div>
</x-app-layout>
