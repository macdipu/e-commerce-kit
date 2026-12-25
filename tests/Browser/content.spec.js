// Reviews, information pages and order tracking from a customer's point of view.
import { test, expect } from '@playwright/test';

test('product page shows sample reviews and asks a visitor to sign in to review', async ({ page }) => {
    await page.goto('/products/tea-party-play-set');
    const reviews = page.locator('section[aria-labelledby="reviews-heading"]');
    await page.getByRole('tab', { name: /Customer Reviews|গ্রাহকের রিভিউ/ }).click();
    await expect(reviews).toContainText('নমুনা রিভিউ'); // "Sample review" badge in demo mode

    // Reviews are written by signed-in customers: a visitor is asked to sign in.
    await expect(reviews.getByRole('link', { name: /Sign in to review|রিভিউ দিতে সাইন ইন করুন/ })).toBeVisible();
    await expect(page.locator('#rv-body')).toHaveCount(0);
});

test('footer links open information pages', async ({ page }) => {
    await page.goto('/');
    await page.locator('footer').getByRole('link', { name: 'গোপনীয়তা নীতি' }).click();
    await expect(page.locator('h1')).toContainText('গোপনীয়তা নীতি');
    await expect(page.locator('main')).not.toContainText('{shop_name}');
});

test('customer tracks an order with order number and phone', async ({ page }) => {
    const phone = '018' + String(Date.now()).slice(-7) + '5'; // demo courier: good record
    await page.goto('/products/dinosaur-pop-it-fidget-toy');
    await page.locator('#purchase').getByRole('button', { name: 'এখনই কিনুন' }).click();
    await page.waitForURL('**/checkout');
    await page.fill('#name', 'Tracking Buyer');
    await page.fill('#phone', phone);
    await page.locator('#phone').blur();
    await page.selectOption('#district', { label: 'ঢাকা' });
    await page.fill('#address', 'House 5, Road 5');
    await page.locator('#address').blur();
    await page.getByRole('button', { name: /অর্ডার নিশ্চিত করুন/ }).click();
    await page.waitForURL('**/thank-you**');
    const orderNumber = (await page.locator('.font-mono').first().innerText()).trim();

    // Secret link from the thank-you page
    await page.getByRole('link', { name: 'এই অর্ডার ট্র্যাক করুন' }).click();
    await expect(page.locator('main')).toContainText(orderNumber);

    // Manual lookup
    await page.goto('/track-order');
    await page.fill('#tr-order', orderNumber.toLowerCase());
    await page.fill('#tr-phone', phone);
    await page.getByRole('button', { name: 'ট্র্যাক করুন' }).click();
    await expect(page.locator('main')).toContainText('Dinosaur Pop-It');
});
