<button {{ $attributes->merge(['type' => 'button', 'class' => 'inline-flex items-center px-3 py-1.5 bg-transparent border border-transparent rounded font-medium text-sm text-ink dark:text-ink-dark hover:bg-canvas dark:hover:bg-line-dark focus:outline-none focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30 disabled:opacity-50 transition ease-in-out duration-150']) }}>
    {{ $slot }}
</button>
