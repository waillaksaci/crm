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
                canvas: '#F9F8F6',
                surface: '#FFFFFF',
                line: '#E6E4DF',
                ink: '#2D332E',
                muted: '#6B726C',
                alert: '#A8473A',

                // The single accent. hover/active are lightness steps off the
                // stated primary, which the palette does not specify.
                primary: {
                    DEFAULT: '#3B593F',
                    hover: '#476B4C',
                    active: '#2F4732',
                },

                // Status badges: a pale tint with darker text of the same hue.
                // Green sits on the primary's hue (128), red on alert's (8).
                badge: {
                    green: { tint: '#E1F0E3', text: '#2C5131' },
                    amber: { tint: '#F6EDDB', text: '#51452C' },
                    red: { tint: '#F4E0DD', text: '#51312C' },
                    slate: { tint: '#E8EBE6', text: '#3E4339' },
                },

                // Dark counterparts, paired as bg-canvas dark:bg-canvas-dark.
                'canvas-dark': '#1A1C19',
                'surface-dark': '#232622',
                'line-dark': '#353A34',
                'ink-dark': '#E1E5E1',
                'muted-dark': '#9CA39E',
                'alert-dark': '#C4705F',

                'primary-dark': {
                    DEFAULT: '#8EAD91',
                    hover: '#A0BAA2',
                },

                'badge-dark': {
                    green: { tint: '#2A372B', text: '#ACC6AF' },
                    amber: { tint: '#3D3524', text: '#D1C1A1' },
                    red: { tint: '#3B2926', text: '#CCABA6' },
                    slate: { tint: '#30322E', text: '#B8BDB5' },
                },
            },

            // Warm, diffuse, built on ink rather than pure black. Light mode
            // only; dark mode separates cards with a 1px line instead.
            boxShadow: {
                soft: '0 1px 2px 0 rgb(45 51 46 / 0.04), 0 4px 12px -2px rgb(45 51 46 / 0.08)',
                'soft-lg': '0 2px 6px -1px rgb(45 51 46 / 0.06), 0 12px 32px -4px rgb(45 51 46 / 0.12)',
            },
        },
    },

    plugins: [forms],
};
