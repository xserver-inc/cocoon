const js = require('@eslint/js');
const globals = require('globals');

module.exports = [
  {
    ignores: [
      '**/node_modules/**',
      '**/vendor/**',
      'dist/**',
      'build/**',
      'blocks/dist/**',
      'blocks/build/**',
      '**/*.min.js',
      '**/*.build.js',
      'plugins/**',
      'webfonts/**',
      'js/lib/**',
      'skins/**/javascript.js',
      'tmp/**',
    ],
  },
  js.configs.recommended,
  {
    languageOptions: {
      ecmaVersion: 2020,
      sourceType: 'module',
      globals: {
        ...globals.browser,
        ...globals.jquery,
        ...globals.node,
        wp: 'readonly',
        cocoon_js: 'readonly',
        cocoon_localize_script_options: 'readonly',
        ajaxurl: 'readonly',
      },
    },
    rules: {
      'no-console': 'warn',
      'no-debugger': 'warn',
      'no-alert': 'warn',
      'no-eval': 'error',
      'no-implied-eval': 'error',
      'no-new-func': 'error',
      eqeqeq: ['error', 'always'],
      curly: ['error', 'all'],
      'no-var': 'warn',
      'prefer-const': 'warn',
      'prefer-arrow-callback': 'warn',
      semi: ['error', 'always'],
      quotes: ['error', 'single', { avoidEscape: true }],
      'no-global-assign': 'error',
      'no-implicit-globals': 'error',
      'no-undef': 'error',
    },
  },
  {
    files: ['js/admin-*.js', 'js/*admin*.js'],
    languageOptions: {
      globals: {
        pagenow: 'readonly',
        adminpage: 'readonly',
      },
    },
  },
  {
    files: ['blocks/**/*.js'],
    languageOptions: {
      globals: { React: 'readonly' },
    },
  },
];
