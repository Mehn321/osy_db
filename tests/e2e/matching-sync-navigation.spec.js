'use strict';

const { test, expect } = require('@playwright/test');

test('manual match-score sync dispatch survives settings-page navigation', async ({ page }) => {
    await page.addInitScript(() => {
        const nativeFetch = window.fetch.bind(window);
        window.fetch = (input, init) => {
            if (String(input).includes('trigger_global_sync.php')) {
                sessionStorage.setItem(
                    'matchingSyncKeepalive',
                    String(Boolean(init && init.keepalive))
                );
            }
            return nativeFetch(input, init);
        };
    });

    await page.goto('/__test/login/lydo');
    await expect.poll(() => page.evaluate(() => window.PANAON_USER_ROLE)).toBe('lydo');
    await page.goto('/pages/settings.php?tab=match-youth');

    let resolveDispatch;
    const dispatchHandled = new Promise(resolve => {
        resolveDispatch = resolve;
    });
    await page.route('**/api/trigger_global_sync.php', async route => {
        await new Promise(resolve => setTimeout(resolve, 500));
        await route.fulfill({
            status: 200,
            contentType: 'application/json',
            body: JSON.stringify({
                success: true,
                message: 'Match-score recalculation was queued.'
            })
        });
        resolveDispatch();
    });

    await page.evaluate(() => window.triggerGlobalSync(false));
    await page.waitForRequest(request => request.url().includes('/api/trigger_global_sync.php'));
    await page.goto('/pages/dashboard.php');
    await dispatchHandled;

    expect(await page.evaluate(() => sessionStorage.getItem('matchingSyncKeepalive'))).toBe('true');
});
