/** @type {import('tailwindcss').Config} */
export default {
  content: ['./index.html', './src/**/*.{js,jsx}'],
  theme: {
    extend: {
      colors: {
        // Surfaces and text
        bg: '#F3F5F4', // porcelain
        card: '#FFFFFF',
        ink: '#14201A',
        muted: '#566873',
        line: '#E0E6E2',
        field: '#FFFFFF',

        // Actions and selection: lagoon
        brand: { DEFAULT: '#15724A', dark: '#0F5536', light: '#E6F2EC' },

        // The top bar
        pine: { DEFAULT: '#0A2F3C', raised: '#0F4254' },

        // Table header tint and quiet chips
        mint: { DEFAULT: '#EAF0EC', text: '#17392A' },

        // Signals: only where they carry meaning (permit status, inspection standard)
        green: { DEFAULT: '#2F7D4F', bg: '#E4F2E9' },
        yellow: { DEFAULT: '#9A5B00', bg: '#FBF0D9' },
        red: { DEFAULT: '#B42318', bg: '#FBE8E5' },
      },
      fontFamily: {
        sans: ['"Instrument Sans Variable"', 'system-ui', '-apple-system', '"Segoe UI"', 'Roboto', 'Arial', 'sans-serif'],
        display: ['"Bricolage Grotesque Variable"', '"Instrument Sans Variable"', 'system-ui', 'sans-serif'],
      },
      borderRadius: { sm: '3px', DEFAULT: '4px', md: '6px', lg: '8px', xl: '10px' },
      boxShadow: { sm: 'none', lg: '0 10px 28px rgba(10, 47, 60, 0.16)', xl: '0 18px 44px rgba(10, 47, 60, 0.24)' },
    },
  },
  plugins: [],
};
