'use strict';

const { defineConfig } = require('@playwright/test');

module.exports = defineConfig({
    testDir: './tests/e2e',
    testMatch: '**/*.spec.js',
    fullyParallel: false,
    workers: 1,
    timeout: 45000,
    expect: {
        timeout: 7000
    },
    reporter: 'list',
    use: {
        baseURL: process.env.TEST_BASE_URL,
        browserName: 'chromium',
        viewport: { width: 1440, height: 1000 },
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: 'retain-on-failure'
    }
});
