@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'font-medium text-sm text-badge-green']) }}>
        {{ $status }}
    </div>
@endif
