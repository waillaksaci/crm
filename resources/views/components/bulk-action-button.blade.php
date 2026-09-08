@props(['action', 'confirm' => null, 'noun' => 'records'])

<button type="submit" name="action" value="{{ $action }}"
    @if ($confirm)
        @click="if (! confirm(`{{ $confirm }}`.replace(':count', count).replace(':noun', count === 1 ? '{{ Str::singular($noun) }}' : '{{ $noun }}'))) $event.preventDefault()"
    @endif
    {{ $attributes->merge(['class' => 'inline-flex items-center rounded px-2.5 py-1 text-sm font-medium border border-line dark:border-line-dark text-ink dark:text-ink-dark bg-surface dark:bg-elevated-dark hover:bg-canvas dark:hover:bg-line-dark focus:outline-none focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30 transition duration-150 ease-in-out']) }}>
    {{ $slot }}
</button>
