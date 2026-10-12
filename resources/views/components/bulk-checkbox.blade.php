@props(['id' => null, 'all' => false])

<input type="checkbox"
    @if ($all)
        data-bulk-all @change="toggleAll($event.target.checked)"
        aria-label="{{ __('Select all on this page') }}"
    @else
        data-bulk-row name="ids[]" value="{{ $id }}"
        aria-label="{{ __('Select record') }}"
    @endif
    {{ $attributes->merge(['class' => 'rounded border-field dark:border-field-dark text-primary-strong dark:text-primary-dark-strong shadow-none focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30']) }}>
