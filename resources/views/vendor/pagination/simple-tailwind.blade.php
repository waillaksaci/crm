@php
    $base = 'inline-flex items-center px-3 py-1.5 text-sm border border-line dark:border-line-dark rounded';
    $idle = $base.' font-medium text-ink dark:text-ink-dark bg-surface dark:bg-surface-dark hover:bg-canvas dark:hover:bg-line-dark focus:outline-none focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30 transition ease-in-out duration-150';
    $disabled = $base.' font-medium text-muted dark:text-muted-dark bg-surface dark:bg-surface-dark cursor-not-allowed';
@endphp

@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="flex justify-between gap-2">
        @if ($paginator->onFirstPage())
            <span class="{{ $disabled }}">
                {!! __('pagination.previous') !!}
            </span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $idle }}">
                {!! __('pagination.previous') !!}
            </a>
        @endif

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $idle }}">
                {!! __('pagination.next') !!}
            </a>
        @else
            <span class="{{ $disabled }}">
                {!! __('pagination.next') !!}
            </span>
        @endif
    </nav>
@endif
