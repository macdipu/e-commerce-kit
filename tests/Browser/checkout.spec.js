// Customer journey: product page → Buy now → checkout → thank-you page,
// then staff see the order in the admin panel.
import { test, expect } from '@playwright/test';
import { ADMIN, STAFF_PASSWORD } from './env.js';

test('customer places a cash-on-delivery order', async ({ page }) => {
    await page.goto('/products/happy-speed-cube');
    await expect(page.locator('h1')).toContainText('Happy Speed Cube');

    // Pick the 4x4 size; the price must update.
    await page.getByRole('button', { name: '4x4' }).click();
    await expect(page.locator('#purchase')).toContainText('৳520');

    await page.locator('#purchase').getByRole('button', { name: 'এখনই কিনুন' }).click();
    await page.waitForURL('**/checkout');

    await page.fill('#name', 'Playwright Buyer');
    await page.fill('#phone', '01799999999');
    await page.locator('#phone').blur();
    await page.selectOption('#district', { label: 'ঢাকা' });
    await expect(page.locator('#thana option')).not.toHaveCount(1);
    await page.selectOption('#thana', { label: 'মিরপুর' });
    await page.fill('#address', 'House 1, Road 1, Section 2');
    await page.locator('#address').blur();

    // Inside Dhaka delivery ৳70 → total ৳590
    await expect(page.getByText('৳590').first()).toBeVisible();
    await page.getByRole('button', { name: /অর্ডার নিশ্চিত করুন/ }).click();

    await page.waitForURL('**/thank-you**');
    await expect(page.locator('h1')).toContainText('ধন্যবাদ');
    const orderNumber = (await page.locator('.font-mono').first().innerText()).trim();
    expect(orderNumber).toMatch(/^[A-Z]{1,4}-[A-Z2-9]{8}$/);

    // Staff view
    await page.goto(`${ADMIN}/login`);
    await page.fill('#email', 'sales@demo.ecom.test');
    await page.fill('#password', STAFF_PASSWORD);
    await page.click('button[type=submit]');
    await page.waitForURL(`**${ADMIN}`);
    await page.goto(`${ADMIN}/orders`);
    const row = page.getByRole('row').filter({ hasText: orderNumber });
    await expect(row).toBeVisible();
    await expect(row).toContainText('01799999999');
});

test('cart page updates quantities', async ({ page }) => {
    await page.goto('/products/dinosaur-pop-it-fidget-toy');
    await page.locator('#purchase').getByRole('button', { name: /কার্টে যোগ করুন/ }).click();
    // The button turns into "Remove from cart" once the product is in the cart.
    await expect(page.locator('#purchase').getByRole('button', { name: /কার্ট থেকে সরান|Remove from cart/ })).toBeVisible();
    await page.goto('/cart');
    await page.getByRole('button', { name: 'পরিমাণ বাড়ান' }).first().click();
    await expect(page.locator('main aside')).toContainText('৳420');
});

test('risky number must verify an SMS code before ordering (demo mode)', async ({ page }) => {
    await page.goto('/products/dinosaur-pop-it-fidget-toy');
    await page.locator('#purchase').getByRole('button', { name: 'এখনই কিনুন' }).click();
    await page.waitForURL('**/checkout');
    await page.fill('#name', 'Risky Buyer');
    // Demo courier: numbers ending in 1 have a poor record. A fresh number each run,
    // so a phone verified in an earlier run does not lower the risk score.
    const riskyPhone = '017' + String(Date.now()).slice(-7) + '1';
    await page.fill('#phone', riskyPhone);
    await page.locator('#phone').blur();
    await page.selectOption('#district', { label: 'ঢাকা' });
    await page.fill('#address', 'House 9, Road 9');
    await page.locator('#address').blur();
    await page.getByRole('button', { name: /অর্ডার নিশ্চিত করুন/ }).click();

    const demoCode = await page.locator('text=Your code is').locator('strong').innerText();
    await page.fill('#otpCode', demoCode.trim());
    await page.getByRole('button', { name: 'যাচাই করে অর্ডার করুন' }).click();
    await page.waitForURL('**/thank-you**');
    await expect(page.locator('h1')).toContainText('ধন্যবাদ');
});

test('adds to cart in one click from a product card', async ({ page }) => {
    await page.goto('/search?q=Dinosaur');
    const card = page.locator('main article').filter({ hasText: 'Dinosaur Pop-It Fidget Toy' }).first();
    await card.getByRole('button', { name: /কার্টে যোগ করুন/ }).click();
    await expect(page.getByRole('status')).toContainText('কার্টে যোগ হয়েছে');
    await page.goto('/cart');
    await expect(page.locator('main')).toContainText('Dinosaur Pop-It Fidget Toy');
});
