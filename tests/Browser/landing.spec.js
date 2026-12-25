// Facebook-ad landing page: choose quantities, order without leaving the page.
import { test, expect } from '@playwright/test';

test('customer orders from a landing page with offer price and free delivery', async ({ page }) => {
    await page.goto('/landing/big-building-blocks-offer');
    await expect(page.locator('h1')).toContainText('বিল্ডিং ব্লক');

    const form = page.locator('#order');
    await expect(form).toContainText('৳2,500');          // landing-only price
    await form.getByRole('button', { name: 'পরিমাণ বাড়ান' }).nth(1).click(); // add the puzzle
    await expect(form).toContainText('৳2,880');

    await form.locator('#lo-name').fill('Landing Tester');
    await form.locator('#lo-phone').fill('01788888888');
    await form.locator('#lo-district').selectOption({ label: 'খুলনা' });
    await form.locator('#lo-address').fill('Road 3, Sonadanga');
    await form.locator('#lo-address').blur();
    await expect(form.getByText('ফ্রি').first()).toBeVisible();     // free delivery outside Dhaka too

    await form.getByRole('button', { name: /এখনই অর্ডার করুন/ }).click();
    await page.waitForURL('**/thank-you**');
    await expect(page.getByText('৳2,880').last()).toBeVisible();
});
