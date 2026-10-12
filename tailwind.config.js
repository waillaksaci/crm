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
                sans: ['Schibsted Grotesk', ...defaultTheme.fontFamily.sans],
            },

            // Body text at 1.6. Heading sizes keep Tailwind's tighter
            // defaults, which is what a 24px page title wants.
            fontSize: {
                xs: ['0.75rem', { lineHeight: '1.6' }],
                sm: ['0.875rem', { lineHeight: '1.6' }],
                base: ['1rem', { lineHeight: '1.6' }],
            },

            colors: {
                // Three surfaces, darkest to lightest by role in both modes:
                // shell is the sidebar, canvas the content area, surface the
                // cards sitting on it.
                shell: '#E9ECEB',
                canvas: '#F3F5F4',
                surface: '#FFFFFF',
                line: '#D9DEE2',
                // Form controls need a boundary you can actually see: WCAG
                // 1.4.11 wants 3:1 for anything whose shape identifies it.
                // `line` is 1.36:1 against a white card, which is right for a
                // divider and wrong for an unfocused input. `field` clears 3:1
                // against all three surfaces, because the search box sits on
                // the canvas and, on mobile, on the shell.
                field: '#7C858E',
                ink: '#1E2328',
                muted: '#5B6670',

                // Cobalt carries navigation, actions and links. Unlike a
                // mid-tone fill it is dark enough to carry text (10:1 on
                // white), so buttons on it take white and `strong`, the key
                // for cobalt that IS text, is the same value as DEFAULT.
                primary: {
                    DEFAULT: '#1F3A93',
                    hover: '#182E75',
                    active: '#13255E',
                    strong: '#1F3A93',
                },

                // Status only, never decoration. These are the weights that
                // can sit as text on a light surface.
                success: '#1E6B47',
                warning: '#8A5A00',
                error: '#B3261E',

                // The status colour as text on a pale tint of its own hue.
                // Neutral has no status colour, so it takes a grey pair.
                badge: {
                    success: { tint: '#E3EFE8', text: '#1E6B47' },
                    warning: { tint: '#F6ECD6', text: '#8A5A00' },
                    error: { tint: '#F9E3E1', text: '#B3261E' },
                    neutral: { tint: '#E6E9EC', text: '#47515B' },
                },

                // Dark counterparts, paired as bg-canvas dark:bg-canvas-dark.
                'shell-dark': '#121417',
                'canvas-dark': '#16191C',
                'surface-dark': '#1E2226',
                'line-dark': '#2F353B',
                'field-dark': '#6F7882',
                'ink-dark': '#E8EBED',
                'muted-dark': '#9AA4AD',

                // The same cobalt lifted until it reads on a dark surface.
                // Here the fill is the light side of the pair, so buttons on
                // it take `ink`, and hover goes lighter rather than darker.
                'primary-dark': {
                    DEFAULT: '#9DB2F2',
                    hover: '#B4C4F5',
                    active: '#8CA3EC',
                    strong: '#9DB2F2',
                },

                'success-dark': '#6FCB9B',
                'warning-dark': '#E0B45C',
                'error-dark': '#F2938C',

                // Same rule as the light badges. On a dark card the tint is
                // the status colour mixed thinly into the surface, so it stays
                // quiet and the text keeps its contrast.
                'badge-dark': {
                    success: { tint: '#2B3D39', text: '#6FCB9B' },
                    warning: { tint: '#3D392F', text: '#E0B45C' },
                    error: { tint: '#403436', text: '#F2938C' },
                    neutral: { tint: '#2C3238', text: '#BCC4CB' },
                },
            },

            // Diffuse, built on ink (30 35 40, the same value as `ink` above)
            // rather than pure black. Light mode only; dark mode separates
            // cards with a 1px line instead.
            boxShadow: {
                soft: '0 1px 2px 0 rgb(30 35 40 / 0.04), 0 4px 12px -2px rgb(30 35 40 / 0.08)',
                'soft-lg': '0 2px 6px -1px rgb(30 35 40 / 0.06), 0 12px 32px -4px rgb(30 35 40 / 0.12)',
            },
        },
    },

    plugins: [forms],
};
