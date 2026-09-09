<x-app-layout>
    <x-slot name="header">
        <h2 class="text-2xl font-semibold tracking-tight text-ink dark:text-ink-dark">
            {{ __('CRM Health') }}
        </h2>
    </x-slot>

    @php
        $tone = match (true) {
            $score >= 90 => 'text-success dark:text-success-dark',
            $score >= 70 => 'text-warning dark:text-warning-dark',
            default => 'text-error dark:text-error-dark',
        };
    @endphp

    <div class="pb-16">
        <div class="grid grid-cols-12 gap-4 items-start">

            {{-- Score --}}
            <div class="col-span-12 lg:col-span-4 bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none rounded-md p-6">
                <p class="text-sm font-medium text-muted dark:text-muted-dark">{{ __('Overall score') }}</p>

                <p class="mt-2 text-5xl font-semibold tracking-tight {{ $tone }}">{{ $score }}<span class="text-2xl">%</span></p>

                <p class="mt-2 text-sm text-muted dark:text-muted-dark">
                    {{ __('The share of your records that are clean, weighted by how much each problem matters.') }}
                </p>

                <dl class="mt-4 pt-4 border-t border-line dark:border-line-dark grid grid-cols-2 gap-y-2 text-sm">
                    <dt class="text-muted dark:text-muted-dark">{{ __('Customers') }}</dt>
                    <dd class="text-end text-ink dark:text-ink-dark tabular-nums">{{ number_format($totals['customers']) }}</dd>

                    <dt class="text-muted dark:text-muted-dark">{{ __('Contacts') }}</dt>
                    <dd class="text-end text-ink dark:text-ink-dark tabular-nums">{{ number_format($totals['contacts']) }}</dd>

                    <dt class="text-muted dark:text-muted-dark">{{ __('Open deals') }}</dt>
                    <dd class="text-end text-ink dark:text-ink-dark tabular-nums">{{ number_format($totals['open_deals']) }}</dd>

                    <dt class="text-muted dark:text-muted-dark">{{ __('Leads') }}</dt>
                    <dd class="text-end text-ink dark:text-ink-dark tabular-nums">{{ number_format($totals['leads']) }}</dd>
                </dl>
            </div>

            {{-- Issues --}}
            <div class="col-span-12 lg:col-span-8 bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none rounded-md p-6">
                <h3 class="text-base font-semibold text-ink dark:text-ink-dark">{{ __('What to fix') }}</h3>

                @if ($issues === [])
                    <p class="mt-4 text-sm text-muted dark:text-muted-dark">
                        {{ __('Nothing to fix. Every check passed.') }}
                    </p>
                @else
                    <ul class="mt-3 divide-y divide-line dark:divide-line-dark">
                        @foreach ($issues as $issue)
                            <li class="py-3 flex items-start justify-between gap-4">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="text-sm font-medium text-ink dark:text-ink-dark">{{ $issue['title'] }}</span>

                                        <span class="inline-flex items-center rounded px-1.5 py-0.5 text-xs font-medium {{ $issue['severity']->badgeClasses() }}">
                                            {{ $issue['severity']->label() }}
                                        </span>
                                    </div>

                                    <p class="mt-1 text-sm text-muted dark:text-muted-dark">{{ $issue['why'] }}</p>
                                </div>

                                <div class="shrink-0 text-end">
                                    <p class="text-sm font-semibold text-ink dark:text-ink-dark tabular-nums">{{ number_format($issue['count']) }}</p>

                                    <a href="{{ $issue['route'] }}" class="text-xs font-medium text-primary-strong dark:text-primary-dark-strong hover:underline">
                                        {{ __('Review') }}
                                    </a>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

        </div>
    </div>
</x-app-layout>
