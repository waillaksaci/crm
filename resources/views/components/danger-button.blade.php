<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center px-3 py-1.5 bg-transparent border border-transparent rounded font-medium text-sm text-error dark:text-error-dark hover:bg-error/10 dark:hover:bg-error-dark/15 focus:outline-none focus:ring-1 focus:ring-error/40 dark:focus:ring-error-dark/40 disabled:opacity-50 transition ease-in-out duration-150']) }}>
    {{ $slot }}
</button>
