@props(['count' => 0, 'activities' => null])

@php
    $activities ??= collect();
@endphp

<x-dropdown align="right" width="w-80">
    <x-slot name="trigger">
        <button type="button"
            aria-label="{{ trans_choice('{0}No overdue follow-ups|{1}1 overdue follow-up|[2,*]:count overdue follow-ups', $count, ['count' => $count]) }}"
            title="{{ __('Overdue follow-ups') }}"
            class="relative shrink-0 inline-flex items-center justify-center p-2 rounded text-muted dark:text-muted-dark hover:bg-canvas dark:hover:bg-line-dark hover:text-ink dark:hover:text-ink-dark focus:outline-none focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30 transition duration-150 ease-in-out">

            <svg class="w-[18px] h-[18px]" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
            </svg>

            @if ($count > 0)
                <span data-overdue-badge
                    class="absolute -top-0.5 -end-0.5 min-w-[16px] h-4 px-1 inline-flex items-center justify-center rounded-full bg-error dark:bg-error-dark text-white dark:text-canvas-dark text-[10px] font-medium leading-none">
                    {{ $count > 9 ? '9+' : $count }}
                </span>
            @endif
        </button>
    </x-slot>

    <x-slot name="content">
        <div class="px-4 py-2 border-b border-line dark:border-line-dark">
            <p class="text-xs font-medium text-muted dark:text-muted-dark">{{ __('Overdue follow-ups') }}</p>
        </div>

        <div data-overdue-list>
            @forelse ($activities as $activity)
                <div data-overdue-row class="px-4 py-2 flex gap-2.5 border-b border-line dark:border-line-dark last:border-b-0">
                    <span class="mt-0.5 shrink-0 inline-flex items-center justify-center w-5 h-5 rounded {{ $activity->type->badgeClasses() }}">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $activity->type->icon() }}" />
                        </svg>
                    </span>

                    <div class="min-w-0 flex-1">
                        <p class="text-sm text-ink dark:text-ink-dark truncate">{{ $activity->body }}</p>

                        <div class="flex flex-wrap items-center gap-x-1.5 text-xs text-muted dark:text-muted-dark">
                            @if ($activity->subjectLabel())
                                <a href="{{ $activity->subjectUrl() }}" class="text-primary-strong dark:text-primary-dark-strong hover:underline truncate">
                                    {{ $activity->subjectLabel() }}
                                </a>
                            @else
                                <span>—</span>
                            @endif
                            <span aria-hidden="true">·</span>

                            <span class="text-error dark:text-error-dark whitespace-nowrap">
                                {{ __('due') }} {{ $activity->due_at->diffForHumans() }}
                            </span>
                        </div>
                    </div>

                    <button type="button" @click.stop
                        data-complete-activity="{{ route('activities.complete', $activity) }}"
                        class="shrink-0 self-start text-xs font-medium text-primary-strong dark:text-primary-dark-strong hover:underline focus:outline-none focus:underline disabled:opacity-50">
                        {{ __('Done') }}
                    </button>
                </div>
            @empty
                <p data-overdue-empty class="px-4 py-3 text-sm text-muted dark:text-muted-dark">
                    {{ __('Nothing overdue.') }}
                </p>
            @endforelse
        </div>

        <template data-overdue-empty-template>
            <p data-overdue-empty class="px-4 py-3 text-sm text-muted dark:text-muted-dark">
                {{ __('Nothing overdue.') }}
            </p>
        </template>
    </x-slot>
</x-dropdown>
