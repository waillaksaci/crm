@props(['active'])

@php
$classes = ($active ?? false)
            ? 'block rounded px-3 py-2.5 text-base font-medium text-ink bg-surface'
            : 'block rounded px-3 py-2.5 text-base font-medium text-ink hover:bg-line/70 transition duration-150 ease-in-out';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
