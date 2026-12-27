import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';

async function signIn(page: Page, user: 'operator' | 'viewer') {
    await page.goto('/login');
    await page.getByLabel('Email').fill(`${user}@example.com`);
    await page.getByLabel('Password').fill('demo-password');
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page.getByRole('link', { name: /Stopped/ })).toBeVisible();
}

/** Opens the newest stopped order with this text in the list. */
async function openOrder(page: Page, text: string) {
    await page.getByRole('listitem').getByRole('link', { name: text }).first().click();
}

async function expectAccessible(page: Page) {
    const { violations } = await new AxeBuilder({ page }).analyze();
    expect(violations.map(({ id, nodes }) => `${id}: ${nodes.map((node) => node.target).join(', ')}`)).toEqual([]);
}

test('a visitor must sign in', async ({ page }) => {
    await page.goto('/orders');
    await expect(page).toHaveURL(/\/login$/);
    await expectAccessible(page);

    await page.getByLabel('Email').fill('operator@example.com');
    await page.getByLabel('Password').fill('wrong');
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page.getByRole('alert')).toHaveText('The email or the password is wrong.');
});

test('a viewer sees the order but has no buttons', async ({ page }) => {
    await signIn(page, 'viewer');
    await openOrder(page, 'add up to');

    await expect(page.getByRole('heading', { name: 'The ERP refused this order' })).toBeVisible();
    await expect(page.getByText('An operator can send it again.')).toBeVisible();
    await expect(page.getByRole('button', { name: /Approve|Reject|Send again/ })).toHaveCount(0);
    await expectAccessible(page);
});

test('an operator tries again without a fix, and the ERP refuses again', async ({ page }) => {
    await signIn(page, 'operator');
    await openOrder(page, 'Unknown product');
    const refusals = page.getByText('Sent: the ERP refused the order');
    await expect(refusals.first()).toBeVisible();
    const before = await refusals.count();

    await page.getByRole('button', { name: 'Send again' }).click();

    await expect(page.getByText('Olivia Reed tried again').last()).toBeVisible();
    await expect(refusals).toHaveCount(before + 1, { timeout: 15_000 });
});

test('an operator approves a change on a phone, and the ERP gets the order', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 812 });
    await signIn(page, 'operator');
    await openOrder(page, 'add up to');

    await expect(page.getByRole('link', { name: 'All orders' })).toBeVisible();
    await expectAccessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(375);

    await page.getByRole('button', { name: 'Approve and send' }).click();

    await expect(page.getByRole('heading', { name: 'The ERP has this order' })).toBeVisible({ timeout: 15_000 });
    await expect(page.locator('.timeline li')).toContainText([
        'The store sent the order',
        'Sent: the ERP refused the order',
        'Total: $12.90 to $129.00',
        'Sent: the ERP created the order',
    ]);
});

test('sign out ends the session', async ({ page }) => {
    await signIn(page, 'viewer');
    await page.getByRole('button', { name: 'Sign out' }).click();
    await expect(page).toHaveURL(/\/login$/);

    await page.goto('/orders');
    await expect(page).toHaveURL(/\/login$/);
});
