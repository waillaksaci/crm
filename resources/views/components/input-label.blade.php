@props(['value'])

<label {{ $attributes->merge(['class' => 'block font-medium text-sm text-muted dark:text-muted-dark']) }}>
    {{ $value ?? $slot }}
</label>
