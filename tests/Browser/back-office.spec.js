// Money and stock behind the shop: a counter sale with a return, a purchase, a stock count, and an expense in Profit.
import { test, expect } from '@playwright/test';
import { ADMIN, STAFF_PASSWORD } from './env.js';

test.describe.configure({ mode: 'serial' });
// These tests change shared stock, one cash drawer and the "Counter sales" switch: one project only, or the two
// projects would change the same things at the same time. Every check compares before and after, so the tests can
// also run against a demo shop that has been used already.

let page;
let counterWasOff = false;

test.beforeAll(async ({ browser }, info) => {
    test.skip(info.project.name !== 'desktop', 'changes shared stock and settings; runs in the desktop project only');
    page = await browser.newPage();
    page.on('dialog', (dialog) => dialog.accept());
    await page.goto(`${ADMIN}/login`);
    await page.fill('#email', 'admin@demo.hellosquare.test');
    await page.fill('#password', STAFF_PASSWORD);
    await page.click('button[type=submit]');
    await page.waitForURL(`**${ADMIN}`);
});
test.afterAll(async () => {
    if (counterWasOff) await switchCounter(false);
    await page?.close();
});

/** "−৳1,234.50" → -123450 (poisha, like the server, so there is no rounding). */
const poisha = (text) => {
    const amount = Math.round(Number(text.replace(/[^\d.]/g, '')) * 100);
    return /[−-]/.test(text) ? -amount : amount;
};

/** Turns Settings → Shop setup → Counter sales on or off; answers whether it was on. */
async function switchCounter(on) {
    await page.goto(`${ADMIN}/settings/shop-setup`);
    const box = page.getByLabel('Counter sales');
    const was = await box.isChecked();
    if (was !== on) {
        await box.locator('xpath=..').click();
        await page.getByRole('button', { name: 'Save changes' }).click();
        await expect(page.getByText('Settings saved.').first()).toBeVisible();
        await expect(page.locator(`a[href$="${ADMIN}/counter"]`)).toHaveCount(on ? 1 : 0);
    }
    return was;
}

/** Units in stock, as the Products list shows them. */
async function stockOf(sku) {
    await page.goto(`${ADMIN}/products?search=${sku}`);
    const text = await page.getByText(/^[\d,]+ in stock$/).first().innerText();
    return Number(text.replace(/\D/g, ''));
}

/** Types a SKU in the product box and presses Enter, as a barcode scanner does. */
async function pick(sku) {
    const box = page.getByLabel('Search product or SKU');
    await box.fill(sku);
    await expect(page.locator('.pp-row')).toHaveCount(1);
    await expect(page.locator('.pp-row')).toContainText(sku);
    await box.press('Enter');
}

