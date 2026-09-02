<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center px-3 py-1.5 bg-ink border border-transparent rounded font-medium text-sm text-white hover:bg-ink/90 focus:outline-none focus:ring-1 focus:ring-ink focus:ring-offset-1 disabled:opacity-50 transition ease-in-out duration-150']) }}>
    {{ $slot }}
</button>
