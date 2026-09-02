@props(['stage'])

<span class="inline-flex items-center rounded px-1.5 py-0.5 text-xs font-medium {{ $stage->badgeClasses() }}">
    {{ $stage->label() }}
</span>
