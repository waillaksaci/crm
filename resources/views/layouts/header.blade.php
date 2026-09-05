{{--
    Desktop user bar. h-16 matches the sidebar's wordmark block, so the user
    menu lines up with the wordmark across the divide. Hidden below md, where
    the mobile top bar carries the same controls.
--}}
{{--
    -me-2 cancels the trailing control's own px-2, so the visible edge of the
    chevron lands on the same gutter as the card borders below rather than 8px
    inside it. The container is already shared; only the padding was offset.
--}}
<div class="hidden md:flex h-16 items-center justify-end gap-1 -me-2">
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
