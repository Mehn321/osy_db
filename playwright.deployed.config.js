'use strict';

const { defineConfig } = require('@playwright/test');

const baseURL = process.env.DEPLOYED_BASE_URL || 'https://osy-db.onrender.com';
const parsedBaseURL = new URL(baseURL);

if (parsedBaseURL.protocol !== 'https:') {
    throw new Error('DEPLOYED_BASE_URL must use HTTPS.');
}

module.exports = defineConfig({
    testDir: './tests/deployed',
    testMatch: '**/*.spec.js',
    fullyParallel: false,
    workers: 1,
    timeout: 45000,
    expect: {
        timeout: 10000
    },
    reporter: 'list',
    use: {
        baseURL: parsedBaseURL.origin,
        browserName: 'chromium',
        viewport: { width: 1440, height: 1000 },
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: 'retain-on-failure'
    }
});
