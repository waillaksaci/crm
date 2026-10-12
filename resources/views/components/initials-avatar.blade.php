@props(['name'])

@php
    // The first letter of the first word and, when there is more than one
    // word, of the last: "Ada" gives A, "Ada King Lovelace" gives AL.
    $words = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $initials = Str::upper(
        Str::substr($words[0] ?? '', 0, 1).(count($words) > 1 ? Str::substr(end($words), 0, 1) : '')
    );
@endphp

{{-- Decorative: the name is always written out beside it. --}}
@if ($initials !== '')
    <span aria-hidden="true" {{ $attributes->merge(['class' => 'inline-flex items-center justify-center w-6 h-6 shrink-0 rounded-full bg-badge-neutral-tint dark:bg-badge-dark-neutral-tint text-badge-neutral-text dark:text-badge-dark-neutral-text text-[10px] font-medium leading-none select-none']) }}>{{ $initials }}</span>
@endif
