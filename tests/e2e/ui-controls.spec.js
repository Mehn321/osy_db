'use strict';

const { test, expect } = require('@playwright/test');

async function enterRoleSession(page, role) {
    await page.goto(`/__test/login/${role}`);
    await expect.poll(() => page.evaluate(() => window.PANAON_USER_ROLE)).toBe(role);
}

test('login password visibility control toggles the password field', async ({ page }) => {
    await page.goto('/pages/lydo-login.php');
    const password = page.locator('input[name="password"]');
    await expect(password).toHaveAttribute('type', 'password');
    await page.locator('button.toggle-password-btn').click();
    await expect(password).toHaveAttribute('type', 'text');
    await page.locator('button.toggle-password-btn').click();
    await expect(password).toHaveAttribute('type', 'password');
});

test('role-specific login rejects a different provider role without starting OTP delivery', async ({ page }) => {
    await page.goto('/pages/tesda-login.php');
    await page.locator('input[name="username"]').fill('demo_employer_agri');
    await page.locator('input[name="password"]').fill(process.env.TEST_DEMO_PASSWORD);
    await page.getByRole('button', { name: /sign in/i }).click();
    await expect(page.locator('body')).toContainText(
        'This account is not allowed to sign in on this page.'
    );
    await expect(page).toHaveURL(/tesda-login\.php$/);
});

test('LYDO settings tabs reveal their matching settings sections', async ({ page }) => {
    await enterRoleSession(page, 'lydo');
    await page.goto('/pages/settings.php');

    for (const tab of ['profile', 'security', 'notifications', 'ai', 'match-youth', 'about']) {
        await page.locator(`#tab-${tab}`).click();
        await expect(page.locator(`#section-${tab}`)).toBeVisible();
    }
});

test('LYDO can open and dismiss a youth profile detail dialog', async ({ page }) => {
    await enterRoleSession(page, 'lydo');
    await page.goto('/pages/profiles.php');

    const viewProfile = page.locator('button[onclick^="openLydoProfileModal("]').first();
    await expect(viewProfile).toBeVisible();
    await viewProfile.click();
    await expect(page.locator('#lydoProfileModal')).toBeVisible();
    await page.getByRole('button', { name: 'Close profile details' }).click();
    await expect(page.locator('#lydoProfileModal')).toBeHidden();
});

test('LYDO can open and dismiss opportunity create forms without saving', async ({ page }) => {
    await enterRoleSession(page, 'lydo');
    await page.goto('/pages/opportunities.php');

    for (const type of ['Job Opening', 'Vocational Training']) {
        await page.locator(`button[onclick="openCreateModal('${type}')"]`).click();
        await expect(page.locator('#opportunityModal')).toBeVisible();
        await page.locator('#opportunityModal button[onclick="closeModal()"]').first().click();
        await expect(page.locator('#opportunityModal')).toBeHidden();
    }
});

test('employer job opening details and edit form display required skill names', async ({ page }) => {
    await enterRoleSession(page, 'employer');
    await page.route('**/api/get_opportunities_data.php**', route => route.fulfill({
        contentType: 'application/json',
        body: JSON.stringify({
            success: true,
            opportunities: [{
                id: 42,
                title: 'Sample job',
                type: 'Job Opening',
                status: 'Open',
                location: 'Panaon',
                total_slots: 2,
                deadline: '2099-12-31',
                required_skills: [
                    {skill: 'Welding', importance_level: 'Required'},
                    {skill: 'Communication', importance_level: 'Preferred'}
                ]
            }]
        })
    }));
    await page.goto('/pages/job-openings.php');

    await page.locator('#jobCardsGrid button[onclick^="viewOpportunityDetail("]').click();
    await expect(page.locator('#detailContent')).toContainText('Welding, Communication');
    await expect(page.locator('#detailContent')).not.toContainText('[object Object]');
    await page.locator('#detailModal button[onclick*="classList.add"]').click();

    await page.locator('#jobCardsGrid button[onclick^="openEditModal("]').click();
    await expect(page.locator('#opp_required_skills')).toHaveValue('Welding, Communication');
});

test('LYDO notification broadcast modal opens and closes without sending', async ({ page }) => {
    await enterRoleSession(page, 'lydo');
    await page.goto('/pages/notifications.php');
    await page.locator('button[onclick="openSendNotificationModal()"]').click();
    await expect(page.locator('#sendModal')).toBeVisible();
    await page.locator('#sendModal button[onclick*="classList.add"]').click();
    await expect(page.locator('#sendModal')).toBeHidden();
});

test('youth opportunity detail dialog opens without submitting an application', async ({ page }) => {
    await enterRoleSession(page, 'youth');
    await page.goto('/pages/opportunities.php');

    const viewDetails = page.getByRole('button', { name: /view details/i }).first();
    await expect(viewDetails).toBeVisible();
    await viewDetails.click();
    await expect(page.locator('#detailModal')).toBeVisible();
    await page.locator('#detailModal button[onclick*="classList.add"]').first().click();
    await expect(page.locator('#detailModal')).toBeHidden();
});

test('SK role menu can be opened and closed at mobile width', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 812 });
    await enterRoleSession(page, 'sk_chairman');
    const menuButton = page.getByRole('button', { name: 'Toggle menu' });
    await expect(menuButton).toBeVisible();
    await menuButton.click();
    await expect(menuButton).toHaveAttribute('aria-expanded', 'true');
    await menuButton.click();
    await expect(menuButton).toHaveAttribute('aria-expanded', 'false');
});
