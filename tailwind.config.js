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
                // Three surfaces, darkest to lightest by role in both modes:
                // shell is the sidebar, canvas the content area, surface the
                // cards sitting on it.
                shell: '#EDF3F3',
                canvas: '#F6F9F9',
                surface: '#FFFFFF',
                line: '#DCE7E7',
                // Form controls need a boundary you can actually see: WCAG
                // 1.4.11 wants 3:1 for anything whose shape identifies it.
                // `line` is 1.26:1 against a white card, which is right for a
                // divider and wrong for an unfocused input.
                field: '#708F8F',
                ink: '#06141D',
                muted: '#5A7275',

                // Emerald carries navigation, actions, links and healthy
                // states. DEFAULT and hover are fills: at 2.5:1 on white they
                // cannot legally carry text, so buttons on them take ink and
                // anything emerald that IS text uses `strong` instead.
                primary: {
                    DEFAULT: '#10B981',
                    hover: '#059669',
                    active: '#047857',
                    strong: '#047857',
                },

                // Status only, never decoration. These are the weights that
                // can sit as text on a light surface.
                success: '#047857',
                warning: '#92400E',
                error: '#BE123C',

                // Dark text on a pale tint of the same hue.
                badge: {
                    success: { tint: '#D1FAE5', text: '#047857' },
                    warning: { tint: '#FEF3C7', text: '#92400E' },
                    error: { tint: '#FFE4E6', text: '#BE123C' },
                    neutral: { tint: '#E3EEEE', text: '#3F5D60' },
                },

                // Dark counterparts, paired as bg-canvas dark:bg-canvas-dark.
                'shell-dark': '#06141D',
                'canvas-dark': '#0A202B',
                'surface-dark': '#103443',
                'line-dark': '#1D4A55',
                'field-dark': '#508795',
                'ink-dark': '#E8FFFA',
                'muted-dark': '#9ABCBF',

                'primary-dark': {
                    DEFAULT: '#34D399',
                    hover: '#6EE7B7',
                    active: '#047857',
                    strong: '#34D399',
                },

                'success-dark': '#34D399',
                'warning-dark': '#FBBF24',
                'error-dark': '#FB7185',

                'badge-dark': {
                    success: { tint: '#064E3B', text: '#34D399' },
                    warning: { tint: '#78350F', text: '#FBBF24' },
                    // Tint darkened from the specified #881337, which gave
                    // #FB7185 only 3.55:1. This keeps one rose for every
                    // error, badge or not.
                    error: { tint: '#4C0519', text: '#FB7185' },
                    neutral: { tint: '#163B48', text: '#B5D5D4' },
                },
            },

            // Diffuse, built on ink rather than pure black. Light mode only;
            // dark mode separates cards with a 1px line instead.
            boxShadow: {
                soft: '0 1px 2px 0 rgb(6 20 29 / 0.04), 0 4px 12px -2px rgb(6 20 29 / 0.08)',
                'soft-lg': '0 2px 6px -1px rgb(6 20 29 / 0.06), 0 12px 32px -4px rgb(6 20 29 / 0.12)',
            },
        },
    },

    plugins: [forms],
};
