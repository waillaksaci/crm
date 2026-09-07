@props(['deal'])

@php
    $health = $deal->healthScore();
    $reasons = $deal->reasons();
@endphp

@if ($health)
    <div class="bg-surface dark:bg-elevated-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none rounded-md">
        <div class="p-6">
            <div class="flex items-baseline justify-between gap-3">
                <h3 class="text-base font-semibold text-ink dark:text-ink-dark">{{ __('Health') }}</h3>

                <span class="inline-flex items-center rounded px-1.5 py-0.5 text-xs font-medium {{ $health->badgeClasses() }}">
                    {{ $health->label() }}
                </span>
            </div>

            @if ($reasons === [])
                <p class="mt-3 text-sm text-muted dark:text-muted-dark">
                    {{ __('Recent activity, a next step booked, and no deadline pressure.') }}
                </p>
            @else
                <ul class="mt-3 space-y-1.5">
                    @foreach ($reasons as $reason)
                        <li class="flex items-baseline gap-2 text-sm text-ink dark:text-ink-dark">
                            <span class="shrink-0 w-1.5 h-1.5 rounded-full {{ $health->dotClasses() }}" aria-hidden="true"></span>
                            <span>{{ $reason }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
@endif
