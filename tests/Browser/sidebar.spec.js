// The admin menu keeps its scroll place when you open another page from it, on phone, tablet and desktop:
// plain items, pages inside the Settings drawer, and jumps between two drawers (the "Test drawer" group is
// shown only in browser tests, HS_TEST_MENU in playwright.config.js).
import { test, expect } from '@playwright/test';
import { ADMIN, STAFF_PASSWORD } from './env.js';

test.describe.configure({ mode: 'serial' });

let page;
test.beforeAll(async ({ browser }) => {
    // Log in once: the login form allows only a few tries a minute.
    page = await browser.newPage();
    await page.goto(`${ADMIN}/login`);
    await page.fill('#email', 'admin@demo.hellosquare.test');
    await page.fill('#password', STAFF_PASSWORD);
    await page.click('button[type=submit]');
    await page.waitForURL(`**${ADMIN}`);
});
test.afterAll(async () => { await page?.close(); });

const side = () => page.locator('.shell > .side');
const top = () => side().evaluate((el) => el.scrollTop);
const link = (name) => side().getByRole('link', { name, exact: true });
const drawer = (name) => side().getByRole('button', { name, exact: true });

for (const [w, h] of [[390, 700], [820, 600], [1366, 600]]) {
    test(`admin menu keeps its place at ${w}px`, async () => {
        const small = w < 1100; // phone/tablet: the full menu is a drawer opened with the menu button
        await page.setViewportSize({ width: w, height: h });
        await page.goto(ADMIN);
        const openMenu = async () => { if (small) await page.locator('.menu-btn').click(); await expect(side()).toBeVisible(); };
        const closeMenuIfOpen = async () => { if (small && await page.locator('.side.open').count()) await page.keyboard.press('Escape'); };
        // Opens a page from the menu and checks the menu is shown where it was (or, when a drawer
        // closed or opened and the menu changed height, that the clicked item is in view, not the top).
        const go = async (name, url, sameHeight) => {
            // A long, just opened drawer may leave the item below the screen: bring it into view first, as a person would.
            await link(name).scrollIntoViewIfNeeded();
            const before = await top();
            const y = async () => (await link(name).boundingBox()).y;
            const yBefore = await y();
            await link(name).click();
            await page.waitForURL(url);
            await openMenu();
            await expect(link(name)).toBeInViewport();
            // The clicked item is back at the same height on screen: no jump. (When a drawer closed and the
            // menu got shorter, it may not scroll that far: then the menu is at its very end.)
            const atEnd = () => side().evaluate((el) => el.scrollTop >= el.scrollHeight - el.clientHeight - 1);
            await expect.poll(async () => Math.abs((await y()) - yBefore) < 4 || await atEnd(), { message: name + ' moved on screen' }).toBe(true);
            // back-office.spec.js may switch the counter off meanwhile: one item less, so the menu's end is higher up.
            if (sameHeight) await expect.poll(async () => (await top()) > before - 4 || await atEnd()).toBe(true);
            else await expect.poll(top).toBeGreaterThan(0);
            return before;
        };

        // 1. A plain item near the bottom.
        await openMenu();
        await side().evaluate((el) => { el.scrollTop = el.scrollHeight; });
        await expect.poll(top).toBeGreaterThan(0);
        const kept = await go('Audit log', '**/audit-log**', true);
        await expect.poll(top).toBeLessThan(kept + 4);

        // 2. Settings drawer, then Telegram (the owner's case).
        await drawer('Settings').click();
        await expect(link('Telegram')).toBeVisible();
        await side().evaluate((el) => { el.scrollTop = el.scrollHeight; });
        await go('Telegram', '**/settings/telegram**', true);

        // A full reload keeps it too.
        await page.reload();
        await openMenu();
        await expect(link('Telegram')).toBeInViewport();
        await expect.poll(top).toBeGreaterThan(0);

        // 3. From a Settings page into the other drawer (Settings closes, Test drawer opens).
        await drawer('Test drawer').click();
        await go('New product', '**/products/create**', false);

        // 4. And back into Settings from the Test drawer.
        await drawer('Settings').click();
        await go('Business', '**/settings/business**', false);
        await closeMenuIfOpen();
    });
}
