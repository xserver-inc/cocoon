const globals = require( 'globals' );
const defaultConfig = require( '@wordpress/scripts/config/eslint.config.cjs' );

module.exports = [
  ...defaultConfig,
  // 旧 .eslintignore で除外していた生成物と外部ライブラリ
  {
    ignores: [
      '**/*.min.js',
      '**/*.build.js',
      '**/node_modules/**',
      '**/vendor/**',
      '**/build/**',
      '**/coverage/**',
      '**/cypress/**',
      '**/dist/**',
    ],
  },
  {
    languageOptions: { globals: globals.browser },
    // 旧 .eslintrc.js から引き継いだブロック共通の規則
    rules: {
      'react-hooks/rules-of-hooks': 0,
      'jsdoc/check-tag-names': 0,
      '@wordpress/i18n-text-domain': 0,
      'import/no-extraneous-dependencies': 0,
    },
  },
];
