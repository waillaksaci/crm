{{--
    One row across the top of the content area: page title (and whatever
    actions that page's header slot puts beside it) on the left, account
    controls on the right.

    The page slot keeps its own justify-between, so its actions land at the
    right edge of the flex-1 region — immediately left of the bell.

    The controls are md-only; below that the mobile top bar carries them,
    but the title still needs to show, so only the group is hidden.

    The row is 4rem tall and grows only when a page's header wraps onto a
    second line, as the deal page's does at narrow widths.
--}}
<div class="min-h-16 py-3 flex items-center gap-4">
    <div class="min-w-0 flex-1">
        {{ $header ?? '' }}
    </div>

    <div class="hidden md:flex items-center gap-1 -me-2">
        <x-global-search id="global-search" />

        <x-notifications-bell :count="$overdueCount" :activities="$overdueActivities" />

        <x-theme-toggle />

        <x-dropdown align="right" width="48">
            <x-slot name="trigger">
                <button type="button"
                    class="inline-flex items-center gap-1.5 rounded px-2 py-1.5 text-sm font-medium text-ink dark:text-ink-dark hover:bg-canvas dark:hover:bg-line-dark focus:outline-none focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30 transition duration-150 ease-in-out">
                    <span>{{ Auth::user()->name }}</span>

                    <svg class="w-4 h-4 shrink-0 text-muted dark:text-muted-dark" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                    </svg>
                </button>
            </x-slot>

            <x-slot name="content">
                <x-dropdown-link :href="route('profile.edit')">
                    {{ __('Profile') }}
                </x-dropdown-link>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf

                    <x-dropdown-link :href="route('logout')"
                        onclick="event.preventDefault(); this.closest('form').submit();">
                        {{ __('Log Out') }}
                    </x-dropdown-link>
                </form>
            </x-slot>
        </x-dropdown>
    </div>
</div>
