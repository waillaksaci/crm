@props(['status'])

<span class="inline-flex items-center rounded px-1.5 py-0.5 text-xs font-medium {{ $status->badgeClasses() }}">
    {{ $status->label() }}
</span>