test('a counter sale and a return move the stock and the cash drawer', async () => {
    counterWasOff = !(await switchCounter(true));
    const before = await stockOf('SED-FLX-250');

    await page.goto(`${ADMIN}/counter`);
    const opening = page.locator('#cs-opening');
    await expect(opening.or(page.getByRole('button', { name: 'Close drawer' }))).toBeVisible();
    if (await opening.isVisible()) {
        await opening.fill('1000');
        await page.getByRole('button', { name: 'Open drawer' }).click();
    }
    const drawer = page.getByText(/^Drawer open since/);
    await expect(drawer).toBeVisible();
    const cash = async () => poisha((await drawer.innerText()).split('cash')[1]);
    const cashBefore = await cash();

    // Two units, paid with a larger note.
    await pick('SED-FLX-250');
    await page.getByRole('button', { name: 'One more Flax Seeds' }).click();
    await expect(page.getByLabel('Quantity of Flax Seeds')).toHaveValue('2');
    const complete = page.getByRole('button', { name: /^Complete sale/ });
    await expect(complete).toContainText('300');
    await page.fill('#cs-given', '500');
    await expect(page.getByText(/^Change to give back:/)).toContainText('200');

    const receiptOpens = page.waitForEvent('popup');
    await complete.click();
    const receipt = await receiptOpens;
    await expect(receipt.locator('main')).toContainText('Flax Seeds');
    await expect(receipt.locator('.big')).toContainText('300');
    await receipt.close();
    const number = (await page.getByRole('link', { name: /^Receipt HS-/ }).innerText()).match(/HS-\w+/)[0];
    await expect.poll(cash).toBe(cashBefore + 30000);
    expect(await stockOf('SED-FLX-250')).toBe(before - 2);

    // One of the two comes back.
    await page.goto(`${ADMIN}/counter`);
    await page.getByRole('button', { name: 'Return', exact: true }).click();
    await page.fill('#cs-return-number', number);
    await page.getByRole('button', { name: 'Find' }).click();
    await page.getByLabel('Units of Flax Seeds coming back').fill('1');
    await page.fill('#cs-return-reason', 'Bought one too many');
    await page.getByRole('button', { name: /^Take back and give .*150/ }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect.poll(cash).toBe(cashBefore + 15000);
    expect(await stockOf('SED-FLX-250')).toBe(before - 1);

    // The drawer expects exactly the cash that is left.
    await page.goto(`${ADMIN}/counter`);
    const left = (await cash()) / 100;
    await page.getByRole('button', { name: 'Close drawer' }).click();
    await page.fill('#cs-counted', String(left));
    await expect(page.getByText('The cash is right.')).toBeVisible();
    await page.getByRole('dialog').getByRole('button', { name: 'Close drawer' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Drawer closed. The cash is right.' }).first()).toBeVisible();
});

test('goods from a supplier go into stock only when they are received', async () => {
    const before = await stockOf('BEV-GRT-100');
    const supplier = `Browser Test Traders ${Date.now()}`;

    await page.goto(`${ADMIN}/suppliers`);
    await page.getByRole('button', { name: 'Add supplier' }).click();
    await page.fill('#sup-name', supplier);
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByRole('link', { name: supplier })).toBeVisible();

    await page.goto(`${ADMIN}/purchases/create`);
    await page.selectOption('#po-supplier', { label: supplier });
    await pick('BEV-GRT-100');
    await page.getByLabel('Quantity of Green Tea').fill('10');
    await page.getByLabel('Cost per unit of Green Tea').fill('180.50');
    await expect(page.getByText(/^Total:/)).toContainText('1,805');
    await page.getByRole('button', { name: 'Save purchase' }).click();
    await page.waitForURL(/\/purchases\/\d+$/);
    const purchase = page.url();
    expect(await stockOf('BEV-GRT-100')).toBe(before);

    // Six come now, the other four later.
    for (const [units, total] of [[6, 6], [4, 10]]) {
        await page.goto(purchase);
        await page.getByRole('button', { name: 'Receive goods' }).click();
        await page.getByLabel('Units of Green Tea that came in').fill(String(units));
        await page.getByRole('button', { name: 'Add to stock' }).click();
        await expect(page.getByRole('row').filter({ hasText: 'Green Tea' }).getByRole('cell').nth(2)).toHaveText(String(total));
        expect(await stockOf('BEV-GRT-100')).toBe(before + total);
    }
    await page.goto(purchase);
    await expect(page.getByRole('button', { name: 'Receive goods' })).toHaveCount(0);
    await expect(page.locator('section').filter({ hasText: `You owe ${supplier}` })).toContainText('1,805');
});

test('a stock count corrects the stock to what was scanned', async () => {
    const before = await stockOf('SPC-CIN-100');
    const counted = before === 5 ? 6 : 5; // always a difference, also on a second run

    await page.goto(`${ADMIN}/stock-counts`);
    await page.getByRole('button', { name: 'New count' }).click();
    await page.selectOption('#sc-scope', 'scan');
    await page.getByRole('button', { name: 'Start counting' }).click();
    await page.waitForURL(/\/stock-counts\/\d+$/);

    // A scanner types and presses Enter without waiting for the page.
    await page.locator('#sc-scan').focus();
    for (let i = 0; i < counted; i++) {
        await page.keyboard.type('SPC-CIN-100');
        await page.keyboard.press('Enter');
    }
    await expect(page.getByLabel('Units of Cinnamon Sticks counted')).toHaveValue(String(counted));
    const difference = counted - before;
    await expect(page.getByRole('row').filter({ hasText: 'Cinnamon Sticks' }).getByRole('cell').nth(3))
        .toHaveText(`${difference > 0 ? '+' : '−'}${Math.abs(difference)}`);
    const sheet = page.url();
    expect(await stockOf('SPC-CIN-100')).toBe(before); // nothing changes until it is applied

    await page.goto(sheet);
    await page.getByRole('button', { name: 'Correct the stock' }).click();
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Stock corrected');
    expect(await stockOf('SPC-CIN-100')).toBe(counted);
});

test('an expense lowers the profit of its month by the same amount', async () => {
    const profit = async () => {
        await page.goto(`${ADMIN}/profit`);
        return poisha(await page.getByRole('row', { name: /Before VAT and tax/ }).getByRole('cell').last().innerText());
    };
    const before = await profit();
    const note = `Browser test ads ${Date.now()}`;

    await page.goto(`${ADMIN}/expenses`);
    await page.getByRole('button', { name: 'Add expense' }).click();
    await page.selectOption('#ex-kind', 'ads');
    await page.fill('#ex-amount', '1234.50');
    await page.fill('#ex-note', note);
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    const row = page.getByRole('row').filter({ hasText: note });
    await expect(row).toContainText('1,234.50');
    expect(await profit()).toBe(before - 123450);

    // Deleting it gives the old figure back.
    await page.goto(`${ADMIN}/expenses`);
    await row.getByRole('button', { name: 'Delete' }).click();
    await expect(row).toHaveCount(0);
    expect(await profit()).toBe(before);
});
