<x-app-layout>
    <x-slot name="header">
        <h2 class="text-2xl font-semibold tracking-tight text-ink dark:text-ink-dark">
            {{ __('Dashboard') }}
        </h2>
    </x-slot>

    @php
        // Shared by the two metric tiles that can afford a real comparison.
        $trend = function (?float $change) {
            if ($change === null) {
                return null;
            }

            return [
                'up' => $change >= 0,
                'label' => ($change >= 0 ? '+' : '').number_format($change, 1).'%',
            ];
        };
    @endphp

    <div class="pb-16">
        <div class="grid grid-cols-12 gap-4">

            {{-- Metric tiles --}}
            @php
                $customersTrend = $trend($customersChange);
                $wonTrend = $trend($wonChange);
            @endphp

            <div class="col-span-12 sm:col-span-6 lg:col-span-3 bg-surface dark:bg-elevated-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none rounded-md p-5">
                <p class="text-sm font-medium text-muted dark:text-muted-dark">{{ __('Customers') }}</p>
                <div class="mt-1 flex items-baseline gap-2">
                    <p class="text-2xl font-semibold text-ink dark:text-ink-dark">{{ number_format($totalCustomers) }}</p>
                    @if ($customersTrend)
                        <span @class([
                            'text-xs font-medium',
                            'text-badge-success-text dark:text-badge-dark-success-text' => $customersTrend['up'],
                            'text-error dark:text-error-dark' => ! $customersTrend['up'],
                        ])>
                            <span aria-hidden="true">{{ $customersTrend['up'] ? '↑' : '↓' }}</span>
                            {{ $customersTrend['label'] }}
                        </span>
                    @endif
                </div>
                <p class="mt-1 text-xs text-muted dark:text-muted-dark">{{ number_format($activeCustomers) }} {{ __('active') }}</p>
            </div>

            <div class="col-span-12 sm:col-span-6 lg:col-span-3 bg-surface dark:bg-elevated-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none rounded-md p-5">
                <p class="text-sm font-medium text-muted dark:text-muted-dark">{{ __('Open Pipeline') }}</p>
                <p class="mt-1 text-2xl font-semibold text-ink dark:text-ink-dark">${{ number_format($openPipelineValue, 0) }}</p>
                <p class="mt-1 text-xs text-muted dark:text-muted-dark">{{ __('deals not yet won or lost') }}</p>
            </div>

            <div class="col-span-12 sm:col-span-6 lg:col-span-3 bg-surface dark:bg-elevated-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none rounded-md p-5">
                <p class="text-sm font-medium text-muted dark:text-muted-dark">{{ __('Won This Month') }}</p>
                <div class="mt-1 flex items-baseline gap-2">
                    <p class="text-2xl font-semibold text-ink dark:text-ink-dark">${{ number_format($wonThisMonthValue, 0) }}</p>
                    @if ($wonTrend)
                        <span @class([
                            'text-xs font-medium',
                            'text-badge-success-text dark:text-badge-dark-success-text' => $wonTrend['up'],
                            'text-error dark:text-error-dark' => ! $wonTrend['up'],
                        ])>
                            <span aria-hidden="true">{{ $wonTrend['up'] ? '↑' : '↓' }}</span>
                            {{ $wonTrend['label'] }}
                        </span>
                    @endif
                </div>
                <p class="mt-1 text-xs text-muted dark:text-muted-dark">{{ number_format($wonThisMonthCount) }} {{ __('deals') }}</p>
            </div>

            <div class="col-span-12 sm:col-span-6 lg:col-span-3 bg-surface dark:bg-elevated-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none rounded-md p-5">
                <p class="text-sm font-medium text-muted dark:text-muted-dark">{{ __('Active Leads') }}</p>
                <p class="mt-1 text-2xl font-semibold text-ink dark:text-ink-dark">{{ number_format($activeLeadsCount) }}</p>
                <p class="mt-1 text-xs text-muted dark:text-muted-dark">{{ __('not converted or unqualified') }}</p>
            </div>

            {{-- Pipeline breakdown --}}
            <div class="col-span-12 lg:col-span-8 bg-surface dark:bg-elevated-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none rounded-md p-5">
                <div class="flex items-baseline justify-between">
                    <h3 class="text-base font-semibold text-ink dark:text-ink-dark">{{ __('Pipeline by Stage') }}</h3>
                    <span class="text-xs text-muted dark:text-muted-dark">${{ number_format($pipelineTotal, 0) }} {{ __('total') }}</span>
                </div>

                @if ($dealsByStage->isEmpty())
                    <p class="mt-4 text-sm text-muted dark:text-muted-dark">{{ __('No deals yet.') }}</p>
                @else
                    <div class="mt-4 space-y-2.5">
                        @foreach (\App\Enums\DealStage::cases() as $stage)
                            @php
                                $row = $dealsByStage->get($stage->value);
                                $count = $row ? (int) $row->count : 0;
                                $total = $row ? (float) $row->total : 0.0;
                                $share = $pipelineTotal > 0 ? $total / $pipelineTotal * 100 : 0;
                            @endphp

                            <div class="flex items-center gap-3">
                                <span class="w-24 shrink-0 text-sm text-ink dark:text-ink-dark">{{ $stage->label() }}</span>

                                <div class="flex-1 h-2 rounded bg-line dark:bg-line-dark overflow-hidden">
                                    <div class="h-full rounded bg-primary dark:bg-primary-dark" style="width: {{ round($share, 2) }}%"></div>
                                </div>

                                <span class="w-8 shrink-0 text-end text-xs text-muted dark:text-muted-dark">{{ $count }}</span>
                                <span class="w-24 shrink-0 text-end text-sm text-ink dark:text-ink-dark tabular-nums">${{ number_format($total, 0) }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Follow-ups --}}
            <div class="col-span-12 lg:col-span-4 bg-surface dark:bg-elevated-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none rounded-md p-5">
                <h3 class="text-base font-semibold text-ink dark:text-ink-dark">{{ __('Follow-ups') }}</h3>

                <div class="mt-3 flex items-baseline gap-2">
                    <p @class([
                        'text-2xl font-semibold',
                        'text-error dark:text-error-dark' => $overdueFollowUpsCount > 0,
                        'text-ink dark:text-ink-dark' => $overdueFollowUpsCount === 0,
                    ])>{{ number_format($overdueFollowUpsCount) }}</p>
                    <p class="text-xs text-muted dark:text-muted-dark">{{ __('overdue') }}</p>
                </div>

                <p class="mt-4 text-xs font-medium text-muted dark:text-muted-dark">{{ __('Upcoming') }}</p>

                @if ($upcomingActivities->isEmpty())
                    <p class="mt-2 text-sm text-muted dark:text-muted-dark">{{ __('Nothing scheduled.') }}</p>
                @else
                    <ul class="mt-2 divide-y divide-line dark:divide-line-dark">
                        @foreach ($upcomingActivities as $activity)
                            <li class="py-2 flex items-baseline justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm text-ink dark:text-ink-dark truncate">{{ $activity->body }}</p>
                                    @if ($activity->subjectLabel())
                                        <a href="{{ $activity->subjectUrl() }}" class="text-xs text-muted dark:text-muted-dark hover:text-ink dark:hover:text-ink-dark hover:underline">
                                            {{ $activity->subjectLabel() }}
                                        </a>
                                    @else
                                        <span class="text-xs text-muted dark:text-muted-dark">—</span>
                                    @endif
                                </div>
                                <span class="shrink-0 text-xs text-muted dark:text-muted-dark">{{ $activity->due_at->format('M j') }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            {{-- Recent activity --}}
            <div class="col-span-12 lg:col-span-6 bg-surface dark:bg-elevated-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none rounded-md p-5">
                <h3 class="text-base font-semibold text-ink dark:text-ink-dark">{{ __('Recent Activity') }}</h3>

                @if ($recentActivities->isEmpty())
                    <p class="mt-4 text-sm text-muted dark:text-muted-dark">{{ __('Nothing logged yet.') }}</p>
                @else
                    <ul class="mt-3 divide-y divide-line dark:divide-line-dark">
                        @foreach ($recentActivities as $activity)
                            <li class="py-2 flex gap-3">
                                <span class="shrink-0 flex items-center h-[1.4rem]">
                                    <svg class="w-[18px] h-[18px] text-muted dark:text-muted-dark" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $activity->type->icon() }}" />
                                    </svg>
                                </span>

                                <div class="min-w-0 flex-1">
                                    <p class="text-sm text-ink dark:text-ink-dark truncate">{{ $activity->body }}</p>
                                    <div class="flex flex-wrap items-center gap-x-2 text-xs text-muted dark:text-muted-dark">
                                        @if ($activity->subjectLabel())
                                            <a href="{{ $activity->subjectUrl() }}" class="hover:text-ink dark:hover:text-ink-dark hover:underline truncate">
                                                {{ $activity->subjectLabel() }}
                                            </a>
                                        @else
                                            <span>—</span>
                                        @endif
                                        <span aria-hidden="true">·</span>
                                        <time datetime="{{ $activity->created_at->toIso8601String() }}">
                                            {{ $activity->created_at->diffForHumans() }}
                                        </time>
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            {{-- Upcoming deals --}}
            <div class="col-span-12 lg:col-span-6 bg-surface dark:bg-elevated-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none rounded-md p-5">
                <h3 class="text-base font-semibold text-ink dark:text-ink-dark">{{ __('Upcoming Deals') }}</h3>

                @if ($upcomingDeals->isEmpty())
                    <div class="mt-4">
                        <p class="text-sm text-muted dark:text-muted-dark">{{ __('No upcoming deals.') }}</p>
                        <a href="{{ route('deals.create') }}" class="mt-3 inline-block text-sm font-medium text-primary dark:text-primary-dark underline hover:no-underline">
                            {{ __('New deal') }}
                        </a>
                    </div>
                @else
                    <ul class="mt-3 divide-y divide-line dark:divide-line-dark">
                        @foreach ($upcomingDeals as $deal)
                            <li class="py-2 flex items-baseline justify-between gap-3">
                                <div class="min-w-0">
                                    <a href="{{ route('deals.show', $deal) }}" class="text-sm font-medium text-primary dark:text-primary-dark hover:underline truncate block">
                                        {{ $deal->title }}
                                    </a>
                                    <p class="text-xs text-muted dark:text-muted-dark truncate">{{ $deal->customer->company_name }}</p>
                                </div>

                                <div class="shrink-0 text-end">
                                    <p class="text-sm text-ink dark:text-ink-dark tabular-nums">${{ number_format($deal->value, 0) }}</p>
                                    <p class="text-xs text-muted dark:text-muted-dark">{{ $deal->expected_close_date->format('M j') }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

        </div>
    </div>
</x-app-layout>
