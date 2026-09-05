<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center px-3 py-1.5 bg-primary dark:bg-primary-dark border border-transparent rounded font-medium text-sm text-white dark:text-canvas-dark hover:bg-primary-hover dark:hover:bg-primary-dark-hover active:bg-primary-active focus:outline-none focus:ring-1 focus:ring-primary dark:focus:ring-primary-dark focus:ring-offset-1 focus:ring-offset-canvas dark:focus:ring-offset-canvas-dark disabled:opacity-50 transition ease-in-out duration-150']) }}>
    {{ $slot }}
</button>
