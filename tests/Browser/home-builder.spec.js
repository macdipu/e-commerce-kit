// Home page builder: drag a section (mouse/touch pointer), use the arrows, save, and see the shop follow.
import { test, expect } from '@playwright/test';
import { ADMIN, STAFF_PASSWORD } from './env.js';

test.describe.configure({ mode: 'serial' });
// These tests change the shop's saved settings: run them in one project only, or the two projects
// would edit the same settings at the same time. Phone and desktop widths are covered below.

let page;
test.beforeAll(async ({ browser }, info) => {
    test.skip(info.project.name !== 'desktop', 'changes shared settings; runs in the desktop project only');
    page = await browser.newPage();
    await page.goto(`${ADMIN}/login`);
    await page.fill('#email', 'admin@demo.ecom.test');
    await page.fill('#password', STAFF_PASSWORD);
    await page.click('button[type=submit]');
    await page.waitForURL(`**${ADMIN}`);
});
test.afterAll(async () => { await page?.close(); });

const keys = () => page.locator('[data-home-sections] [data-sort-row]').evaluateAll((rows) => rows.map((r) => r.dataset.key));
const headingOrder = async () => page.evaluate(() => ['say-heading', 'cat-heading', 'top-heading', 'all-heading']
    .map((id) => [id, document.getElementById(id)]).filter(([, el]) => el)
    .sort((a, b) => (a[1].compareDocumentPosition(b[1]) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1)).map(([id]) => id));

test('preview shows unsaved changes only to the editor', async ({ browser }) => {
    await page.setViewportSize({ width: 1366, height: 900 });
    await page.goto(`${ADMIN}/settings/storefront`);
    await page.getByLabel('All products heading').fill('শুধু প্রিভিউ');
    await page.getByRole('button', { name: 'Move Customer reviews up' }).click();
    await page.getByRole('button', { name: 'Preview' }).click();

    const frame = page.frameLocator('[data-preview-frame]');
    await expect(frame.getByRole('heading', { name: 'শুধু প্রিভিউ' })).toBeVisible();
    await expect(frame.locator('[data-preview-bar]')).toBeVisible();
    // Phone width inside the window: the shop switches to its phone layout, no sideways scroll.
    await page.getByRole('button', { name: 'Phone' }).click();
    await expect(page.locator('[data-preview-frame]')).toHaveCSS('width', '390px');
    await expect.poll(() => page.frame({ url: /preview=/ })?.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1);

    // A customer (another browser) sees the saved shop.
    const guest = await browser.newPage();
    await guest.goto('/');
    await expect(guest.getByRole('heading', { name: 'শুধু প্রিভিউ' })).toHaveCount(0);
    await guest.close();

    // Close: the preview ends; nothing was saved.
    const ended = page.waitForResponse((r) => r.request().method() === 'POST' && r.url().includes('/update'));
    await page.getByRole('button', { name: 'Close preview' }).click();
    await expect(page.locator('[data-preview-frame]')).toHaveCount(0);
    await ended; // the server has ended the preview
    await page.goto('/');
    await expect(page.getByRole('heading', { name: 'শুধু প্রিভিউ' })).toHaveCount(0);
    await expect(page.locator('[data-preview-bar]')).toHaveCount(0);
});

for (const [w, h] of [[390, 800], [1366, 900]]) {
    test(`drag, arrows and save change the home page at ${w}px`, async () => {
        await page.setViewportSize({ width: w, height: h });
        await page.goto(`${ADMIN}/settings/storefront`);
        page.once('dialog', (d) => d.accept());
        await page.getByRole('button', { name: 'Reset order' }).click();
        await expect.poll(keys).toEqual(['hero', 'categories', 'window', 'best_sellers', 'assistant', 'category_rows', 'wide_banner', 'all_products', 'reviews']);

        // Drag "Customer reviews" (last) above "Banner slider" (first).
        const handle = page.getByRole('button', { name: 'Drag to move Customer reviews' });
        const target = page.locator('[data-sort-row][data-key="hero"]');
        await handle.evaluate((el) => el.scrollIntoView({ block: 'center' }));
        const hb = await handle.boundingBox();
        await page.mouse.move(hb.x + hb.width / 2, hb.y + hb.height / 2);
        await page.mouse.down();
        // Move in steps up to the top of the list (the page scrolls near the edge if needed).
        for (let i = 0; i < 40; i++) {
            const tb = await target.boundingBox();
            await page.mouse.move(hb.x + hb.width / 2, tb.y + 4, { steps: 2 });
            if (tb.y > 70) break;
            await page.mouse.wheel(0, -200);
        }
        await expect(target).toHaveClass(/drop-before/);
        await page.mouse.up();
        await expect.poll(keys).toEqual(['reviews', 'hero', 'categories', 'window', 'best_sellers', 'assistant', 'category_rows', 'wide_banner', 'all_products']);

        // Arrow: "All products" one up (above the wide banner).
        await page.getByRole('button', { name: 'Move All products up' }).click();
        await expect.poll(keys).toEqual(['reviews', 'hero', 'categories', 'window', 'best_sellers', 'assistant', 'category_rows', 'all_products', 'wide_banner']);

        // A heading of the owner's own, then save.
        await page.getByLabel('All products heading').fill('সব পণ্য');
        await page.getByRole('button', { name: 'Save changes' }).first().click();
        await expect(page.getByText('Storefront saved.')).toBeVisible();

        // The shop follows: reviews first, own heading shown.
        await page.goto('/');
        await expect(page.getByRole('heading', { name: 'সব পণ্য' })).toBeVisible();
        const order = await headingOrder();
        expect(order[0]).toBe('say-heading');
        expect(order.indexOf('cat-heading')).toBeLessThan(order.indexOf('top-heading'));
        // Nothing sideways-scrolls.
        expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1);

        // Put it back for the next run.
        await page.goto(`${ADMIN}/settings/storefront`);
        page.once('dialog', (d) => d.accept());
        await page.getByRole('button', { name: 'Reset order' }).click();
        await page.getByLabel('All products heading').fill('');
        await page.getByRole('button', { name: 'Save changes' }).first().click();
        await expect(page.getByText('Storefront saved.')).toBeVisible();
    });
}
