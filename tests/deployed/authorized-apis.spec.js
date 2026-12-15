'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { test, expect } = require('@playwright/test');

const matrix = JSON.parse(
    fs.readFileSync(path.join(__dirname, 'feature-matrix.json'), 'utf8')
);
const apiMatrix = JSON.parse(
    fs.readFileSync(path.join(__dirname, '..', 'e2e', 'feature-matrix.json'), 'utf8')
);

async function login(page, role, roleConfig) {
    const username = process.env[roleConfig.usernameEnv];
    const password = process.env[roleConfig.passwordEnv];
    if (!username || !password) {
        test.skip(true, `${role} production test account is not configured locally.`);
    }

    await page.goto(roleConfig.loginPage);
    await page.locator('input[name="username"]').fill(username);
    await page.locator('input[name="password"]').fill(password);
    await page.locator('button[type="submit"]').first().click();

    await page.waitForTimeout(1000);
    const body = await page.locator('body').innerText();
    if (/verify-otp\.php|enter.*otp|verification code/i.test(`${page.url()} ${body}`)) {
        test.skip(true, `${role} login requires OTP/external verification and was not completed.`);
    }
}

for (const [role, roleConfig] of Object.entries(matrix.roles)) {
    test(`${role} authorized read-only APIs`, async ({ page }) => {
        await login(page, role, roleConfig);

        const localAuthorized = apiMatrix.authorizedApiChecks[role] || [];
        for (const api of localAuthorized) {
            const response = await page.request.get(`/api/${api}`, { timeout: 15000 });
            const body = await response.text();

            expect(response.status(), `${role} ${api} returned HTTP ${response.status()}`).toBeLessThan(400);
            expect(body, `${role} ${api} rendered PHP diagnostics`).not.toMatch(
                /(?:Fatal error|Parse error|Uncaught Error|Warning:|Notice:)/i
            );

            const contentType = response.headers()['content-type'] || '';
            if (contentType.includes('application/json')) {
                let payload;
                expect(() => {
                    payload = JSON.parse(body);
                }, `${role} ${api} returned invalid JSON`).not.toThrow();
                expect(payload, `${role} ${api} returned no JSON payload`).not.toBeNull();
            }
        }
    });
}
