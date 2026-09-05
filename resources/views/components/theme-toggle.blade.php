{{--
    The icon swap is pure CSS off the html.dark class, which the head script
    sets before paint, so the right glyph is there on first render. Only the
    label needs JS, wired up in resources/js/app.js.
--}}
<button type="button"
    data-theme-toggle
    data-label-dark="{{ __('Switch to dark mode') }}"
    data-label-light="{{ __('Switch to light mode') }}"
    aria-label="{{ __('Switch to dark mode') }}"
    title="{{ __('Switch to dark mode') }}"
    {{ $attributes->merge(['class' => 'shrink-0 inline-flex items-center justify-center p-2 rounded text-muted dark:text-muted-dark hover:bg-line/70 dark:hover:bg-line-dark/70 hover:text-ink dark:hover:text-ink-dark focus:outline-none focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30 transition duration-150 ease-in-out']) }}>

    {{-- Light mode: offer the moon. --}}
    <svg class="block dark:hidden w-[18px] h-[18px]" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z" />
    </svg>

    {{-- Dark mode: offer the sun. --}}
    <svg class="hidden dark:block w-[18px] h-[18px]" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z" />
    </svg>
</button>
