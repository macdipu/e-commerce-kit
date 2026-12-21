// Every <select> opens the project's own list (resources/js/app.js) instead of the browser's:
// on screen, at least as wide as its box, with search on long lists; the value still
// reaches Livewire (the area list loads after choosing a district).
import { test, expect } from '@playwright/test';
import { ADMIN, STAFF_PASSWORD } from './env.js';

async function openList(page, isMobile, selector) {
    const box = page.locator(selector);
    if (isMobile) await box.tap(); else await box.click();
    const pop = page.locator('.hs-sel-pop');
    await expect(pop).toBeVisible();
    return { box, pop };
}

async function expectOnScreen(page, box, pop) {
    const b = await box.boundingBox();
    const p = await pop.boundingBox();
    const vw = page.viewportSize().width;
    expect(p.x).toBeGreaterThanOrEqual(0);
    expect(p.x + p.width).toBeLessThanOrEqual(vw);
    expect(p.width).toBeGreaterThanOrEqual(Math.min(b.width, vw - 16) - 1);
}

test('checkout district and area use the project list', async ({ page, isMobile }) => {
    await page.goto('/products/cold-pressed-mustard-oil');
    await page.locator('#purchase').getByRole('button', { name: /এখনই কিনুন|Buy now/ }).click();
    await page.waitForURL('**/checkout');

    // District: long list, so it has a search box.
    let { box, pop } = await openList(page, isMobile, '#district');
    await expectOnScreen(page, box, pop);
    const search = pop.locator('.hs-sel-search');
    await search.fill('zzzz');
    await expect(pop.locator('.hs-sel-empty')).toBeVisible();
    await search.fill('');
    await pop.getByRole('option', { name: /^(ঢাকা|Dhaka)$/ }).click();
    await expect(pop).toBeHidden();
    await expect(page.locator('#district option:checked')).toHaveText(/^(ঢাকা|Dhaka)$/);
    await expect(page.locator('#thana option')).not.toHaveCount(1); // Livewire loaded the areas

    // Area: pick one; the chosen row is ticked next time.
    ({ box, pop } = await openList(page, isMobile, '#thana'));
    await expectOnScreen(page, box, pop);
    await pop.getByRole('option', { name: /^(মিরপুর|Mirpur)$/ }).click();
    await expect(page.locator('#thana option:checked')).toHaveText(/^(মিরপুর|Mirpur)$/);

    ({ pop } = await openList(page, isMobile, '#thana'));
    await expect(pop.locator('.is-chosen')).toHaveText(/^(মিরপুর|Mirpur)$/);
    await page.keyboard.press('Escape');
    await expect(pop).toBeHidden();
});

// Admin popovers (Filter, row "⋯" menus) stay inside the screen and are not cut off by
// the table they sit in (resources/js/app.js: "Keep every popover on screen").
test('admin filter and row menus stay on screen', async ({ page }) => {
    await page.goto(`${ADMIN}/login`);
    await page.fill('#email', 'admin@demo.hellosquare.test');
    await page.fill('#password', STAFF_PASSWORD);
    await page.click('button[type=submit]');
    await page.waitForURL(`**${ADMIN}`);
    const vw = page.viewportSize().width;
    const inside = async (pop) => {
        const p = await pop.boundingBox();
        expect(p.x).toBeGreaterThanOrEqual(0);
        expect(p.x + p.width).toBeLessThanOrEqual(vw);
        return p;
    };

    await page.goto(`${ADMIN}/orders`);
    const filter = page.getByRole('button', { name: /^Filter/ });
    await filter.click();
    const pop = page.locator('.pop').filter({ hasText: 'Assigned to' });
    await expect(pop).toBeVisible();
    const p = await inside(pop);
    const b = await filter.boundingBox();
    // Lined up with one edge of the button, or, where that would push it off a narrow screen, held at the screen edge.
    const lined = Math.min(Math.abs(p.x - b.x), Math.abs(p.x + p.width - (b.x + b.width))) < 1.5;
    const held = p.x <= 16 || p.x + p.width >= vw - 16;
    expect(lined || held, `menu at ${p.x}..${p.x + p.width}, button at ${b.x}..${b.x + b.width}, screen ${vw}`).toBe(true);

    // A coupon row menu: the whole menu can be seen (not cut off by the table).
    await page.goto(`${ADMIN}/coupons`);
    await page.getByRole('button', { name: /actions for/i }).first().click();
    const menu = page.locator('.pop:visible').last();
    await expect(menu).toBeVisible();
    await inside(menu);
    const last = menu.locator('button, a').last();
    await expect(last).toBeInViewport({ ratio: 1 });
    const lb = await last.boundingBox();
    const hit = await page.evaluate(([x, y]) => document.elementFromPoint(x, y)?.closest('.pop') !== null, [lb.x + lb.width / 2, lb.y + lb.height / 2]);
    expect(hit).toBe(true);
});
