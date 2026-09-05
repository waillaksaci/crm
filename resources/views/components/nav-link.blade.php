@props(['active'])

@php
// Active state: primary text on a faint tint of the same primary.
$classes = ($active ?? false)
            ? 'flex items-center gap-2.5 rounded px-3 py-2 text-sm font-medium text-primary dark:text-primary-dark bg-primary/10 dark:bg-primary-dark/15'
            : 'flex items-center gap-2.5 rounded px-3 py-2 text-sm font-medium text-ink dark:text-ink-dark hover:bg-line/70 dark:hover:bg-line-dark/70 transition duration-150 ease-in-out';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
