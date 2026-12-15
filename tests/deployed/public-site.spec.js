'use strict';

const { test, expect } = require('@playwright/test');

function monitorPage(page) {
    const diagnostics = {
        consoleErrors: [],
        collapseWarnings: [],
        consoleWarnings: [],
        pageErrors: [],
        responseErrors: [],
        failedRequests: []
    };

    page.on('console', message => {
        if (message.type() === 'error') {
            diagnostics.consoleErrors.push(message.text());
        }
        if (message.type() === 'warning') {
            diagnostics.consoleWarnings.push(message.text());
        }
        if (
            message.type() === 'warning'
            && /x-collapse.*collapse["']?\s+plugin/i.test(message.text())
        ) {
            diagnostics.collapseWarnings.push(message.text());
        }
    });
    page.on('pageerror', error => diagnostics.pageErrors.push(error.message));
    page.on('requestfailed', request => {
        if (new URL(request.url()).origin === new URL(page.url()).origin) {
            diagnostics.failedRequests.push(
                `${request.method()} ${request.url()} ${request.failure()?.errorText || 'request failed'}`
            );
        }
    });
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
    expect(diagnostics.failedRequests, `${route} same-origin failed requests`).toEqual([]);
}

async function expectNoPhpDiagnostics(page, route) {
    const body = await page.locator('body').innerText();
    expect(body, `${route} rendered a PHP runtime diagnostic`).not.toMatch(
        /(?:Fatal error|Parse error|Uncaught Error|Warning:|Notice:)/i
    );
}

async function expectNoBrokenImages(page, route) {
    const brokenImages = await page.locator('img').evaluateAll(images =>
        images
            .filter(image => !image.complete || image.naturalWidth === 0)
            .map(image => ({
                src: image.currentSrc || image.src,
                alt: image.alt
            }))
    );
    expect(brokenImages, `${route} broken images`).toEqual([]);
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
    await expectNoBrokenImages(page, '/');
    expectNoRuntimeErrors(diagnostics, '/');
});

test('deployed cookie notice can be dismissed', async ({ page }) => {
    const response = await page.goto('/');

    expect(response, 'homepage did not return a response').not.toBeNull();
    expect(response.status(), 'homepage returned an HTTP error').toBeLessThan(400);

    const cookieNoticeButton = page.getByRole('button', { name: 'Got it' });
    await expect(cookieNoticeButton).toBeVisible();
    await cookieNoticeButton.click({ timeout: 5000 });
    await expect(cookieNoticeButton).toBeHidden();
});

test('deployed FAQ accordion opens and closes without Alpine collapse warnings', async ({ page }) => {
    const diagnostics = monitorPage(page);
    const response = await page.goto('/');

    expect(response, 'homepage did not return a response').not.toBeNull();
    expect(response.status(), 'homepage returned an HTTP error').toBeLessThan(400);

    const question = page.getByRole('button', {
        name: /Who is eligible to register in the portal/
    });
    const answer = page.locator('[x-show="activeFaq === 1"]');
    await question.scrollIntoViewIfNeeded();
    await expect(answer).toBeHidden();
    await question.focus();
    await page.keyboard.press('Enter');
    await expect(answer).toBeVisible();
    await page.keyboard.press('Enter');
    await expect(answer).toBeHidden();

    await expectNoPhpDiagnostics(page, '/ FAQ accordion');
    expect(diagnostics.collapseWarnings, 'Alpine x-collapse plugin warnings').toEqual([]);
    expect(diagnostics.consoleWarnings, '/ FAQ accordion console warnings').toEqual([]);
    expectNoRuntimeErrors(diagnostics, '/ FAQ accordion');
});

test('deployed homepage is usable at mobile and tablet widths', async ({ page }) => {
    const diagnostics = monitorPage(page);

    for (const viewport of [
        { width: 375, height: 812, label: 'mobile' },
        { width: 768, height: 1024, label: 'tablet' }
    ]) {
        await page.setViewportSize(viewport);
        const response = await page.goto('/');
        expect(response, `${viewport.label} homepage did not return a response`).not.toBeNull();
        expect(response.status(), `${viewport.label} homepage returned an HTTP error`).toBeLessThan(400);
        await expect(page.getByRole('button', { name: 'menu' })).toBeVisible();
        await expectNoBrokenImages(page, `${viewport.label} homepage`);
        await expectNoPhpDiagnostics(page, `${viewport.label} homepage`);
    }

    expectNoRuntimeErrors(diagnostics, 'responsive homepage');
});

test('deployed public role login and signup pages render without submitting forms', async ({ page }) => {
    const diagnostics = monitorPage(page);
    const publicLoginRoutes = [
        '/pages/youth-login.php',
        '/pages/lydo-login.php',
        '/pages/sk-login.php',
        '/pages/peso-login.php',
        '/pages/tesda-login.php',
        '/pages/employer-login.php',
        '/pages/training-provider-login.php'
    ];

    for (const route of [...publicLoginRoutes, '/pages/youth-signup.php']) {
        diagnostics.consoleErrors.length = 0;
        diagnostics.pageErrors.length = 0;
        diagnostics.responseErrors.length = 0;

        const response = await page.goto(route);
        expect(response, `${route} did not return a response`).not.toBeNull();
        expect(response.status(), `${route} returned an HTTP error`).toBeLessThan(400);

        if (route.endsWith('youth-signup.php')) {
            await expect(page.locator('input[name="username"]')).toBeVisible();
            await expect(page.locator('input[name="email"]')).toBeVisible();
            await expect(page.locator('input[name="password"]')).toBeVisible();
            await expect(page.locator('input[name="confirm_password"]')).toBeVisible();
        } else {
            await expect(page.locator('input[name="username"]')).toBeVisible();
            await expect(page.locator('input[name="password"]')).toBeVisible();
        }

        await expectNoPhpDiagnostics(page, route);
        expectNoRuntimeErrors(diagnostics, route);
    }
});
