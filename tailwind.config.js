import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    // Classes construites dynamiquement (x-ui.status, x-ui.button).
    safelist: [
        { pattern: /^badge-(success|warning|danger|info|patient|neutral)$/ },
        { pattern: /^btn-(primary|secondary|ghost|danger|danger-solid|sm)$/ },
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                // Vert « 4M » du logo (Design.md § 3.2). `primary` reste un alias de `brand`.
                brand: {
                    50: '#EEF8F2',
                    100: '#D6EFE0',
                    200: '#AEDFC2',
                    300: '#7CC89E',
                    400: '#46AC77',
                    500: '#21935B',
                    600: '#17854F',
                    700: '#136A40',
                    800: '#125535',
                    900: '#10452C',
                },
                primary: {
                    50: '#EEF8F2',
                    100: '#D6EFE0',
                    200: '#AEDFC2',
                    300: '#7CC89E',
                    400: '#46AC77',
                    500: '#21935B',
                    600: '#17854F',
                    700: '#136A40',
                    800: '#125535',
                    900: '#10452C',
                },
                // Rouge caducée : identité uniquement (documents imprimés, médaille).
                seal: { 600: '#C8102E' },
                ink: {
                    0: '#FFFFFF',
                    25: '#F7F8F7',
                    100: '#ECEEEC',
                    200: '#DADDDA',
                    400: '#9AA19C',
                    600: '#5B635E',
                    900: '#1A201C',
                },
                success: { DEFAULT: '#15703F', soft: '#E7F6EC' },
                warning: { DEFAULT: '#9A5B00', soft: '#FFF4DB' },
                danger: { DEFAULT: '#B42318', soft: '#FDECEA' },
                info: { DEFAULT: '#1F5FA8', soft: '#E8F1FB' },
                patient: { DEFAULT: '#B54708', soft: '#FEF0E6' },
            },
            boxShadow: {
                soft: '0 1px 3px 0 rgba(16, 24, 40, 0.06), 0 1px 2px 0 rgba(16, 24, 40, 0.04)',
                card: '0 4px 24px -4px rgba(16, 24, 40, 0.08)',
            },
        },
    },

    plugins: [forms],
};
