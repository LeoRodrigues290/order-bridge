import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

test('a visitor approves a change without a login', async ({ page }) => {
    await page.goto('./');
    await page.getByRole('link', { name: 'W-1007' }).click();
    await page.getByRole('button', { name: 'Approve and send' }).click();

    await expect(page.getByRole('heading', { name: 'The ERP has this order' })).toBeVisible();
    await expect(page.getByText('Total: $12.90 to $129.00')).toBeVisible();
    expect((await new AxeBuilder({ page }).analyze()).violations).toEqual([]);
});

test('an order without a fix is refused again', async ({ page }) => {
    await page.goto('./');
    await page.getByRole('link', { name: 'W-1005' }).click();
    await page.getByRole('button', { name: 'Send again' }).click();

    await expect(page.getByText('Sent: the ERP refused the order')).toHaveCount(2);
});

test('the address of an order works after a reload', async ({ page }) => {
    await page.goto('./orders/W-1006');
    await expect(page.getByRole('heading', { name: 'The ERP has this order more than once' })).toBeVisible();
    await page.getByRole('button', { name: 'Ask the ERP again' }).click();
    await expect(page.getByRole('heading', { name: 'The ERP has this order', exact: true })).toBeVisible();
});

test('a viewer signs in and cannot act', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 812 });
    await page.goto('./');
    await page.getByRole('button', { name: 'Sign out' }).click();
    await expect(page.getByRole('heading', { name: 'Sign in' })).toBeVisible();
    await page.reload();
    await page.getByRole('button', { name: 'Sign out' }).click();
    await page.getByLabel('Email').fill('viewer@example.com');
    await page.getByLabel('Password').fill('demo-password');
    await page.getByRole('button', { name: 'Sign in' }).click();
    await page.getByRole('link', { name: 'W-1007' }).click();

    await expect(page.getByText('An operator can send it again.')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Approve and send' })).toHaveCount(0);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(375);
});
