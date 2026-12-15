// Staff workflow and layout checks across screen sizes.
import { test, expect } from '@playwright/test';
import { ADMIN, STAFF_PASSWORD } from './env.js';

test('staff confirm a new order from the admin panel', async ({ page }) => {
    // A customer orders first.
    const phone = '019' + String(Date.now()).slice(-7) + '6'; // demo courier: good record
    await page.goto('/products/turmeric-powder');
    await page.locator('#purchase').getByRole('button', { name: 'এখনই কিনুন' }).click();
    await page.waitForURL('**/checkout');
    await page.fill('#name', 'Admin Flow Buyer');
    await page.fill('#phone', phone);
    await page.locator('#phone').blur();
    await page.selectOption('#district', { label: 'ঢাকা' });
    await page.fill('#address', 'House 7, Road 7');
    await page.locator('#address').blur();
    await page.getByRole('button', { name: /অর্ডার নিশ্চিত করুন/ }).click();
    await page.waitForURL('**/thank-you**');
    const orderNumber = (await page.locator('.font-mono').first().innerText()).trim();

    // Staff confirm it.
    await page.goto(`${ADMIN}/login`);
    await page.fill('#email', 'manager@demo.hellosquare.test');
    await page.fill('#password', STAFF_PASSWORD);
    await page.click('button[type=submit]');
    await page.waitForURL(`**${ADMIN}`);
    await page.goto(`${ADMIN}/orders`);
    await page.getByRole('row').filter({ hasText: orderNumber }).getByRole('link').first().click();
    await expect(page.locator('main')).toContainText(orderNumber);
    await page.getByRole('button', { name: 'Confirmed', exact: true }).click();
    await expect(page.locator('main').getByText('Confirmed').first()).toBeVisible();
    await page.reload();
    await expect(page.locator('main')).toContainText('Confirmed');
});

for (const [w, h] of [[360, 740], [768, 1024], [1920, 1080]]) {
    test(`pages fit a ${w}px wide screen without sideways scrolling`, async ({ page }) => {
        await page.setViewportSize({ width: w, height: h });
        for (const path of ['/', '/shop', '/products/cold-pressed-mustard-oil', '/cart', '/checkout', '/track-order', '/pages/faq']) {
            await page.goto(path);
            const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
            expect(overflow, `${path} at ${w}px`).toBeLessThanOrEqual(1);
        }
    });
}
