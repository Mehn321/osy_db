'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { test, expect } = require('@playwright/test');

const deployedMatrix = JSON.parse(
    fs.readFileSync(path.join(__dirname, 'feature-matrix.json'), 'utf8')
);
const localMatrix = JSON.parse(
    fs.readFileSync(path.join(__dirname, '..', 'e2e', 'feature-matrix.json'), 'utf8')
);

test('deployed page and API inventories cover the repository exactly once', async () => {
    const actualPages = fs.readdirSync(path.resolve(__dirname, '..', '..', 'pages'))
        .filter(file => file.endsWith('.php'))
        .sort();
    const actualPageRoutes = ['index.php', ...actualPages.map(file => `pages/${file}`)]
        .sort();
    const matrixPages = [...deployedMatrix.allPages].sort();

    expect(matrixPages, 'duplicate or missing deployed page inventory entries').toEqual(
        [...new Set(matrixPages)].sort()
    );
    expect(matrixPages, 'deployed page inventory does not match repository pages').toEqual(actualPageRoutes);

    const actualApis = fs.readdirSync(path.resolve(__dirname, '..', '..', 'api'))
        .filter(file => file.endsWith('.php'))
        .sort();
    const classifiedApis = [
        ...localMatrix.safeReadApis,
        ...Object.keys(localMatrix.notProbedApis)
    ].sort();

    expect(classifiedApis, 'duplicate API classifications').toEqual([...new Set(classifiedApis)].sort());
    expect(classifiedApis, 'deployed API inventory does not match repository APIs').toEqual(actualApis);

    for (const [role, roleConfig] of Object.entries(deployedMatrix.roles)) {
        expect(roleConfig.pages.length, `${role} must have deployed page coverage`).toBeGreaterThan(0);
        for (const route of roleConfig.pages) {
            expect(
                deployedMatrix.allPages.includes(route.replace(/^\/?/, '')),
                `${role} route ${route} is missing from the page inventory`
            ).toBe(true);
        }
    }
});

test('every public and login route responds without a runtime or network failure', async ({ page }) => {
    for (const route of deployedMatrix.publicPages) {
        const consoleErrors = [];
        const pageErrors = [];
        page.removeAllListeners('console');
        page.removeAllListeners('pageerror');
        page.on('console', message => {
            if (message.type() === 'error') consoleErrors.push(message.text());
        });
        page.on('pageerror', error => pageErrors.push(error.message));

        const target = route === 'index.php' ? '/' : `/${route}`;
        const response = await page.goto(target);
        expect(response, `public route ${target} had no response`).not.toBeNull();
        const retiredRoute = deployedMatrix.retiredPages?.[route];
        if (retiredRoute) {
            expect(response.status(), `retired route ${target} should return 410`).toBe(410);
            const message = await page.locator('body').innerText();
            expect(message, `retired route ${target} missing closure explanation`).not.toBe('');
        } else {
            expect(response.status(), `public route ${target} returned HTTP ${response.status()}`).toBeLessThan(400);
        }

        const body = await page.locator('body').innerText();
        expect(body, `public route ${target} rendered PHP diagnostics`).not.toMatch(
            /(?:Fatal error|Parse error|Uncaught Error|Warning:|Notice:)/i
        );
        expect(pageErrors, `public route ${target} had page errors`).toEqual([]);
        if (!retiredRoute) {
            expect(consoleErrors, `public route ${target} had console errors`).toEqual([]);
        } else {
            expect(
                consoleErrors.filter(message => !/server responded with a status of 410/i.test(message)),
                `retired route ${target} had unexpected console errors`
            ).toEqual([]);
        }
    }
});
