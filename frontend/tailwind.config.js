/** @type {import('tailwindcss').Config} */
export default {
  content: ['./index.html', './src/**/*.{js,jsx}'],
  theme: {
    extend: {
      colors: {
        // Surfaces and text
        bg: '#F1F4F6', // porcelain
        card: '#FFFFFF',
        ink: '#10212E',
        muted: '#566873',
        line: '#D5DEE4',
        field: '#FFFFFF',

        // Actions and selection: lagoon
        brand: { DEFAULT: '#0B6E8A', dark: '#084C61', light: '#E3F1F6' },

        // The top bar
        pine: { DEFAULT: '#0A2F3C', raised: '#0F4254' },

        // Table header tint and quiet chips
        mint: { DEFAULT: '#E9EFF2', text: '#0F3B4A' },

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
