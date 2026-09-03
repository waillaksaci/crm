@props(['active'])

@php
// Active state is a background fill only — the text colour never shifts.
$classes = ($active ?? false)
            ? 'flex items-center rounded px-3 py-2 text-sm font-medium text-ink bg-surface'
            : 'flex items-center rounded px-3 py-2 text-sm font-medium text-ink hover:bg-line/70 transition duration-150 ease-in-out';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
