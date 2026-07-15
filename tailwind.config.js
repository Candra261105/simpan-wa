/** @type {import('tailwindcss').Config} */
export default {
  theme: {
    extend: {
      colors: {
        // Override dengan RGB explicit untuk prevent oklch
        transparent: 'transparent',
        current: 'currentColor',
        white: '#ffffff',
        black: '#000000',
      },
    },
  },
  plugins: [],
  // Force RGB color space instead of oklch
  future: {
    hoverOnlyWhenSupported: true,
  },
}
