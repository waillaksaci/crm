<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center px-3 py-1.5 bg-transparent border border-transparent rounded font-medium text-sm text-alert dark:text-alert-dark hover:bg-alert/10 dark:hover:bg-alert-dark/15 focus:outline-none focus:ring-1 focus:ring-alert/40 dark:focus:ring-alert-dark/40 disabled:opacity-50 transition ease-in-out duration-150']) }}>
    {{ $slot }}
</button>
