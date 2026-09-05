@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'font-medium text-sm text-badge-green-text dark:text-badge-dark-green-text']) }}>
        {{ $status }}
    </div>
@endif
