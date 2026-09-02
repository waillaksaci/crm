import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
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

            colors: {
                canvas: '#FAF9F7',  // page background
                surface: '#FFFFFF', // cards, tables, menus
                line: '#EAE8E3',    // borders
                divider: '#F0EEEA', // row separators, hover fills
                ink: '#37352F',     // primary text
                muted: '#787066',   // secondary text

                // Badge hues. The tint is the same colour at 10% opacity,
                // written as bg-badge-green/10 and so on.
                badge: {
                    green: '#4F7A5B',
                    amber: '#B5892E',
                    red: '#9B4A3F',
                    slate: '#6B7280',
                },
            },
        },
    },

    plugins: [forms],
};
