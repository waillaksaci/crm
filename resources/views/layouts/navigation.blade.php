@php
    $links = [
        ['route' => 'dashboard', 'label' => __('Dashboard'), 'active' => request()->routeIs('dashboard')],
        ['route' => 'customers.index', 'label' => __('Customers'), 'active' => request()->routeIs('customers.*')],
        ['route' => 'leads.index', 'label' => __('Leads'), 'active' => request()->routeIs('leads.*')],
        ['route' => 'deals.index', 'label' => __('Deals'), 'active' => request()->routeIs('deals.*') && ! request()->routeIs('deals.pipeline')],
        ['route' => 'deals.pipeline', 'label' => __('Pipeline'), 'active' => request()->routeIs('deals.pipeline')],
    ];
@endphp

{{-- Sidebar: fixed from md upwards. --}}
<aside class="hidden md:flex md:flex-col md:fixed md:inset-y-0 md:start-0 md:w-60 bg-divider border-e border-line">
    <div class="px-5 h-16 flex items-center">
        <a href="{{ route('dashboard') }}" class="text-base font-semibold text-ink">
            {{ __('CRM') }}
        </a>
    </div>

    <nav class="flex-1 overflow-y-auto px-3 py-2 space-y-0.5">
        @foreach ($links as $link)
            <x-nav-link :href="route($link['route'])" :active="$link['active']">
                {{ $link['label'] }}
            </x-nav-link>
        @endforeach
    </nav>

    <div class="border-t border-line p-3">
        <div class="px-3 pb-2">
            <p class="text-sm font-medium text-ink truncate">{{ Auth::user()->name }}</p>
            <p class="text-xs text-muted truncate">{{ Auth::user()->email }}</p>
        </div>

        <a href="{{ route('profile.edit') }}"
            @class([
                'block rounded px-3 py-2 text-sm font-medium text-ink',
                'bg-surface' => request()->routeIs('profile.*'),
                'hover:bg-line/70 transition duration-150 ease-in-out' => ! request()->routeIs('profile.*'),
            ])>
            {{ __('Profile') }}
        </a>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit"
                class="block w-full text-start rounded px-3 py-2 text-sm font-medium text-ink hover:bg-line/70 focus:outline-none focus:bg-line/70 transition duration-150 ease-in-out">
                {{ __('Log Out') }}
            </button>
        </form>
    </div>
</aside>

{{-- Top bar: below md the sidebar collapses into this. --}}
<div x-data="{ open: false }" class="md:hidden bg-divider border-b border-line">
    <div class="px-5 h-16 flex items-center justify-between">
        <a href="{{ route('dashboard') }}" class="text-base font-semibold text-ink">
            {{ __('CRM') }}
        </a>

        <button @click="open = ! open" :aria-expanded="open.toString()" aria-label="{{ __('Toggle navigation') }}"
            class="inline-flex items-center justify-center p-2 rounded text-muted hover:text-ink hover:bg-line/70 focus:outline-none focus:bg-line/70 transition duration-150 ease-in-out">
            <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>
    </div>

    <div x-show="open" x-cloak class="px-3 pb-3 space-y-0.5">
        @foreach ($links as $link)
            <x-responsive-nav-link :href="route($link['route'])" :active="$link['active']">
                {{ $link['label'] }}
            </x-responsive-nav-link>
        @endforeach

        <div class="mt-2 pt-3 border-t border-line">
            <div class="px-3 pb-2">
                <p class="text-sm font-medium text-ink truncate">{{ Auth::user()->name }}</p>
                <p class="text-xs text-muted truncate">{{ Auth::user()->email }}</p>
            </div>

            <x-responsive-nav-link :href="route('profile.edit')" :active="request()->routeIs('profile.*')">
                {{ __('Profile') }}
            </x-responsive-nav-link>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit"
                    class="block w-full text-start rounded px-3 py-2.5 text-base font-medium text-ink hover:bg-line/70 focus:outline-none focus:bg-line/70 transition duration-150 ease-in-out">
                    {{ __('Log Out') }}
                </button>
            </form>
        </div>
    </div>
</div>
