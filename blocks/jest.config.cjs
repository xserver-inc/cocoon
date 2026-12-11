module.exports = {
  preset: '@wordpress/jest-preset-default',
  maxWorkers: 2,
  // Jestで実行するブロックのJSXとモジュールの変換設定
  transform: {
    '\\.[jt]sx?$': ['babel-jest', { presets: ['@wordpress/babel-preset-default'] }],
  },
};
