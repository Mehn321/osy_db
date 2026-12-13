'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { test, expect } = require('@playwright/test');

const pagesDirectory = path.resolve(__dirname, '..', '..', 'pages');

function expectNoPhpRuntimeError(body, route) {
    expect(
        body,
        `${route} rendered a PHP runtime diagnostic`
    ).not.toMatch(/(?:Fatal error|Parse error|Uncaught Error|Warning:|Notice:)/i);
}

test('every page route responds without a PHP runtime error', async ({ request }) => {
    const pageFiles = fs.readdirSync(pagesDirectory)
        .filter(file => file.endsWith('.php'))
        .sort();
    expect(pageFiles.length).toBeGreaterThan(0);

    const failures = [];
    const rootResponse = await request.get('/');
    const rootBody = await rootResponse.text();
    if (rootResponse.status() >= 500 || /(?:Fatal error|Parse error|Uncaught Error|Warning:|Notice:)/i.test(rootBody)) {
        failures.push(`/: HTTP ${rootResponse.status()} ${rootBody.slice(0, 250)}`);
    }

    for (const file of pageFiles) {
        const response = await request.get(`/pages/${file}`, { maxRedirects: 3 });
        const body = await response.text();
        if (response.status() >= 500 || /(?:Fatal error|Parse error|Uncaught Error|Warning:|Notice:)/i.test(body)) {
            failures.push(`${file}: HTTP ${response.status()} ${body.slice(0, 250)}`);
        }
    }

    expect(failures, failures.join('\n')).toEqual([]);
    console.log(`Smoke-checked ${pageFiles.length} page routes.`);
});

test('every classified read-only API responds without a server or PHP error', async ({ request }) => {
    const matrix = JSON.parse(
        fs.readFileSync(path.join(__dirname, 'feature-matrix.json'), 'utf8')
    );
    const failures = [];

    for (const endpoint of matrix.safeReadApis) {
        const response = await request.get(`/api/${endpoint}`);
        const body = await response.text();
        if (response.status() >= 500) {
            failures.push(`${endpoint}: HTTP ${response.status()} ${body.slice(0, 250)}`);
            continue;
        }

        if (/(?:Fatal error|Parse error|Uncaught Error|Warning:|Notice:)/i.test(body)) {
            failures.push(`${endpoint}: PHP runtime diagnostic ${body.slice(0, 250)}`);
            continue;
        }

        if ((response.headers()['content-type'] || '').includes('application/json')) {
            try {
                const payload = JSON.parse(body);
                if (!payload || typeof payload !== 'object' || Array.isArray(payload)) {
                    failures.push(`${endpoint}: expected a JSON object response.`);
                }
            } catch (error) {
                failures.push(`${endpoint}: invalid JSON (${error.message}).`);
            }
        }
    }

    expect(failures, failures.join('\n')).toEqual([]);
    console.log(`Smoke-checked ${matrix.safeReadApis.length} read-only API routes.`);
});
