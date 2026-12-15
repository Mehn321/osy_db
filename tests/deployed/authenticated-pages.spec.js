'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { test, expect } = require('@playwright/test');

const matrix = JSON.parse(
    fs.readFileSync(path.join(__dirname, 'feature-matrix.json'), 'utf8')
);

function monitorPage(page) {
    const diagnostics = {
        consoleErrors: [],
        consoleWarnings: [],
        pageErrors: [],
        responseErrors: [],
        failedRequests: [],
        phpDiagnostics: []
    };

    page.on('console', message => {
        if (message.type() === 'error') diagnostics.consoleErrors.push(message.text());
        if (message.type() === 'warning') diagnostics.consoleWarnings.push(message.text());
    });
    page.on('pageerror', error => diagnostics.pageErrors.push(error.message));
    page.on('requestfailed', request => {
        if (new URL(request.url()).origin === new URL(page.url()).origin) {
            diagnostics.failedRequests.push(`${request.method()} ${request.url()} ${request.failure()?.errorText || 'failed'}`);
        }
    });
    page.on('response', response => {
        if (response.status() >= 400 && new URL(response.url()).origin === new URL(page.url()).origin) {
            diagnostics.responseErrors.push(`${response.status()} ${response.url()}`);
        }
    });

    return diagnostics;
}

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

    await page.waitForURL(url => !url.pathname.endsWith(
        roleConfig.loginPage.replace('.php', '')
    ), { timeout: 15000 }).catch(() => {});

    const url = page.url();
    const body = await page.locator('body').innerText();
    if (/verify-otp\.php|enter.*otp|verification code/i.test(`${url} ${body}`)) {
        test.skip(true, `${role} login requires OTP/external verification and was not completed.`);
    }
}

async function expectNoPageDiagnostics(page, diagnostics, route) {
    const body = await page.locator('body').innerText();
    expect(body, `${route} PHP diagnostic`).not.toMatch(
        /(?:Fatal error|Parse error|Uncaught Error|Warning:|Notice:)/i
    );
    expect(diagnostics.consoleErrors, `${route} browser console errors`).toEqual([]);
    expect(diagnostics.pageErrors, `${route} uncaught browser errors`).toEqual([]);
    expect(diagnostics.responseErrors, `${route} HTTP 4xx/5xx responses`).toEqual([]);
    expect(diagnostics.failedRequests, `${route} failed same-origin requests`).toEqual([]);
}

function isSafeControlLabel(label) {
    const value = label.toLowerCase();
    const blocked = matrix.blockedActions.some(word => value.includes(word));
    if (blocked) return false;
    return /^(menu|toggle|tab|close|dismiss|cancel|view|detail|next|previous|back|clear|filter|search|got it)/i.test(value);
}

for (const [role, roleConfig] of Object.entries(matrix.roles)) {
    test(`${role} authenticated pages and safe controls`, async ({ page }) => {
        await login(page, role, roleConfig);

        for (const route of roleConfig.pages) {
            const diagnostics = monitorPage(page);
            const response = await page.goto(route);
            expect(response, `${role} ${route} had no response`).not.toBeNull();
            expect(response.status(), `${role} ${route} returned HTTP ${response.status()}`).toBeLessThan(400);

            const finalUrl = page.url();
            expect(
                /\/pages\/(?:youth|lydo|sk|peso|tesda|provider)-login(?:\.php)?$|\/pages\/login(?:\.php)?$/.test(finalUrl),
                `${role} was redirected to login while visiting ${route}`
            ).toBe(false);

            await expectNoPageDiagnostics(page, diagnostics, `${role} ${route}`);

            const controls = await page.locator(
                'button:not([disabled]), a[href], input:not([type="hidden"]), select, textarea'
            ).evaluateAll(elements =>
                elements
                    .filter(element => {
                        const rect = element.getBoundingClientRect();
                        return rect.width > 0 && rect.height > 0;
                    })
                    .slice(0, 100)
                    .map(element => ({
                        tag: element.tagName.toLower,
                        type: element.getAttribute('type') || '',
                        label: (
                            element.innerText
                            || element.getAttribute('aria-label')
                            || element.getAttribute('title')
                            || element.getAttribute('placeholder')
                            || element.textContent
                            || ''
                        ).trim().replace(/\s+/g, ' ').slice(0, 120)
                    }))
            );

            const safeButtons = controls.filter(control =>
                control.tag === 'button'
                && isSafeControlLabel(control.label)
            );
            for (const control of safeButtons.slice(0, 3)) {
                const button = page.getByRole('button', { name: control.label, exact: false }).first();
                if (await button.isVisible().catch(() => false)) {
                    await button.click({ timeout: 3000 }).catch(() => {});
                }
            }

            const blockedControls = controls.filter(control =>
                control.tag === 'button'
                && !isSafeControlLabel(control.label)
            );
            console.log(
                `${role} ${route}: inspected ${controls.length} controls; `
                + `${safeButtons.length} safe controls identified; `
                + `${blockedControls.length} mutation/external controls intentionally not activated.`
            );

            const body = await page.locator('body').innerText();
            expect(body, `${role} ${route} PHP diagnostic after controls`).not.toMatch(
                /(?:Fatal error|Parse error|Uncaught Error|Warning:|Notice:)/i
            );
        }
    });
}
