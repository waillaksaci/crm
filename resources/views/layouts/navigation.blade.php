@php
    // Heroicons outline paths, inlined so the sidebar needs no icon package.
    $links = [
        [
            'route' => 'dashboard',
            'label' => __('Dashboard'),
            'active' => request()->routeIs('dashboard'),
            'icon' => 'M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25a2.25 2.25 0 01-2.25-2.25v-2.25z',
        ],
        [
            'route' => 'customers.index',
            'label' => __('Customers'),
            'active' => request()->routeIs('customers.*'),
            'icon' => 'M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z',
        ],
        [
            'route' => 'leads.index',
            'label' => __('Leads'),
            'active' => request()->routeIs('leads.*'),
            'icon' => 'M18 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zM3 19.235v-.11a6.375 6.375 0 0112.75 0v.109A12.318 12.318 0 019.374 21c-2.331 0-4.512-.645-6.374-1.766z',
        ],
        [
            'route' => 'deals.index',
            'label' => __('Deals'),
            'active' => request()->routeIs('deals.*') && ! request()->routeIs('deals.pipeline'),
            'icon' => 'M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        ],
        [
            'route' => 'health',
            'label' => __('Health'),
            'active' => request()->routeIs('health'),
            'icon' => 'M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12z',
        ],
        [
            'route' => 'deals.pipeline',
            'label' => __('Pipeline'),
            'active' => request()->routeIs('deals.pipeline'),
            'icon' => 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z',
        ],
        [
            'route' => 'team.members.index',
            'label' => __('Members'),
            'active' => request()->routeIs('team.members.*'),
            'icon' => 'M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z',
        ],
        [
            'route' => 'team.invitations.index',
            'label' => __('Invitations'),
            'active' => request()->routeIs('team.invitations.*'),
            'icon' => 'M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75',
        ],
    ];
@endphp

{{-- Sidebar: fixed from md upwards. --}}
<aside class="hidden md:flex md:flex-col md:fixed md:inset-y-0 md:start-0 md:w-60 bg-shell dark:bg-shell-dark border-e border-line dark:border-line-dark">
    <div class="px-5 h-16 flex items-center">
        <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-2 text-base font-semibold text-ink dark:text-ink-dark">
            <x-brand-mark />
            {{ __('CRM') }}
        </a>
    </div>

    <nav class="flex-1 overflow-y-auto px-3 py-2 space-y-0.5">
        @foreach ($links as $link)
            <x-nav-link :href="route($link['route'])" :active="$link['active']">
                <svg @class([
                    'w-[18px] h-[18px] shrink-0',
                    'text-primary-strong dark:text-primary-dark-strong' => $link['active'],
                    'text-muted dark:text-muted-dark' => ! $link['active'],
                ]) fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $link['icon'] }}" />
                </svg>
                {{ $link['label'] }}
            </x-nav-link>
        @endforeach
    </nav>
</aside>

{{-- Top bar: below md the sidebar collapses into this. --}}
<div x-data="{ open: false }" class="md:hidden bg-shell dark:bg-shell-dark border-b border-line dark:border-line-dark">
    <div class="px-5 h-16 flex items-center justify-between">
        <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-2 text-base font-semibold text-ink dark:text-ink-dark">
            <x-brand-mark />
            {{ __('CRM') }}
        </a>

        <div class="flex items-center gap-1">
            <x-notifications-bell :count="$overdueCount" :activities="$overdueActivities" />

            <x-theme-toggle />

            <button @click="open = ! open" :aria-expanded="open.toString()" aria-label="{{ __('Toggle navigation') }}"
                class="inline-flex items-center justify-center p-2 rounded text-muted dark:text-muted-dark hover:text-ink dark:hover:text-ink-dark hover:bg-surface dark:hover:bg-line-dark focus:outline-none focus:bg-surface dark:focus:bg-line-dark transition duration-150 ease-in-out">
                <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                    <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
    </div>

    <div x-show="open" x-cloak class="px-3 pb-3 space-y-0.5">
        <div class="pb-2">
            <x-global-search id="mobile-search" input-class="w-full" panel-class="inset-x-0" />
        </div>

        @foreach ($links as $link)
            <x-responsive-nav-link :href="route($link['route'])" :active="$link['active']">
                <svg @class([
                    'w-[18px] h-[18px] shrink-0',
                    'text-primary-strong dark:text-primary-dark-strong' => $link['active'],
                    'text-muted dark:text-muted-dark' => ! $link['active'],
                ]) fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $link['icon'] }}" />
                </svg>
                {{ $link['label'] }}
            </x-responsive-nav-link>
        @endforeach

        <div class="mt-2 pt-3 border-t border-line dark:border-line-dark">
            <div class="px-3 pb-2">
                <p class="text-sm font-medium text-ink dark:text-ink-dark truncate">{{ Auth::user()->name }}</p>
                <p class="text-xs text-muted dark:text-muted-dark truncate">{{ Auth::user()->email }}</p>
            </div>

            <x-responsive-nav-link :href="route('profile.edit')" :active="request()->routeIs('profile.*')">
                {{ __('Profile') }}
            </x-responsive-nav-link>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit"
                    class="block w-full text-start rounded px-3 py-2.5 text-base font-medium text-ink dark:text-ink-dark hover:bg-surface dark:hover:bg-line-dark focus:outline-none focus:bg-surface dark:focus:bg-line-dark transition duration-150 ease-in-out">
                    {{ __('Log Out') }}
                </button>
            </form>
        </div>
    </div>
</div>
