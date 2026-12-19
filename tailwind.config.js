/** Token desain dari export Stitch (designs/). Build lokal; tanpa CDN. */
const config = {
  darkMode: 'class',
  theme: {
    extend: {
      colors: {
        'background': '#FFFFFF',
        'surface': '#F8FAFC',
        'surface-elevated': '#FFFFFF',
        'border': '#E2E8F0',
        'text-primary': '#0F172A',
        'text-secondary': '#475569',
        'muted': '#64748B',
        'on-surface': '#0F172A',
        'on-surface-variant': '#475569',
        'primary': '#2563EB',
        'on-primary': '#FFFFFF',
        'primary-soft': '#EFF6FF',
        'on-primary-soft': '#1D4ED8',
        'accent': '#F59E0B',
        'on-accent': '#0F172A',
        'amber-soft': '#FFFBEB',
        'on-amber-soft': '#92400E',
        'success': '#12853D',
        'success-soft': '#F0FDF4',
        'on-success-soft': '#15803D',
        'danger': '#DC2626',
        'danger-soft': '#FEF2F2',
        'on-danger-soft': '#B91C1C',
      },
      borderRadius: {
        'sm': '4px',
        'DEFAULT': '8px',
        'md': '12px',
        'lg': '16px',
        'full': '9999px',
      },
      spacing: {
        'gutter-xs': '4px',
        'gutter-sm': '8px',
        'gutter-md': '16px',
        'gutter-lg': '24px',
        'gutter-xl': '32px',
        'card-pad': '24px',
        'section-y': '96px',
        'container-x': '32px',
      },
      fontFamily: {
        'display': ['"Barlow"', 'sans-serif'],
        'headline': ['"Barlow"', 'sans-serif'],
        'title': ['"Inter"', 'sans-serif'],
        'body': ['"Inter"', 'sans-serif'],
        'label': ['"Inter"', 'sans-serif'],
        'metric': ['"Barlow"', 'sans-serif'],
      },
      fontSize: {
        'display-lg': ['48px', { lineHeight: '54px', letterSpacing: '-0.75px', fontWeight: '700' }],
        'display-lg-mobile': ['32px', { lineHeight: '38px', letterSpacing: '-0.5px', fontWeight: '700' }],
        'headline-lg': ['36px', { lineHeight: '42px', letterSpacing: '-0.5px', fontWeight: '700' }],
        'headline-lg-mobile': ['28px', { lineHeight: '34px', letterSpacing: '-0.25px', fontWeight: '700' }],
        'headline-md': ['24px', { lineHeight: '30px', letterSpacing: '0.5px', fontWeight: '700' }],
        'headline-sm': ['20px', { lineHeight: '28px', letterSpacing: '0px', fontWeight: '700' }],
        'title-md': ['18px', { lineHeight: '26px', letterSpacing: '-0.1px', fontWeight: '600' }],
        'title-sm': ['16px', { lineHeight: '24px', letterSpacing: '0px', fontWeight: '600' }],
        'body-lg': ['16px', { lineHeight: '26px', letterSpacing: '0px', fontWeight: '400' }],
        'body-md': ['15px', { lineHeight: '24px', letterSpacing: '0px', fontWeight: '400' }],
        'body-sm': ['13px', { lineHeight: '20px', letterSpacing: '0px', fontWeight: '400' }],
        'label-lg': ['14px', { lineHeight: '20px', letterSpacing: '0px', fontWeight: '600' }],
        'label-md': ['13px', { lineHeight: '18px', letterSpacing: '0px', fontWeight: '500' }],
        'label-sm': ['12px', { lineHeight: '16px', letterSpacing: '0.2px', fontWeight: '500' }],
        'metric-lg': ['32px', { lineHeight: '38px', letterSpacing: '-0.25px', fontWeight: '700' }],
        'metric-sm': ['14px', { lineHeight: '20px', letterSpacing: '0px', fontWeight: '600' }],
      },
      transitionDuration: {
        'state-change': '150ms',
        'surface-enter': '200ms',
      },
      transitionDelay: {
        'state-change': '0ms',
        'surface-enter': '0ms',
      },
      transitionTimingFunction: {
        'state-change': 'ease-out',
        'surface-enter': 'cubic-bezier(0.2, 0, 0, 1)',
      },
    },
  },
};

config.content = [
  './admin/**/*.php',
  './app/**/*.php',
  './public/**/*.php',
  './*.php',
  './assets/js/**/*.js',
];
config.plugins = [require('@tailwindcss/forms'), require('@tailwindcss/container-queries')];
// Kelas yang dirakit dinamis lewat PHP (badge/toast per varian)
config.safelist = [
  { pattern: /^(bg|text|border)-(success|danger|accent|primary)(-soft)?$/ },
  { pattern: /^(bg|text)-(success-soft|danger-soft|amber-soft|primary-soft|on-success-soft|on-danger-soft|on-amber-soft|on-primary-soft)$/ },
];
module.exports = config;
