import colors from 'tailwindcss/colors';
import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

// One step darker from 500 up, so white text on the gradient buttons stays readable.
const deeper = (shades) => ({ ...shades, 500: shades[600], 600: shades[700], 700: shades[800] });

/** @type {import('tailwindcss').Config} */
export default {
    // `dark:` follows the `.dark` class on <html> (the toggle), not the operating system's setting.
    darkMode: 'class',

    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        // The users and roles tables are fed by AJAX: their buttons and chips are built in these
        // two places, so Tailwind has to read them or the classes are purged from the build.
        './app/Http/Controllers/**/*.php',
        './resources/js/**/*.js',
    ],

    theme: {
        extend: {
            // The theme's two accents. The markup says `indigo` and `violet`; the colours are set here
            // (electric blue and cyan), so the whole app is recoloured in one place.
            colors: {
                indigo: deeper(colors.blue),
                violet: deeper(colors.cyan),
            },

            fontFamily: {
                sans: ['Poppins', ...defaultTheme.fontFamily.sans],
            },

            // Motion is part of the theme (docs/frontend.md): short, eased, and switched off for
            // people who ask their system for reduced motion (see app.css).
            keyframes: {
                'fade-up': {
                    '0%': { opacity: '0', transform: 'translateY(10px)' },
                    '100%': { opacity: '1', transform: 'translateY(0)' },
                },
                'fade-in': {
                    '0%': { opacity: '0' },
                    '100%': { opacity: '1' },
                },
                'pop-in': {
                    '0%': { opacity: '0', transform: 'scale(.96) translateY(6px)' },
                    '100%': { opacity: '1', transform: 'scale(1) translateY(0)' },
                },
                'slide-in-right': {
                    '0%': { opacity: '0', transform: 'translateX(24px)' },
                    '100%': { opacity: '1', transform: 'translateX(0)' },
                },
            },
            animation: {
                'fade-up': 'fade-up .45s cubic-bezier(.22,1,.36,1) backwards',
                'fade-in': 'fade-in .35s ease-out backwards',
                'pop-in': 'pop-in .3s cubic-bezier(.22,1,.36,1) backwards',
                'slide-in-right': 'slide-in-right .35s cubic-bezier(.22,1,.36,1) both',
            },
            transitionTimingFunction: {
                'out-soft': 'cubic-bezier(.22,1,.36,1)',
            },
        },
    },

    plugins: [forms],
};
