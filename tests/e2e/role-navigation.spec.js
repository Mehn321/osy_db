'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { test, expect } = require('@playwright/test');

const matrix = JSON.parse(
    fs.readFileSync(path.join(__dirname, 'feature-matrix.json'), 'utf8')
);

function normalizeRoute(route) {
    return route.replace(/\.php(?=($|\?))/, '');
}

async function enterRoleSession(page, role) {
    await page.goto(`/__test/login/${role}`);
    await expect.poll(() => page.evaluate(() => window.PANAON_USER_ROLE)).toBe(role);
    await expect(page.locator('body')).not.toBeEmpty();
}

for (const [role, expectedRoutes] of Object.entries(matrix.roleNavigation)) {
    test(`${role} can open every route in its navigation`, async ({ page }) => {
        const pageErrors = [];
        const serverErrors = [];

        page.on('pageerror', error => pageErrors.push(error.message));
        page.on('response', response => {
            if (response.status() >= 500 && new URL(response.url()).origin === new URL(page.url()).origin) {
                serverErrors.push(`${response.status()} ${response.url()}`);
            }
        });

        await enterRoleSession(page, role);
        const links = page.locator('aside nav a');
        const actualRoutes = await links.evaluateAll(anchors => anchors.map(anchor => {
            const url = new URL(anchor.href);
            return `${url.pathname.split('/pages/').pop()}${url.search}`;
        }));
        const expected = expectedRoutes.map(normalizeRoute).sort();
        expect(actualRoutes.map(normalizeRoute).sort()).toEqual(expected);

        for (const route of expectedRoutes) {
            const normalizedExpected = normalizeRoute(route);
            const index = actualRoutes.findIndex(actual => normalizeRoute(actual) === normalizedExpected);
            expect(index, `Missing ${role} navigation route ${route}`).toBeGreaterThanOrEqual(0);

            await links.nth(index).click();
            await expect.poll(() => page.evaluate(() => window.PANAON_USER_ROLE)).toBe(role);
            const body = await page.locator('body').innerText();
            expect(body, `${role} route ${route} rendered a PHP diagnostic`).not.toMatch(
                /(?:Fatal error|Parse error|Uncaught Error|Warning:|Notice:)/i
            );
            expect(pageErrors, `${role} route ${route} threw a browser exception`).toEqual([]);
            expect(serverErrors, `${role} route ${route} returned a server error`).toEqual([]);

            await enterRoleSession(page, role);
        }

        for (const route of matrix.directFeaturePages[role] || []) {
            const response = await page.goto(`/pages/${route}`);
            expect(response, `${role} page ${route} did not return a response`).not.toBeNull();
            expect(
                response.status(),
                `${role} page ${route} returned HTTP ${response.status()}`
            ).toBeLessThan(500);
            const body = await page.locator('body').innerText();
            expect(body, `${role} page ${route} rendered a PHP diagnostic`).not.toMatch(
                /(?:Fatal error|Parse error|Uncaught Error|Warning:|Notice:)/i
            );
            expect(pageErrors, `${role} page ${route} threw a browser exception`).toEqual([]);
            expect(serverErrors, `${role} page ${route} returned a server error`).toEqual([]);
            await enterRoleSession(page, role);
        }

        console.log(`Exercised ${expectedRoutes.length} navigation routes for ${role}.`);
    });
}
