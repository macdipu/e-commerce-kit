// Money and stock behind the shop: a counter sale with a return, a purchase, a stock count, an expense in Profit,
// and a customer who cancels one order and sends back part of another.
import { test, expect } from '@playwright/test';
import { ADMIN, STAFF_PASSWORD } from './env.js';

test.describe.configure({ mode: 'serial' });
// These tests change shared stock, one cash drawer and the "Counter sales" switch: one project only, or the two
// projects would change the same things at the same time. Every check compares before and after, so the tests can
// also run against a demo shop that has been used already.

let page;
let counterWasOff = false;
let returnsWereOff = false;
let shopper; // a customer in another browser, and the order they placed
let number;
let phone;

test.beforeAll(async ({ browser }, info) => {
    test.skip(info.project.name !== 'desktop', 'changes shared stock and settings; runs in the desktop project only');
    page = await browser.newPage();
    page.on('dialog', (dialog) => dialog.accept());
    await page.goto(`${ADMIN}/login`);
    // Not the account the other files use: the login form allows only a few tries a minute for each.
    await page.fill('#email', 'super-admin@demo.ecom.test');
    await page.fill('#password', STAFF_PASSWORD);
    await page.click('button[type=submit]');
    await page.waitForURL(`**${ADMIN}`);
});
test.afterAll(async () => {
    if (counterWasOff) await switchCounter(false);
    if (returnsWereOff) await switchReturns(false);
    await shopper?.close();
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

/** Turns Settings → Order management → "Allow customers to request returns" on or off; answers whether it was on. */
async function switchReturns(on) {
    await page.goto(`${ADMIN}/settings/order-management`);
    const box = page.getByLabel('Allow customers to request returns');
    const was = await box.isChecked();
    if (was !== on) {
        await box.locator('xpath=..').click();
        await page.getByRole('button', { name: 'Save changes' }).click();
        await expect(page.getByText('Order settings saved.')).toBeVisible();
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
    // The picker tells the page in a second request: wait for it, or a quick "Save" gets there first.
    const added = page.waitForResponse((r) => (r.request().postData() || '').includes('order-product-picked'));
    await box.press('Enter');
    await added;
}

test('a counter sale and a return move the stock and the cash drawer', async () => {
    counterWasOff = !(await switchCounter(true));
    const before = await stockOf('KDZ-N0303');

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
    await pick('KDZ-N0303');
    await page.getByRole('button', { name: 'One more Stacking Learning Cups' }).click();
    await expect(page.getByLabel('Quantity of Stacking Learning Cups')).toHaveValue('2');
    const complete = page.getByRole('button', { name: /^Complete sale/ });
    await expect(complete).toContainText('700');
    await page.fill('#cs-given', '1000');
    await expect(page.getByText(/^Change to give back:/)).toContainText('300');

    const receiptOpens = page.waitForEvent('popup');
    await complete.click();
    const receipt = await receiptOpens;
    await expect(receipt.locator('main')).toContainText('Stacking Learning Cups');
    await expect(receipt.locator('.big')).toContainText('700');
    await receipt.close();
    const number = (await page.getByRole('link', { name: /^Receipt EK-/ }).innerText()).match(/EK-\w+/)[0];
    await expect.poll(cash).toBe(cashBefore + 70000);
    expect(await stockOf('KDZ-N0303')).toBe(before - 2);

    // One of the two comes back.
    await page.goto(`${ADMIN}/counter`);
    await page.getByRole('button', { name: 'Return', exact: true }).click();
    await page.fill('#cs-return-number', number);
    await page.getByRole('button', { name: 'Find' }).click();
    await page.getByLabel('Units of Stacking Learning Cups coming back').fill('1');
    await page.fill('#cs-return-reason', 'Bought one too many');
    await page.getByRole('button', { name: /^Take back and give .*350/ }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect.poll(cash).toBe(cashBefore + 35000);
    expect(await stockOf('KDZ-N0303')).toBe(before - 1);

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
    const before = await stockOf('KDZ-N0045');
    const supplier = `Browser Test Traders ${Date.now()}`;

    await page.goto(`${ADMIN}/suppliers`);
    await page.getByRole('button', { name: 'Add supplier' }).click();
    await page.fill('#sup-name', supplier);
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByRole('link', { name: supplier })).toBeVisible();

    await page.goto(`${ADMIN}/purchases/create`);
    await page.selectOption('#po-supplier', { label: supplier });
    await pick('KDZ-N0045');
    await page.getByLabel('Quantity of Bangla Alphabet Puzzle Board').fill('10');
    await page.getByLabel('Cost per unit of Bangla Alphabet Puzzle Board').fill('180.50');
    await expect(page.getByText(/^Total:/)).toContainText('1,805');
    await page.getByRole('button', { name: 'Save purchase' }).click();
    await page.waitForURL(/\/purchases\/\d+$/);
    const purchase = page.url();
    expect(await stockOf('KDZ-N0045')).toBe(before);

    // Six come now, the other four later.
    for (const [units, total] of [[6, 6], [4, 10]]) {
        await page.goto(purchase);
        await page.getByRole('button', { name: 'Receive goods' }).click();
        await page.getByLabel('Units of Bangla Alphabet Puzzle Board that came in').fill(String(units));
        await page.getByRole('button', { name: 'Add to stock' }).click();
        await expect(page.getByRole('row').filter({ hasText: 'Bangla Alphabet Puzzle Board' }).getByRole('cell').nth(2)).toHaveText(String(total));
        expect(await stockOf('KDZ-N0045')).toBe(before + total);
    }
    await page.goto(purchase);
    await expect(page.getByRole('button', { name: 'Receive goods' })).toHaveCount(0);
    await expect(page.locator('section').filter({ hasText: `You owe ${supplier}` })).toContainText('1,805');
});

test('a stock count corrects the stock to what was scanned', async () => {
    const before = await stockOf('KDZ-N0384');
    const counted = before === 5 ? 6 : 5; // always a difference, also on a second run

    await page.goto(`${ADMIN}/stock-counts`);
    await page.getByRole('button', { name: 'New count' }).click();
    await page.selectOption('#sc-scope', 'scan');
    await page.getByRole('button', { name: 'Start counting' }).click();
    await page.waitForURL(/\/stock-counts\/\d+$/);

    // A scanner types and presses Enter without waiting for the page.
    await page.locator('#sc-scan').focus();
    for (let i = 0; i < counted; i++) {
        await page.keyboard.type('KDZ-N0384');
        await page.keyboard.press('Enter');
    }
    await expect(page.getByLabel('Units of Doctor Play Set counted')).toHaveValue(String(counted));
    const difference = counted - before;
    await expect(page.getByRole('row').filter({ hasText: 'Doctor Play Set' }).getByRole('cell').nth(3))
        .toHaveText(`${difference > 0 ? '+' : '−'}${Math.abs(difference)}`);
    const sheet = page.url();
    expect(await stockOf('KDZ-N0384')).toBe(before); // nothing changes until it is applied

    await page.goto(sheet);
    await page.getByRole('button', { name: 'Correct the stock' }).click();
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Stock corrected');
    expect(await stockOf('KDZ-N0384')).toBe(counted);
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

/** The customer opens their order with its number and their phone. */
async function openTracking() {
    await shopper.goto('/track-order');
    await shopper.fill('#tr-order', number);
    await shopper.fill('#tr-phone', phone);
    await shopper.locator('#tr-phone').press('Enter');
    await expect(shopper.getByText(number)).toBeVisible();
}

test('a customer cancels a new order by themselves', async ({ browser }) => {
    const before = await stockOf('KDZ-N0324');
    // Taken on the phone by staff: checkouts are limited to a few an hour from one connection, and the other tests use them.
    phone = '019' + String(Date.now()).slice(-7) + '6';
    await page.goto(`${ADMIN}/orders/create`);
    await pick('KDZ-N0324');
    await page.getByLabel('Phone number').fill(phone);
    await page.getByLabel('Full name').fill('Return Flow Buyer');
    await page.getByLabel('District').selectOption({ label: 'Dhaka' });
    await page.getByLabel('Address', { exact: true }).fill('House 7, Road 7');
    await page.getByRole('button', { name: 'Create order' }).click();
    await page.waitForURL(/\/orders\/EK-\w+$/);
    number = page.url().split('/').pop();

    // The customer finds it with the order number and their phone.
    shopper = await browser.newPage();
    shopper.on('dialog', (dialog) => dialog.accept());
    await openTracking();
    expect(await stockOf('KDZ-N0324')).toBe(before - 1);

    await shopper.setViewportSize({ width: 390, height: 844 });
    await shopper.getByRole('button', { name: 'অর্ডার বাতিল করুন' }).click();
    await shopper.selectOption('#rq-reason', 'Ordered by mistake');
    expect(await shopper.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1);
    await shopper.getByRole('button', { name: 'হ্যাঁ, আমার অর্ডার বাতিল করুন' }).click();
    await expect(shopper.getByText('আপনার অর্ডার বাতিল হয়েছে।')).toBeVisible();
    await expect(shopper.locator('p[role=status]').filter({ hasText: /^বাতিল/ })).toBeVisible(); // the order above follows
    expect(await stockOf('KDZ-N0324')).toBe(before);

    // Changed their mind: the same items are in the cart again, and nothing is ordered yet.
    await shopper.getByRole('button', { name: 'আবার অর্ডার করুন' }).click();
    await shopper.waitForURL('**/cart');
    await expect(shopper.getByText('Tea Party Play Set').first()).toBeVisible();
    expect(await stockOf('KDZ-N0324')).toBe(before);
});

test('a customer asks to return an item, staff accept it and take it back', async () => {
    returnsWereOff = !(await switchReturns(true));
    const before = await stockOf('KDZ-N0324');

    // The same order again (the shop allows few orders an hour from one connection): it was delivered after all.
    await page.goto(`${ADMIN}/orders/${number}`);
    await page.getByText('Wrong status? Correct it').first().click();
    await page.selectOption('#correctTo', 'delivered');
    await page.locator('details').filter({ has: page.locator('#correctTo') }).getByRole('button', { name: 'Save' }).click();
    await expect(page.getByRole('button', { name: 'Record items that came back' })).toBeVisible();
    expect(await stockOf('KDZ-N0324')).toBe(before - 1);

    await openTracking();
    await shopper.getByRole('button', { name: 'পণ্য ফেরত দিন' }).click();
    await shopper.selectOption('#rq-reason', 'Damaged or broken');
    await shopper.fill('#rq-details', 'The bag is torn');
    await shopper.getByRole('button', { name: 'অনুরোধ পাঠান' }).click();
    await expect(shopper.getByRole('button', { name: 'তুলে নিন' })).toBeVisible();

    await page.goto(`${ADMIN}/customer-requests`);
    await page.getByRole('row').filter({ hasText: number }).getByRole('link').click();
    await page.getByLabel(/^Answer to the customer/).fill('Send it to our shop');
    await page.getByRole('button', { name: 'Accept' }).click();
    await page.getByRole('button', { name: 'The goods arrived' }).click();
    await expect(page.getByLabel('Good units of Tea Party Play Set')).toHaveValue('1');
    await page.getByRole('form', { name: 'Items that came back' }).getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Everything of this order came back.')).toBeVisible();
    expect(await stockOf('KDZ-N0324')).toBe(before);

    await openTracking();
    await expect(shopper.getByText('Send it to our shop')).toBeVisible();
});

test('gift wrap is added to the total at checkout, and the slip has no prices', async ({ browser }) => {
    const setting = async (on) => {
        await page.goto(`${ADMIN}/settings/delivery`);
        const box = page.getByLabel('Offer gift wrap');
        if ((await box.isChecked()) !== on) await box.locator('xpath=..').click();
        if (on) await page.getByLabel('Gift wrap price (৳)').fill('50');
        await page.getByRole('button', { name: 'Save changes' }).click();
        await expect(page.getByText('Delivery & checkout settings saved.')).toBeVisible();
    };
    await setting(true);
    try {
        // The shopper sees the price before ordering (no order here: only a few an hour are allowed).
        const buyer = await browser.newPage({ viewport: { width: 390, height: 844 } });
        await buyer.goto('/products/tea-party-play-set');
        await buyer.locator('#purchase').getByRole('button', { name: 'এখনই কিনুন' }).click();
        await buyer.waitForURL('**/checkout');
        const total = async () => Number((await buyer.locator('section dl > div').last().locator('dd').innerText()).replace(/[^\d.]/g, ''));
        const before = await total();
        await buyer.getByLabel('এটি উপহার, র‍্যাপ করে দিন').check();
        await expect(buyer.locator('#giftMessage')).toBeVisible();
        expect(await total()).toBe(before + 50);
        expect(await buyer.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1);
        await buyer.close();

        await page.goto(`${ADMIN}/orders/create`);
        await pick('KDZ-N0324');
        await page.getByLabel('Phone number').fill('019' + String(Date.now()).slice(-7) + '6');
        await page.getByLabel('Full name').fill('Gift Receiver');
        await page.getByLabel('District').selectOption({ label: 'Dhaka' });
        await page.getByLabel('Address', { exact: true }).fill('House 7, Road 7');
        await page.getByLabel(/^Gift wrap/).check();
        await page.getByLabel('Gift message').fill('Happy birthday!');
        await page.getByRole('button', { name: 'Create order' }).click();
        await page.waitForURL(/\/orders\/EK-\w+$/);
        const slip = await page.getByRole('link', { name: 'Print gift slip' }).getAttribute('href');
        await page.goto(slip);
        await expect(page.locator('#pd-sheets')).toContainText('Happy birthday!');
        await expect(page.locator('#pd-sheets')).not.toContainText('৳');
    } finally {
        await setting(false);
    }
});

test('a serial number saved on an order is found in the warranty check', async () => {
    const product = async (months, serials) => {
        await page.goto(`${ADMIN}/products?search=KDZ-N0324`);
        await page.locator('a[href*="/products/"][href$="/edit"]').first().click();
        await page.locator('#warrantyMonths').fill(months);
        await page.getByLabel(/^Has serial numbers/).setChecked(serials);
        await page.getByRole('button', { name: 'Save changes' }).first().click();
        await expect(page.getByText(/^Product (saved|updated)/i).first()).toBeVisible();
    };
    const serial = 'SN' + Date.now();
    await product('12', true);
    try {
        await page.goto(`${ADMIN}/orders/create`);
        await pick('KDZ-N0324');
        await page.getByLabel('Phone number').fill('019' + String(Date.now()).slice(-7) + '7');
        await page.getByLabel('Full name').fill('Warranty Buyer');
        await page.getByLabel('District').selectOption({ label: 'Dhaka' });
        await page.getByLabel('Address', { exact: true }).fill('House 8, Road 8');
        await page.getByRole('button', { name: 'Create order' }).click();
        await page.waitForURL(/\/orders\/EK-\w+$/);
        await page.getByLabel(/^Serial numbers of/).fill(serial);
        await page.getByRole('button', { name: 'Save serial numbers' }).click();
        await expect(page.getByText('Serial numbers saved.')).toBeVisible();

        await page.goto(`${ADMIN}/warranty`);
        await page.locator('#warranty-search').fill(serial.toLowerCase());
        await expect(page.getByRole('row').filter({ hasText: serial })).toContainText('Starts when delivered');
    } finally {
        await product('', false);
    }
});

test('add-ons with a price change the price on a phone and reach the cart', async ({ browser }) => {
    await page.goto(`${ADMIN}/settings/order-questions`);
    const questions = page.getByRole('row').filter({ hasText: 'Test extras' });
    await page.getByRole('button', { name: 'Add question' }).click();
    await page.getByLabel('Question', { exact: true }).fill('Test extras');
    await page.getByLabel('Where is it asked?').selectOption('product');
    await page.getByLabel('How is it answered?').selectOption('multi');
    await page.getByLabel(/^Choices, one on each line/).fill('Extra cups = 40\nTray = 25\nNo box');
    await page.getByLabel('Which products?').selectOption('some');
    await page.getByLabel('Single products').fill('Tea Party');
    await page.getByRole('button', { name: '+ Tea Party Play Set' }).click();
    await page.getByRole('button', { name: 'Save changes' }).click();
    await expect(questions).toBeVisible();
    try {
        const buyer = await browser.newPage({ viewport: { width: 390, height: 844 } });
        await buyer.goto('/products/tea-party-play-set');
        const price = async () => poisha(await buyer.locator('#purchase span').first().innerText());
        const before = await price();
        await buyer.getByLabel('Extra cups (+৳40)').check();
        await buyer.getByLabel('Tray (+৳25)').check();
        await expect.poll(price).toBe(before + 6500);
        expect(await buyer.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1);
        await buyer.locator('#purchase').getByRole('button', { name: 'এখনই কিনুন' }).click();
        await buyer.waitForURL('**/checkout');
        await expect(buyer.getByText('Extra cups (+৳40), Tray (+৳25)').first()).toBeVisible();
        await buyer.close();
    } finally {
        await page.goto(`${ADMIN}/settings/order-questions`);
        await questions.getByRole('button', { name: /^Edit/ }).click();
        await page.getByRole('button', { name: 'Delete' }).click();
        await expect(questions).toHaveCount(0);
    }
});

/** Turns parts of the shop on or off in Settings → Shop setup; answers which were on. */
async function switchModules(names, on) {
    await page.goto(`${ADMIN}/settings/shop-setup`);
    const were = [];
    let changed = false;
    for (const name of names) {
        const box = page.getByLabel(name, { exact: true });
        if (await box.isChecked()) were.push(name);
        if ((await box.isChecked()) !== on) {
            await box.locator('xpath=..').click();
            changed = true;
        }
    }
    if (changed) {
        await page.getByRole('button', { name: 'Save changes' }).click();
        await expect(page.getByText('Settings saved.').first()).toBeVisible();
    }
    return were;
}

test('a guest scans a table code, and an order is collected and paid in the shop', async ({ browser }) => {
    const parts = ['Collect from the shop', 'Restaurant', 'Delivery and pickup times'];
    const were = await switchModules(parts, true);
    const table = 'T' + String(Date.now()).slice(-6);
    try {
        await page.goto(`${ADMIN}/tables`);
        await page.getByLabel('Table number or name').fill(table);
        await page.getByRole('button', { name: 'Add table' }).click();
        const row = page.getByRole('row').filter({ hasText: table });
        await expect(row).toBeVisible();
        const code = await row.getByRole('link', { name: 'Try it' }).getAttribute('href');

        const guest = await browser.newPage({ viewport: { width: 390, height: 844 } });
        await guest.goto(new URL(code).pathname);
        await expect(guest.locator('[data-table-bar]')).toContainText(table);
        await guest.goto('/products/tea-party-play-set');
        await guest.locator('#purchase').getByRole('button', { name: 'এখনই কিনুন' }).click();
        await guest.waitForURL('**/checkout');
        await expect(guest.locator('#address')).toHaveCount(0); // at a table: no address asked
        await guest.getByText('ডেলিভারি', { exact: true }).first().click();
        await expect(guest.locator('#address')).toBeVisible();
        await guest.getByText('দোকান থেকে নেব', { exact: true }).first().click();
        await expect(guest.locator('#address')).toHaveCount(0);
        expect(await guest.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1);
        await guest.close();
        await row.getByRole('switch').click();

        await page.goto(`${ADMIN}/orders/create`);
        await pick('KDZ-N0324');
        await page.getByLabel('Phone number').fill('019' + String(Date.now()).slice(-7) + '8');
        await page.getByLabel('Full name').fill('Pickup Buyer');
        await page.getByLabel('How does the customer get it?').selectOption('pickup');
        await expect(page.getByLabel('District')).toHaveCount(0);
        await page.getByLabel('Mark as confirmed').check();
        await page.getByRole('button', { name: 'Create order' }).click();
        await page.waitForURL(/\/orders\/EK-\w+$/);
        await page.getByRole('button', { name: /^Take ৳.* and hand over$/ }).click();
        await expect(page.getByText('Order handed over.')).toBeVisible();
        await expect(page.getByText('The customer has it.')).toBeVisible();
    } finally {
        await switchModules(parts.filter((p) => !were.includes(p)), false);
    }
});

test('an order goes from the kitchen to a delivery person, and the cash comes back to the shop', async () => {
    const parts = ['Restaurant', 'Own delivery staff'];
    const were = await switchModules(parts, true);
    try {
        await page.goto(`${ADMIN}/orders/create`);
        await pick('KDZ-N0324');
        await page.getByLabel('Phone number').fill('019' + String(Date.now()).slice(-7) + '7');
        await page.getByLabel('Full name').fill('Rider Buyer');
        await page.getByLabel('Address').fill('House 7, Road 2');
        await page.getByLabel('District').selectOption({ label: 'Dhaka' });
        await page.getByLabel('Mark as confirmed').check();
        await page.getByRole('button', { name: 'Create order' }).click();
        await page.waitForURL(/\/orders\/EK-\w+$/);
        const order = page.url().split('/').pop();

        await page.goto(`${ADMIN}/kitchen`);
        await page.locator('[data-kitchen=cooking] article').filter({ hasText: order }).getByRole('button', { name: 'Ready' }).click();
        await expect(page.locator('[data-kitchen=ready] article').filter({ hasText: order })).toContainText('No delivery person chosen yet');

        await page.goto(`${ADMIN}/delivery-staff`);
        const me = page.getByRole('region', { name: 'Demo Super Admin' });
        const held = async () => poisha(await me.locator('b').first().innerText());
        const before = await held();
        await page.getByLabel(`Who brings ${order}`).selectOption({ label: 'Demo Super Admin' });
        await expect(me).toContainText(order);

        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto(`${ADMIN}/my-deliveries`);
        const job = page.locator(`[data-delivery=${order}]`);
        expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1);
        await job.getByRole('button', { name: 'Picked up' }).click();
        const done = job.getByRole('button', { name: /^Delivered, took/ });
        const due = poisha((await done.innerText()).split('took')[1]);
        await done.click();
        await expect(job).toHaveCount(0);
        await page.setViewportSize({ width: 1280, height: 720 });

        await page.goto(`${ADMIN}/delivery-staff`);
        expect(await held()).toBe(before + due);
        await me.getByRole('textbox').fill(String((before + due) / 100));
        await me.getByRole('button', { name: 'Cash received' }).click();
        await expect(me.getByRole('button', { name: 'Cash received' })).toHaveCount(0);
        expect(await held()).toBe(0);
    } finally {
        await page.setViewportSize({ width: 1280, height: 720 });
        await switchModules(parts.filter((p) => !were.includes(p)), false);
    }
});

test('goods moved to another branch are sold there, and the website stock stays as it was', async () => {
    const parts = ['Branches and warehouses'];
    const were = await switchModules(parts, true);
    if (!(await switchCounter(true))) counterWasOff = true;
    const name = `Branch ${String(Date.now()).slice(-6)}`;
    try {
        const before = await stockOf('KDZ-N0324');
        await page.goto(`${ADMIN}/branches`);
        await page.getByRole('button', { name: 'Add branch' }).click();
        await page.getByRole('dialog').getByLabel('Name').fill(name);
        await page.getByRole('button', { name: 'Save branch' }).click();
        await expect(page.getByRole('link', { name })).toBeVisible();

        await page.getByRole('link', { name: 'Move goods' }).click();
        await page.waitForURL(/transfer/);
        await page.locator('#bt-to').selectOption({ label: name });
        await pick('KDZ-N0324');
        await page.getByLabel(/^How many of/).fill('2');
        await page.getByRole('button', { name: 'Move goods' }).click();
        await expect(page.getByText(/Goods moved: TR-/)).toBeVisible();
        expect(await stockOf('KDZ-N0324')).toBe(before - 2);

        await page.goto(`${ADMIN}/counter`);
        await page.fill('#cs-opening', '0');
        await page.locator('#cs-branch').selectOption({ label: name });
        await page.getByRole('button', { name: 'Open drawer' }).click();
        await expect(page.getByText(`You sell the stock of ${name}.`)).toBeVisible();
        await pick('KDZ-N0324');
        const opens = page.waitForEvent('popup');
        await page.getByRole('button', { name: /^Complete sale/ }).click();
        const receipt = await opens;
        await expect(receipt.locator('h1')).toContainText(name);
        await receipt.close();
        expect(await stockOf('KDZ-N0324')).toBe(before - 2);

        await page.goto(`${ADMIN}/counter`);
        const cash = (await page.getByText(/^Drawer open since/).innerText()).split('cash')[1].replace(/[^\d.]/g, '');
        await page.getByRole('button', { name: 'Close drawer' }).click();
        await page.fill('#cs-counted', cash);
        await page.getByRole('dialog').getByRole('button', { name: 'Close drawer' }).click();
        await expect(page.locator('#cs-opening')).toBeVisible();

        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto(`${ADMIN}/branches`);
        expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1);
        await page.getByRole('link', { name }).click();
        await expect(page.getByRole('row').filter({ hasText: 'KDZ-N0324' })).toContainText('1');
    } finally {
        await page.setViewportSize({ width: 1280, height: 720 });
        await switchModules(parts.filter((p) => !were.includes(p)), false);
    }
});

test('a reseller gets the wholesale price, buys on account and pays later', async () => {
    const parts = ['Wholesale prices', 'Buying on account'];
    const were = await switchModules(parts, true);
    const buyer = '018' + String(Date.now()).slice(-7) + '3';
    const order = async (account) => {
        await page.goto(`${ADMIN}/orders/create`);
        await pick('KDZ-N0324');
        await page.getByLabel('Phone number').fill(buyer);
        await page.getByLabel('Full name').fill('Reseller Buyer');
        await page.getByLabel('Address').fill('House 8, Road 3');
        await page.getByLabel('District').selectOption({ label: 'Dhaka' });
        if (account) {
            await expect(page.locator('#paymentMethod option[value=account]')).toHaveCount(1);
            await page.locator('#paymentMethod').selectOption('account');
        }
        await page.getByRole('button', { name: 'Create order' }).click();
        await page.waitForURL(/\/orders\/EK-\w+$/);
    };
    try {
        await order(false); // makes the customer

        await page.goto(`${ADMIN}/wholesale`);
        await page.fill('#wg-name', `Resellers ${buyer.slice(-6)}`);
        await page.fill('#wg-percent', '10');
        await page.getByRole('button', { name: 'Add group' }).click();
        await page.waitForURL(/\/wholesale\/\d+$/);
        await pick('KDZ-N0324');
        await page.fill('#wg-price', '100');
        await page.getByRole('button', { name: 'Save price' }).click();
        await expect(page.getByRole('row').filter({ hasText: 'Tea Party Play Set' })).toContainText('100');
        await page.fill('#wg-phone', buyer);
        await page.getByRole('button', { name: 'Add customer' }).click();
        await expect(page.getByRole('row').filter({ hasText: 'Reseller Buyer' })).toBeVisible();

        await page.goto(`${ADMIN}/money-owed`);
        await page.fill('#cr-phone', buyer);
        await page.getByRole('button', { name: 'Find customer' }).click();
        await page.waitForURL(/\/money-owed\/\d+$/);
        const account = page.url();
        await page.fill('#cr-limit', '5000');
        await page.getByRole('button', { name: 'Save limit' }).click();
        await expect(page.getByText('Limit saved.').first()).toBeVisible();

        await order(true);
        await expect(page.getByText(/On account, owes/).first()).toBeVisible();
        await page.goto(account);
        const owes = async () => poisha(await page.locator('[data-owed]').innerText());
        const before = await owes();
        expect(before).toBeGreaterThanOrEqual(10000);
        await page.fill('#cr-amount', '60');
        await page.getByRole('button', { name: 'Save payment' }).click();
        await expect.poll(owes).toBe(before - 6000);

        await page.setViewportSize({ width: 390, height: 844 });
        for (const path of ['/wholesale', '/money-owed', account.split(ADMIN)[1]]) {
            await page.goto(`${ADMIN}${path}`);
            expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1);
        }
    } finally {
        await page.setViewportSize({ width: 1280, height: 720 });
        await switchModules(parts.filter((p) => !were.includes(p)), false);
    }
});

test('an e-book is uploaded, paid for and downloaded; a haircut is booked', async ({ browser }) => {
    const parts = ['Products sent online', 'Bookings', 'Expiry dates'];
    const were = await switchModules(parts, true);
    const kind = async (sku) => {
        await page.goto(`${ADMIN}/products?search=${sku}`);
        await page.locator('a[href*="/products/"][href$="/edit"]').first().click();
        await page.getByRole('link', { name: 'How it is sold' }).click();
        await page.waitForURL(/\/kind$/);
    };
    const save = async () => {
        await page.getByRole('button', { name: 'Save', exact: true }).click();
        await expect(page.getByText('Saved.', { exact: true }).first()).toBeVisible();
    };
    // After many orders from one connection the fraud check asks for an SMS code, which demo mode shows.
    const order = async (url) => {
        await shop.getByRole('button', { name: /অর্ডার নিশ্চিত করুন/ }).click();
        const code = shop.locator('text=Your code is').locator('strong');
        await Promise.race([shop.waitForURL(url), code.waitFor()]);
        if (await code.isVisible()) {
            await shop.fill('#otpCode', (await code.innerText()).trim());
            await shop.getByRole('button', { name: 'যাচাই করে অর্ডার করুন' }).click();
            await shop.waitForURL(url);
        }
    };
    const visitor = await browser.newContext();
    const shop = await visitor.newPage();
    try {
        await kind('KDZ-N0324');
        await page.locator('#pk-kind').selectOption('online');
        await save();
        await page.locator('#pk-file').setInputFiles({ name: 'Paper crafts.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4 crafts') });
        await expect(page.getByText('Paper crafts.pdf')).toBeVisible();
        const slug = page.url().match(/products\/([^/]+)\/kind/)[1];

        await shop.goto(`/products/${slug}`);
        await shop.locator('[wire\\:click="buyNow"]').first().click();
        await shop.waitForURL('**/checkout');
        await expect(shop.locator('#address')).toHaveCount(0);
        await shop.locator('#name').fill('Ebook Buyer');
        await shop.locator('#phone').fill('01712' + String(Date.now()).slice(-6));
        await shop.locator('#phone').blur();
        await order(/\/pay\//);
        await shop.locator('button[value="pay"]').click();
        await shop.waitForURL('**/thank-you**');
        const [download] = await Promise.all([shop.waitForEvent('download'), shop.locator('[data-online-goods] a').first().click()]);
        expect(download.suggestedFilename()).toBe('Paper crafts.pdf');

        await kind('KDZ-N0324');
        await page.locator('#pk-kind').selectOption('booking');
        await save();
        await page.fill('#pk-from', '10:00');
        await page.fill('#pk-until', '13:00');
        await page.getByRole('button', { name: 'Add times' }).click();
        await expect(page.getByText('3 times added.').first()).toBeVisible();

        await shop.goto(`/products/${slug}`);
        const time = shop.locator('#pq-time option:not([disabled])').nth(4);
        await shop.locator('#pq-time').selectOption(await time.getAttribute('value'));
        await shop.locator('[wire\\:click="buyNow"]').first().click();
        await shop.waitForURL('**/checkout');
        await shop.locator('#name').fill('Haircut Guest');
        await shop.locator('#phone').fill('01713' + String(Date.now()).slice(-6));
        await shop.locator('#phone').blur();
        await order('**/thank-you**');
        await page.goto(`${ADMIN}/bookings`);
        await expect(page.getByRole('row').filter({ hasText: 'Haircut Guest' })).toBeVisible();

        await page.setViewportSize({ width: 390, height: 844 });
        for (const path of ['/bookings', `/products/${slug}/kind`, '/expiry']) {
            await page.goto(`${ADMIN}${path}`);
            expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1);
        }
    } finally {
        await visitor.close();
        await page.setViewportSize({ width: 1280, height: 720 });
        await kind('KDZ-N0324');
        await page.locator('#pk-kind').selectOption('goods');
        await save();
        await switchModules(parts.filter((p) => !were.includes(p)), false);
    }
});
