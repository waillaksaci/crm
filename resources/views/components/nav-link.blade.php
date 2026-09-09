@props(['active'])

@php
// Active state: primary text on a faint tint of the same primary.
$classes = ($active ?? false)
            ? 'flex items-center gap-2.5 rounded px-3 py-2 text-sm font-medium text-primary-strong dark:text-primary-dark-strong bg-primary/10 dark:bg-primary-dark/15'
            : 'flex items-center gap-2.5 rounded px-3 py-2 text-sm font-medium text-ink dark:text-ink-dark hover:bg-surface dark:hover:bg-line-dark transition duration-150 ease-in-out';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
