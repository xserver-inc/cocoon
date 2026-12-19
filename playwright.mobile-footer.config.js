const {defineConfig} = require('@playwright/test');
const base = require('./playwright.config');

// Edge専用の起動設定を他のブラウザーに引き継がないための分離
const use = {...base.use, trace: 'off'};
delete use.channel;

module.exports = defineConfig({
  ...base,
  testMatch: 'mobile-footer-safe-area.spec.js',
  use,
  projects: [
    {name: 'edge', use: {browserName: 'chromium', channel: 'msedge'}},
    {name: 'firefox', use: {browserName: 'firefox'}},
    {name: 'webkit', use: {browserName: 'webkit'}}
  ]
});
