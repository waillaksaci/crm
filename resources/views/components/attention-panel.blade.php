@props([
    'count' => 0,
    'overdue' => null,
    'stale' => null,
    'closing' => null,
    'leads' => null,
    'dueToday' => null,
    'limit' => 8,
])

@php
    $overdue ??= collect();
    $stale ??= collect();
    $closing ??= collect();
    $leads ??= collect();
    $dueToday ??= collect();

    $dot = [
        'red' => 'bg-error dark:bg-error-dark',
        'amber' => 'bg-warning dark:bg-warning-dark',
        'green' => 'bg-success dark:bg-success-dark',
    ];

    // The panel is a prompt, not a report: the first $limit items show and
    // the rest wait behind a button. Every item is in the page either way.
    // The extras are hidden by Alpine (x-show) and the button is hidden until
    // Alpine runs (x-cloak), so without JavaScript the list is simply whole.
    $listed = $overdue->count() + $stale->count() + $closing->count() + $leads->count() + $dueToday->count();
    $position = 0;
@endphp

<div class="bg-surface dark:bg-surface-dark border border-line dark:border-line-dark rounded-md shadow-soft dark:shadow-none p-5"
    @if ($listed > $limit) x-data="{ expanded: false }" @endif>
    <div class="flex items-baseline justify-between gap-3">
        <h3 class="text-base font-semibold text-ink dark:text-ink-dark">{{ __('Needs attention') }}</h3>

        @if ($count > 0)
            <span class="text-xs text-muted dark:text-muted-dark">
                {{ trans_choice('{1}:count thing needs attention|[2,*]:count things need attention', $count, ['count' => number_format($count)]) }}
            </span>
        @endif
    </div>

    @if ($count === 0)
        <p class="mt-4 text-sm text-muted dark:text-muted-dark">
            {{ __('Nothing needs attention right now.') }}
        </p>
    @else
        <ul class="mt-3 divide-y divide-line dark:divide-line-dark">

            {{-- Red: commitments already missed. --}}
            @foreach ($overdue as $activity)
                <li class="py-2 flex items-baseline gap-2.5" @if ($position++ >= $limit) x-show="expanded" @endif>
                    <span class="shrink-0 w-2 h-2 rounded-full {{ $dot['red'] }} translate-y-[-1px]"></span>
                    <p class="min-w-0 flex-1 text-sm text-ink dark:text-ink-dark">
                        <a href="{{ $activity->subjectUrl() ?? '#' }}" class="font-medium text-primary-strong dark:text-primary-dark-strong hover:underline">
                            {{ $activity->subjectLabel() ?? __('Unknown record') }}</a><span class="text-muted dark:text-muted-dark">, {{ __('follow-up overdue by :days', ['days' => $activity->due_at->diffForHumans(now(), true)]) }} &mdash; {{ Str::limit($activity->body, 60) }}</span>
                    </p>
                </li>
            @endforeach

            {{-- Amber: the biggest deals going cold, then deadlines approaching without a plan. --}}
            @foreach ($stale as $deal)
                <li class="py-2 flex items-baseline gap-2.5" @if ($position++ >= $limit) x-show="expanded" @endif>
                    <span class="shrink-0 w-2 h-2 rounded-full {{ $dot['amber'] }} translate-y-[-1px]"></span>
                    <p class="min-w-0 flex-1 text-sm text-ink dark:text-ink-dark">
                        <a href="{{ route('deals.show', $deal) }}" class="font-medium text-primary-strong dark:text-primary-dark-strong hover:underline">
                            {{ $deal->title }}</a><span class="text-muted dark:text-muted-dark">, ${{ number_format($deal->value, 0) }},
                            @if ($deal->last_activity_at)
                                {{ trans_choice('{1}no activity for 1 day|[2,*]no activity for :count days', $deal->staleDays()) }}
                            @else
                                {{ __('no activity ever logged') }}
                            @endif
                        </span>
                    </p>
                </li>
            @endforeach

            @foreach ($closing as $deal)
                <li class="py-2 flex items-baseline gap-2.5" @if ($position++ >= $limit) x-show="expanded" @endif>
                    <span class="shrink-0 w-2 h-2 rounded-full {{ $dot['amber'] }} translate-y-[-1px]"></span>
                    <p class="min-w-0 flex-1 text-sm text-ink dark:text-ink-dark">
                        <a href="{{ route('deals.show', $deal) }}" class="font-medium text-primary-strong dark:text-primary-dark-strong hover:underline">
                            {{ $deal->title }}</a><span class="text-muted dark:text-muted-dark">, ${{ number_format($deal->value, 0) }}, {{ __('closes :when with no next step', ['when' => $deal->expected_close_date->diffForHumans(now()->startOfDay())]) }}</span>
                    </p>
                </li>
            @endforeach

            @foreach ($leads as $lead)
                <li class="py-2 flex items-baseline gap-2.5" @if ($position++ >= $limit) x-show="expanded" @endif>
                    <span class="shrink-0 w-2 h-2 rounded-full {{ $dot['amber'] }} translate-y-[-1px]"></span>
                    <p class="min-w-0 flex-1 text-sm text-ink dark:text-ink-dark">
                        <a href="{{ route('leads.show', $lead) }}" class="font-medium text-primary-strong dark:text-primary-dark-strong hover:underline">
                            {{ $lead->name }}</a><span class="text-muted dark:text-muted-dark">, {{ trans_choice('{1}still new after 1 day|[2,*]still new after :count days', (int) $lead->created_at->copy()->startOfDay()->diffInDays(now()->startOfDay())) }}</span>
                    </p>
                </li>
            @endforeach

            {{-- Green: today's commitments, still in hand. --}}
            @foreach ($dueToday as $activity)
                <li class="py-2 flex items-baseline gap-2.5" @if ($position++ >= $limit) x-show="expanded" @endif>
                    <span class="shrink-0 w-2 h-2 rounded-full {{ $dot['green'] }} translate-y-[-1px]"></span>
                    <p class="min-w-0 flex-1 text-sm text-ink dark:text-ink-dark">
                        <a href="{{ $activity->subjectUrl() ?? '#' }}" class="font-medium text-primary-strong dark:text-primary-dark-strong hover:underline">
                            {{ $activity->subjectLabel() ?? __('Unknown record') }}</a><span class="text-muted dark:text-muted-dark">, {{ __('due today') }} &mdash; {{ Str::limit($activity->body, 60) }}</span>
                    </p>
                </li>
            @endforeach

        </ul>

        @if ($listed > $limit)
            <button type="button" x-cloak @click="expanded = ! expanded"
                aria-expanded="false" :aria-expanded="expanded.toString()"
                x-text="expanded ? @js(__('Show fewer')) : @js(__('Show all :count', ['count' => $listed]))"
                class="mt-2 text-sm font-medium text-primary-strong dark:text-primary-dark-strong underline hover:no-underline">
                {{ __('Show all :count', ['count' => $listed]) }}
            </button>
        @endif
    @endif
</div>
