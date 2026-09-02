@php
    $base = 'inline-flex items-center px-3 py-1.5 text-sm leading-5 border border-line rounded';
    $idle = $base.' font-medium text-ink bg-surface hover:bg-divider focus:outline-none focus:ring-1 focus:ring-ink/30 transition ease-in-out duration-150';
    $disabled = $base.' font-medium text-muted bg-surface cursor-not-allowed';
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
