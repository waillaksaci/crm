@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'border border-field dark:border-field-dark bg-surface dark:bg-surface-dark text-ink dark:text-ink-dark placeholder-muted dark:placeholder-muted-dark rounded focus:border-primary dark:focus:border-primary-dark focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30']) }}>
