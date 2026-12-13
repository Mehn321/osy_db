'use strict';

const { test, expect } = require('@playwright/test');

function monitorPage(page) {
    const diagnostics = {
        consoleErrors: [],
        collapseWarnings: [],
        pageErrors: [],
        responseErrors: []
    };

    page.on('console', message => {
        if (message.type() === 'error') {
            diagnostics.consoleErrors.push(message.text());
        }
        if (
            message.type() === 'warning'
            && /x-collapse.+Collapse plugin/i.test(message.text())
        ) {
            diagnostics.collapseWarnings.push(message.text());
        }
    });
    page.on('pageerror', error => diagnostics.pageErrors.push(error.message));
    page.on('response', response => {
        if (
            response.status() >= 400
            && new URL(response.url()).origin === new URL(page.url()).origin
        ) {
            diagnostics.responseErrors.push(`${response.status()} ${response.url()}`);
        }
    });

    return diagnostics;
}

function expectNoRuntimeErrors(diagnostics, route) {
    expect(diagnostics.consoleErrors, `${route} browser console errors`).toEqual([]);
    expect(diagnostics.pageErrors, `${route} uncaught browser exceptions`).toEqual([]);
    expect(diagnostics.responseErrors, `${route} same-origin HTTP errors`).toEqual([]);
}

async function expectNoPhpDiagnostics(page, route) {
    const body = await page.locator('body').innerText();
    expect(body, `${route} rendered a PHP runtime diagnostic`).not.toMatch(
        /(?:Fatal error|Parse error|Uncaught Error|Warning:|Notice:)/i
    );
}

test('deployed homepage renders its public entry points', async ({ page }) => {
    const diagnostics = monitorPage(page);
    const response = await page.goto('/');

    expect(response, 'homepage did not return a response').not.toBeNull();
    expect(response.status(), 'homepage returned an HTTP error').toBeLessThan(400);
    await expect(page).toHaveTitle(/Panaon KK Portal/i);
    await expect(page.getByRole('heading', {
        name: /Official Katipunan ng Kabataan Profiling & Career Matching System/i
    })).toBeVisible();
    await expect(page.locator('a[href*="pages/youth-login.php"]').first()).toBeVisible();
    await expect(page.locator('a[href*="pages/youth-signup.php"]').first()).toBeVisible();
    await expectNoPhpDiagnostics(page, '/');
    expectNoRuntimeErrors(diagnostics, '/');
});

test('deployed FAQ accordion opens and closes without Alpine collapse warnings', async ({ page }) => {
    const diagnostics = monitorPage(page);
    const response = await page.goto('/');

    expect(response, 'homepage did not return a response').not.toBeNull();
    expect(response.status(), 'homepage returned an HTTP error').toBeLessThan(400);

    const cookieNoticeButton = page.getByRole('button', { name: 'Got it' });
    if (await cookieNoticeButton.isVisible()) {
        await cookieNoticeButton.click();
    }

    const question = page.getByRole('button', {
        name: /Who is eligible to register in the portal/
    });
    const answer = page.locator('[x-show="activeFaq === 1"]');
    await question.scrollIntoViewIfNeeded();
    await expect(answer).toBeHidden();
    await question.click();
    await expect(answer).toBeVisible();
    await question.click();
    await expect(answer).toBeHidden();

    await expectNoPhpDiagnostics(page, '/ FAQ accordion');
    expect(diagnostics.collapseWarnings, 'Alpine x-collapse plugin warnings').toEqual([]);
    expectNoRuntimeErrors(diagnostics, '/ FAQ accordion');
});

test('deployed youth login and signup pages render without submitting forms', async ({ page }) => {
    const diagnostics = monitorPage(page);

    for (const route of ['/pages/youth-login.php', '/pages/youth-signup.php']) {
        diagnostics.consoleErrors.length = 0;
        diagnostics.pageErrors.length = 0;
        diagnostics.responseErrors.length = 0;

        const response = await page.goto(route);
        expect(response, `${route} did not return a response`).not.toBeNull();
        expect(response.status(), `${route} returned an HTTP error`).toBeLessThan(400);

        if (route.includes('youth-login')) {
            await expect(page.locator('input[name="username"]')).toBeVisible();
            await expect(page.locator('input[name="password"]')).toBeVisible();
        } else {
            await expect(page.locator('input[name="username"]')).toBeVisible();
            await expect(page.locator('input[name="email"]')).toBeVisible();
            await expect(page.locator('input[name="password"]')).toBeVisible();
            await expect(page.locator('input[name="confirm_password"]')).toBeVisible();
        }

        await expectNoPhpDiagnostics(page, route);
        expectNoRuntimeErrors(diagnostics, route);
    }
});
