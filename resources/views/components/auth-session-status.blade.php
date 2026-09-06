@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'font-medium text-sm text-badge-success-text dark:text-badge-dark-success-text']) }}>
        {{ $status }}
    </div>
@endif
