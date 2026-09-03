/** @type {import('tailwindcss').Config} */
export default {
  content: ['./index.html', './src/**/*.{js,ts,jsx,tsx}'],
  darkMode: 'class',
  theme: {
    extend: {
      colors: {
        // Enterprise palette: deep navy (primary), royal blue (secondary),
        // emerald (accent) — replaces the earlier playful indigo/pink/amber
        // trio per the "not playful, corporate, premium" design directive.
        primary: { DEFAULT: '#0F2A4A', light: '#1E3A5F', dark: '#081729' },
        secondary: { DEFAULT: '#2563EB', light: '#3B82F6' },
        accent: { DEFAULT: '#10B981', light: '#34D399' },
        surface: {
          light: '#F7F8FA', DEFAULT: '#FFFFFF', dark: '#0B1120',
        },
      },
      fontFamily: {
        sans: ['Vazirmatn', 'sans-serif'],
        num: ['Vazirmatn', 'sans-serif'],
      },
      boxShadow: {
        // Four-level elevation system, as specified — subtle, never heavy.
        'e1': '0 1px 2px 0 rgba(15,42,74,0.06)',
        'e2': '0 2px 8px -2px rgba(15,42,74,0.10)',
        'e3': '0 8px 24px -6px rgba(15,42,74,0.14)',
        'e4': '0 16px 40px -12px rgba(15,42,74,0.20)',
      },
      borderRadius: { xl2: '14px' },
    },
  },
  plugins: [],
};
