<x-guest-layout>
    <h1 class="text-base font-semibold text-ink dark:text-ink-dark">
        {{ __('This invitation link is not valid') }}
    </h1>

    <p class="mt-2 text-sm text-muted dark:text-muted-dark">
        {{ __('Ask the person who invited you for a new link.') }}
    </p>

    <p class="mt-4 text-sm text-muted dark:text-muted-dark">
        <a href="{{ route('register') }}"
            class="font-medium text-primary-strong dark:text-primary-dark-strong underline hover:no-underline rounded focus:outline-none focus:ring-1 focus:ring-primary/30 dark:focus:ring-primary-dark/30">
            {{ __('Register without an invitation') }}
        </a>
    </p>
</x-guest-layout>
