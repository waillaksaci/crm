@props(['deal'])

@php
    $health = $deal->healthScore();
    $reasons = $deal->reasons();
@endphp

@if ($health)
    @php
        $summary = $reasons === []
            ? __(':rating — nothing of concern', ['rating' => $health->label()])
            : $health->label().' — '.implode('; ', $reasons);
    @endphp

    <span {{ $attributes->merge(['class' => 'inline-flex items-center']) }} title="{{ $summary }}">
        <span class="w-2 h-2 rounded-full {{ $health->dotClasses() }}" aria-hidden="true"></span>
        <span class="sr-only">{{ $summary }}</span>
    </span>
@endif
