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

    Between md and lg the sidebar leaves too little room for the title and
    the full controls, so two of them fold. The search box is the same one
    element throughout: from lg it sits in the row, and below lg it wraps
    onto a full-width row of its own, shown only once its button opens it.
    The user menu shows initials in place of the name. From lg up nothing
    folds and the row lays out exactly as it did before.
--}}
<div class="min-h-16 py-3 flex flex-wrap lg:flex-nowrap items-center gap-x-4 gap-y-3"
    x-data="{
        searchOpen: false,
        toggleSearch() {
            if (this.searchOpen) {
                this.closeSearch();

                return;
            }

            this.searchOpen = true;
            this.$nextTick(() => this.$refs.search.querySelector('input').focus());
        },
        closeSearch() {
            if (! this.searchOpen) {
                return;
            }

            // Hiding the box would drop focus on the floor if it is inside.
            const inside = this.$refs.search.contains(document.activeElement);

            this.searchOpen = false;

            if (inside) {
                this.$refs.searchToggle.focus();
            }
        },
    }"
    @keydown.escape="closeSearch()">
    <div class="min-w-0 flex-1">
        {{ $header ?? '' }}
    </div>

    {{-- lg:-me-3 leaves the box the same 4px from the bell that it had as
         the first of the controls. --}}
    <div id="header-search" x-ref="search" :class="searchOpen ? 'md:block' : ''"
        class="hidden md:order-last md:basis-full lg:block lg:order-none lg:basis-auto lg:-me-3">
        <x-global-search id="global-search" input-class="w-full lg:w-64" panel-class="inset-x-0 lg:inset-x-auto lg:w-80 lg:end-0" />
    </div>

    <div class="hidden md:flex items-center gap-1 -me-2">
        <button type="button" x-ref="searchToggle" data-search-toggle @click="toggleSearch()"
            aria-label="{{ __('Search') }}" title="{{ __('Search') }}" aria-controls="header-search"
            aria-expanded="false" :aria-expanded="searchOpen.toString()"
            class="lg:hidden shrink-0 inline-flex items-center justify-center p-2 rounded text-muted dark:text-muted-dark hover:bg-canvas dark:hover:bg-line-dark hover:text-ink dark:hover:text-ink-dark focus:outline-none focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30 transition duration-150 ease-in-out">
            <svg class="w-[18px] h-[18px]" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
            </svg>
        </button>

        <x-notifications-bell :count="$overdueCount" :activities="$overdueActivities" />

        <x-theme-toggle />

        <x-dropdown align="right" width="48">
            <x-slot name="trigger">
                <button type="button"
                    class="inline-flex items-center gap-1.5 rounded px-2 py-1.5 text-sm font-medium text-ink dark:text-ink-dark hover:bg-canvas dark:hover:bg-line-dark focus:outline-none focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30 transition duration-150 ease-in-out">
                    {{-- Initials below lg, with the name still there for a screen reader. --}}
                    <x-initials-avatar :name="Auth::user()->name" class="lg:hidden" />
                    <span class="sr-only lg:not-sr-only">{{ Auth::user()->name }}</span>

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
