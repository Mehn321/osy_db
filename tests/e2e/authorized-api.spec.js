'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { test, expect } = require('@playwright/test');

const matrix = JSON.parse(
    fs.readFileSync(path.join(__dirname, 'feature-matrix.json'), 'utf8')
);

async function enterRoleSession(page, role) {
    await page.goto(`/__test/login/${role}`);
    await expect.poll(() => page.evaluate(() => window.PANAON_USER_ROLE)).toBe(role);
}

for (const [role, endpoints] of Object.entries(matrix.authorizedApiChecks)) {
    test(`${role} read-only APIs return structured responses`, async ({ page }) => {
        await enterRoleSession(page, role);
        const failures = [];

        for (const endpoint of endpoints) {
            const response = await page.context().request.get(`/api/${endpoint}`);
            const body = await response.text();
            if (response.status() >= 500) {
                failures.push(`${endpoint}: HTTP ${response.status()} ${body.slice(0, 200)}`);
                continue;
            }

            if (/(?:Fatal error|Parse error|Uncaught Error|Warning:|Notice:)/i.test(body)) {
                failures.push(`${endpoint}: PHP runtime diagnostic ${body.slice(0, 200)}`);
                continue;
            }

            if (!(response.headers()['content-type'] || '').includes('application/json')) {
                failures.push(`${endpoint}: expected application/json, received ${response.headers()['content-type'] || 'no content type'}.`);
                continue;
            }

            try {
                const payload = JSON.parse(body);
                if (!payload || typeof payload !== 'object' || Array.isArray(payload)) {
                    failures.push(`${endpoint}: expected a JSON object.`);
                }
            } catch (error) {
                failures.push(`${endpoint}: invalid JSON (${error.message}).`);
            }
        }

        expect(failures, failures.join('\n')).toEqual([]);
    });
}
