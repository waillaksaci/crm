{{--
    The brand mark. The same drawing as public/favicon.svg, which is kept in
    step by hand because a static file cannot read the theme. Decorative: the
    wordmark beside it carries the name.
--}}
<svg {{ $attributes->merge(['class' => 'w-6 h-6 shrink-0']) }} viewBox="0 0 32 32" aria-hidden="true">
    <rect width="32" height="32" rx="7" class="fill-primary dark:fill-primary-dark" />
    <path d="M20.95 11.05A7 7 0 1 0 20.95 20.95" fill="none" stroke-width="3.5" stroke-linecap="round" class="stroke-white dark:stroke-ink" />
</svg>
