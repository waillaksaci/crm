<x-app-layout>
    <x-slot name="header">
        <h2 class="text-2xl font-semibold tracking-tight text-ink">
            {{ __('Dashboard') }}
        </h2>
    </x-slot>

    <div class="pb-16">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            {{-- Stat cards --}}
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <div class="bg-surface border border-line overflow-hidden rounded-md p-6">
                    <p class="text-sm font-medium text-muted">{{ __('Customers') }}</p>
                    <p class="mt-1 text-xl font-semibold text-ink">{{ number_format($totalCustomers) }}</p>
                    <p class="mt-1 text-xs text-muted">{{ number_format($activeCustomers) }} {{ __('active') }}</p>
                </div>

                <div class="bg-surface border border-line overflow-hidden rounded-md p-6">
                    <p class="text-sm font-medium text-muted">{{ __('Open Pipeline') }}</p>
                    <p class="mt-1 text-xl font-semibold text-ink">${{ number_format($openPipelineValue, 2) }}</p>
                    <p class="mt-1 text-xs text-muted">{{ __('deals not yet won or lost') }}</p>
                </div>

                <div class="bg-surface border border-line overflow-hidden rounded-md p-6">
                    <p class="text-sm font-medium text-muted">{{ __('Won This Month') }}</p>
                    <p class="mt-1 text-xl font-semibold text-ink">${{ number_format($wonThisMonthValue, 2) }}</p>
                    <p class="mt-1 text-xs text-muted">{{ number_format($wonThisMonthCount) }} {{ __('deals') }}</p>
                </div>

                <div class="bg-surface border border-line overflow-hidden rounded-md p-6">
                    <p class="text-sm font-medium text-muted">{{ __('Active Leads') }}</p>
                    <p class="mt-1 text-xl font-semibold text-ink">{{ number_format($activeLeadsCount) }}</p>
                    <p class="mt-1 text-xs text-muted">{{ __('not converted or unqualified') }}</p>
                </div>

                <div class="bg-surface border border-line overflow-hidden rounded-md p-6">
                    <p class="text-sm font-medium text-muted">{{ __('Conversion Rate') }}</p>
                    <p class="mt-1 text-xl font-semibold text-ink">{{ number_format($conversionRate, 1) }}%</p>
                    <p class="mt-1 text-xs text-muted">{{ __('leads converted to customers') }}</p>
                </div>
            </div>

            {{-- Pipeline breakdown --}}
            <div class="bg-surface border border-line overflow-hidden rounded-md p-6">
                <h3 class="text-base font-semibold text-ink">{{ __('Deals by Stage') }}</h3>

                <div class="mt-4 flex flex-wrap gap-3">
                    @forelse (\App\Enums\DealStage::cases() as $stage)
                        <div class="flex items-center gap-2 px-3 py-1.5 rounded-md border border-line">
                            <x-deal-stage-badge :stage="$stage" />
                            <span class="text-sm font-medium text-ink">{{ $dealsByStage->get($stage->value, 0) }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-muted">{{ __('No deals yet.') }}</p>
                    @endforelse
                </div>
            </div>

            {{-- Lists --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">

                <div class="bg-surface border border-line overflow-hidden rounded-md">
                    <div class="p-6 pb-0">
                        <h3 class="text-base font-semibold text-ink">{{ __('Upcoming Deals') }}</h3>
                    </div>

                    @if ($upcomingDeals->isEmpty())
                        <div class="p-6">
                            <p class="text-sm text-muted">{{ __('No upcoming deals.') }}</p>
                            <a href="{{ route('deals.create') }}" class="mt-3 inline-block text-sm font-medium text-ink underline hover:no-underline">{{ __('New deal') }}</a>
                        </div>
                    @else
                        <ul class="mt-4 divide-y divide-divider">
                            @foreach ($upcomingDeals as $deal)
                                <li class="px-6 py-3">
                                    <a href="{{ route('deals.show', $deal) }}" class="block hover:bg-canvas -mx-6 -my-3 px-6 py-3">
                                        <p class="text-sm font-medium text-ink">{{ $deal->title }}</p>
                                        <p class="mt-1 text-xs text-muted">{{ $deal->customer->company_name }}</p>
                                        <div class="mt-1 flex items-center justify-between">
                                            <span class="text-xs text-muted">
                                                {{ $deal->expected_close_date->format('M j, Y') }}
                                            </span>
                                            <span class="text-sm font-semibold text-ink">
                                                ${{ number_format($deal->value, 2) }}
                                            </span>
                                        </div>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div class="bg-surface border border-line overflow-hidden rounded-md">
                    <div class="p-6 pb-0">
                        <h3 class="text-base font-semibold text-ink">{{ __('New Leads') }}</h3>
                    </div>

                    @if ($newLeads->isEmpty())
                        <div class="p-6">
                            <p class="text-sm text-muted">{{ __('No new leads.') }}</p>
                            <a href="{{ route('leads.create') }}" class="mt-3 inline-block text-sm font-medium text-ink underline hover:no-underline">{{ __('New lead') }}</a>
                        </div>
                    @else
                        <ul class="mt-4 divide-y divide-divider">
                            @foreach ($newLeads as $lead)
                                <li class="px-6 py-3">
                                    <a href="{{ route('leads.show', $lead) }}" class="block hover:bg-canvas -mx-6 -my-3 px-6 py-3">
                                        <p class="text-sm font-medium text-ink">{{ $lead->name }}</p>
                                        <p class="mt-1 text-xs text-muted">{{ $lead->company ?? '—' }}</p>
                                        <p class="mt-1 text-xs text-muted">{{ $lead->created_at->diffForHumans() }}</p>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div class="bg-surface border border-line overflow-hidden rounded-md">
                    <div class="p-6 pb-0">
                        <h3 class="text-base font-semibold text-ink">{{ __('Recent Customers') }}</h3>
                    </div>

                    @if ($recentCustomers->isEmpty())
                        <div class="p-6">
                            <p class="text-sm text-muted">{{ __('No customers yet.') }}</p>
                            <a href="{{ route('customers.create') }}" class="mt-3 inline-block text-sm font-medium text-ink underline hover:no-underline">{{ __('New customer') }}</a>
                        </div>
                    @else
                        <ul class="mt-4 divide-y divide-divider">
                            @foreach ($recentCustomers as $customer)
                                <li class="px-6 py-3">
                                    <a href="{{ route('customers.show', $customer) }}" class="block hover:bg-canvas -mx-6 -my-3 px-6 py-3">
                                        <p class="text-sm font-medium text-ink">{{ $customer->company_name }}</p>
                                        <p class="mt-1 text-xs text-muted">{{ $customer->created_at->diffForHumans() }}</p>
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
