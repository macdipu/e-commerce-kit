// Reviews, information pages and order tracking from a customer's point of view.
import { test, expect } from '@playwright/test';

test('product page shows sample reviews and accepts a new review', async ({ page }) => {
    await page.goto('/products/sundarbans-wild-honey');
    const reviews = page.locator('section[aria-labelledby="reviews-heading"]');
    await page.getByRole('tab', { name: /Customer Reviews|গ্রাহকের রিভিউ/ }).click();
    await expect(reviews).toContainText('নমুনা রিভিউ'); // "Sample review" badge in demo mode

    await page.fill('#rv-name', 'Playwright Reviewer');
    await page.fill('#rv-phone', '017' + String(Date.now()).slice(-8));
    await page.fill('#rv-body', 'Lovely thick honey, arrived well packed.');
    await reviews.getByRole('button', { name: /Submit Review|রিভিউ পাঠান/ }).click();
    await expect(reviews.getByRole('status')).toContainText('ধন্যবাদ');
    await expect(reviews).not.toContainText('Lovely thick honey'); // waits for moderation
});

test('footer links open information pages', async ({ page }) => {
    await page.goto('/');
    await page.locator('footer').getByRole('link', { name: 'গোপনীয়তা নীতি' }).click();
    await expect(page.locator('h1')).toContainText('গোপনীয়তা নীতি');
    await expect(page.locator('main')).not.toContainText('{shop_name}');
});

test('customer tracks an order with order number and phone', async ({ page }) => {
    const phone = '018' + String(Date.now()).slice(-7) + '5'; // demo courier: good record
    await page.goto('/products/turmeric-powder');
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
    await expect(page.locator('main')).toContainText('Turmeric');
});
