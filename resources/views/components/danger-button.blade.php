<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center px-3 py-1.5 bg-transparent border border-transparent rounded font-medium text-sm text-badge-red hover:bg-badge-red/10 focus:outline-none focus:ring-1 focus:ring-badge-red/40 disabled:opacity-50 transition ease-in-out duration-150']) }}>
    {{ $slot }}
</button>
