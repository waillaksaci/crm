import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',

    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        // Badge classes are returned from the enums, so they must be scanned too.
        './app/Enums/*.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },

            // Body text at 1.6. Heading sizes keep Tailwind's tighter
            // defaults, which is what a 24px page title wants.
            fontSize: {
                xs: ['0.75rem', { lineHeight: '1.6' }],
                sm: ['0.875rem', { lineHeight: '1.6' }],
                base: ['1rem', { lineHeight: '1.6' }],
            },

            colors: {
                canvas: '#F8FAFC',
                surface: '#FFFFFF',
                line: '#E2E8F0',
                ink: '#0F172A',
                muted: '#64748B',

                // Blue carries navigation, actions, links and active states.
                // active is a step past hover; the palette did not name one.
                primary: {
                    DEFAULT: '#2563EB',
                    hover: '#1D4ED8',
                    active: '#1E40AF',
                },

                // Status only, never decoration.
                success: '#16A34A',
                warning: '#D97706',
                error: '#DC2626',

                // Status badges: the given tints, with the text a step
                // darker (a step lighter, on dark error) so 12px badge text
                // clears WCAG AA against them. neutral is line + muted, for
                // states that carry no verdict, its text a step down from
                // muted so it clears AA on the tint too.
                badge: {
                    success: { tint: '#DCFCE7', text: '#15803D' },
                    warning: { tint: '#FEF3C7', text: '#B45309' },
                    error: { tint: '#FEE2E2', text: '#B91C1C' },
                    neutral: { tint: '#E2E8F0', text: '#475569' },
                },

                // Dark counterparts, paired as bg-canvas dark:bg-canvas-dark.
                // The three dark greys stack darkest to lightest: canvas is
                // the sidebar, surface the content area, elevated the cards.
                'canvas-dark': '#0B1220',
                'surface-dark': '#111827',
                'elevated-dark': '#1E293B',
                'line-dark': '#334155',
                'ink-dark': '#F8FAFC',
                'muted-dark': '#CBD5E1',

                'primary-dark': {
                    DEFAULT: '#60A5FA',
                    hover: '#93C5FD',
                },

                'success-dark': '#4ADE80',
                'warning-dark': '#FBBF24',
                'error-dark': '#F87171',

                'badge-dark': {
                    success: { tint: '#14532D', text: '#4ADE80' },
                    warning: { tint: '#78350F', text: '#FBBF24' },
                    error: { tint: '#7F1D1D', text: '#FCA5A5' },
                    neutral: { tint: '#1E293B', text: '#CBD5E1' },
                },
            },

            // Diffuse, built on ink rather than pure black. Light mode only;
            // dark mode separates cards with a 1px line instead.
            boxShadow: {
                soft: '0 1px 2px 0 rgb(15 23 42 / 0.04), 0 4px 12px -2px rgb(15 23 42 / 0.08)',
                'soft-lg': '0 2px 6px -1px rgb(15 23 42 / 0.06), 0 12px 32px -4px rgb(15 23 42 / 0.12)',
            },
        },
    },

    plugins: [forms],
};
