import {expect, Page, test} from '@playwright/test';
import {readFileSync} from 'node:fs';
import {adminLogin, gotoMenuLink} from './helpers/admin';
import {parseCsv} from './helpers/csv.mjs';
import {fixtureCommand, fixtureRun, optedIn, SalesFixture, SalesRecord} from './helpers/fixture';
import {lokiGrid, lokiRowIds, lokiSearch, lokiSort, lokiUpdate, waitForLokiGrid} from './helpers/grid';
import {assertDisposableEnvironment} from './helpers/safety.mjs';

test.skip(!optedIn, 'Requires an explicitly opted-in disposable installation');
test.describe.configure({timeout: 300_000});

let fixture: SalesFixture;
let seeded: string[] = [];

function seed(namespace = 'all'): SalesFixture {
    const run = fixtureRun();
    seeded.push(run);
    return fixtureCommand('seed', run, namespace);
}

const ids = (records: SalesRecord[]) => records.map(record => String(record.id));
const marker = () => `LAS-${fixture.run}-`;

test.beforeEach(async ({page, baseURL}) => {
    assertDisposableEnvironment(process.env, baseURL);
    seeded = [];
    fixture = seed();
    await adminLogin(page, fixture.admin.username);
});

test.afterEach(() => {
    seeded.forEach(run => fixtureCommand('cleanup', run));
});

async function openOrders(page: Page): Promise<void> {
    await gotoMenuLink(page, 'loki_sales/order/index/');
    await waitForLokiGrid(page);
    if (await lokiGrid(page).locator('#grid-search').inputValue() !== marker()) {
        await lokiSearch(page, marker());
    }
    await lokiSort(page, 'increment_id', 'ASC');
}

async function applyFilters(page: Page, fill: () => Promise<unknown>): Promise<void> {
    await lokiGrid(page).locator('.data-grid-filters-action-wrap > button').click();
    await fill();
    await lokiUpdate(page, () => lokiGrid(page).locator('[data-action="grid-filter-apply"]').click());
}

async function removeFilter(page: Page, field: string): Promise<void> {
    await lokiUpdate(page, () => lokiGrid(page).locator(`[data-role="filter-list"] button[data-field="${field}"]`).click());
}

function states(): Record<string, string> {
    const snapshot: SalesFixture = fixtureCommand('inspect', fixture.run);
    return Object.fromEntries(snapshot.orders.map(order => [String(order.id), order.status]));
}

async function selectRows(page: Page, rows: SalesRecord[]): Promise<void> {
    for (const row of rows) {
        await lokiGrid(page).locator(`input[data-row-id="${row.id}"]`).check({force: true});
    }
}

async function massAction(page: Page, label: string): Promise<void> {
    await lokiGrid(page).getByRole('button', {name: /Actions/}).first().click();
    await lokiGrid(page).locator('[data-role="mass-actions"]').getByText(label, {exact: true}).click();
}

test('status, store, amount and date filters return exact rows and can be removed', async ({page}) => {
    await openOrders(page);
    const all = fixture.orders;
    expect(await lokiRowIds(page)).toEqual(ids(all));

    await applyFilters(page, () => lokiGrid(page).locator('#gridfilters-status').selectOption('pending'));
    expect(await lokiRowIds(page)).toEqual(ids(all.filter(order => order.status === 'pending')));
    await removeFilter(page, 'status');
    expect(await lokiRowIds(page)).toEqual(ids(all));

    await applyFilters(page, () => lokiGrid(page).locator('#gridfilters-store-id').selectOption(String(all[1].store_id)));
    expect(await lokiRowIds(page)).toEqual(ids(all.filter(order => order.store_id === all[1].store_id)));
    await removeFilter(page, 'store_id');

    await applyFilters(page, async () => {
        await lokiGrid(page).locator('#gridfilters-base-grand-total').fill('80');
        await lokiGrid(page).locator('#gridfilters-base-grand-total-to').fill('147.5');
    });
    expect(await lokiRowIds(page)).toEqual(ids(all.slice(2, 6)));
    await removeFilter(page, 'base_grand_total');

    await applyFilters(page, async () => {
        await lokiGrid(page).locator('#gridfilters-created-at').fill('2026-01-03');
        await lokiGrid(page).locator('#gridfilters-created-at-to').fill('2026-01-05');
    });
    expect(await lokiRowIds(page)).toEqual(ids(all.slice(1, 4)));
    await removeFilter(page, 'created_at');
    expect(await lokiRowIds(page)).toEqual(ids(all));
});

test('sorting reverses rows and pagination covers every row once', async ({page}) => {
    await openOrders(page);
    await lokiSort(page, 'increment_id', 'DESC');
    expect(await lokiRowIds(page)).toEqual(ids(fixture.orders).reverse());
    await lokiSort(page, 'increment_id', 'ASC');

    await lokiGrid(page).locator('.selectmenu-toggle').click();
    await lokiUpdate(page, () => lokiGrid(page).locator('button[data-limit="5"]').click());
    expect(await lokiRowIds(page)).toEqual(ids(fixture.orders.slice(0, 5)));
    await lokiUpdate(page, () => lokiGrid(page).locator('button[title="Next Page"]').click());
    expect(await lokiRowIds(page)).toEqual(ids(fixture.orders.slice(5)));
    await lokiUpdate(page, () => lokiGrid(page).locator('button[title="Previous Page"]').click());
    expect(await lokiRowIds(page)).toEqual(ids(fixture.orders.slice(0, 5)));
});

test('a saved view survives reload and stays private to its administrator', async ({page, browser, baseURL}) => {
    await openOrders(page);
    const header = (target: Page) => lokiGrid(target).locator('th[data-column="base_grand_total"]');
    await expect(header(page)).toHaveCount(1);
    await lokiGrid(page).locator('.admin__data-grid-action-columns > button').click();
    await lokiUpdate(page, () => lokiGrid(page).locator('label[for="col-base_grand_total"]').click());
    await expect(header(page)).toHaveCount(0);

    await lokiGrid(page).locator('.admin__data-grid-action-bookmarks > button').first().click();
    await lokiGrid(page).getByText('Save View As...', {exact: true}).click();
    await lokiGrid(page).getByRole('textbox', {name: 'New View'}).fill('Fixture view');
    await lokiUpdate(page, () => lokiGrid(page).getByRole('textbox', {name: 'New View'}).press('Enter'));
    await page.reload();
    await waitForLokiGrid(page);
    await expect(header(page)).toHaveCount(0);
    await expect(lokiGrid(page).locator('.admin__data-grid-action-bookmarks > button').first()).toContainText('Fixture view');

    const other = seed('sales_order_creditmemo_grid');
    const context = await browser.newContext({ignoreHTTPSErrors: true, baseURL});
    const otherPage = await context.newPage();
    await adminLogin(otherPage, other.admin.username);
    await gotoMenuLink(otherPage, 'loki_sales/order/index/');
    await waitForLokiGrid(otherPage);
    await expect(header(otherPage)).toHaveCount(1);
    await expect(lokiGrid(otherPage).getByText('Fixture view')).toHaveCount(0);
    await context.close();
});

test('a row opens its core order and Create New Order is reachable', async ({page}) => {
    await openOrders(page);
    const order = fixture.orders[2];
    await lokiGrid(page).locator(`tr[data-item-id="${order.id}"]`).getByRole('link', {name: 'View'}).click();
    await expect(page).toHaveURL(new RegExp(`/sales/order/view/order_id/${order.id}/`));
    await expect(page.getByRole('heading', {name: `#${order.increment_id}`})).toBeVisible();

    await gotoMenuLink(page, 'loki_sales/order/index/');
    await waitForLokiGrid(page);
    await page.getByRole('button', {name: 'Create New Order'}).click();
    await expect(page).toHaveURL(/\/sales\/order_create\//);
});

test('mass cancel acts on the selection only, without a confirmation as in the core grid', async ({page}) => {
    await openOrders(page);
    const before = states();
    const [first] = fixture.orders;
    let dialogs = 0;
    page.on('dialog', dialog => {
        dialogs++;
        return dialog.accept();
    });

    await selectRows(page, [first]);
    await massAction(page, 'Cancel');
    await expect(page.getByText('We canceled 1 order(s).')).toBeVisible();
    expect(dialogs).toBe(0);
    expect(states()).toEqual({...before, [first.id]: 'canceled'});
});

test('a mass action without a selection alerts and posts nothing', async ({page}) => {
    await openOrders(page);
    const before = states();
    const messages: string[] = [];
    page.on('dialog', dialog => {
        messages.push(dialog.message());
        return dialog.accept();
    });
    await massAction(page, 'Hold');
    await expect.poll(() => messages).toEqual(['Please select some items first']);
    expect(states()).toEqual(before);
});

test('hold and unhold act only on eligible selected orders', async ({page}) => {
    await openOrders(page);
    const before = states();
    const [pending, , , closed] = fixture.orders;

    await selectRows(page, [pending, closed]);
    await massAction(page, 'Hold');
    await expect(page.getByText('You have put 1 order(s) on hold.')).toBeVisible();
    expect(states()).toEqual({...before, [pending.id]: 'holded'});

    await openOrders(page);
    await selectRows(page, [pending, closed]);
    await massAction(page, 'Unhold');
    await expect(page.getByText('1 order(s) have been released from on hold status.')).toBeVisible();
    expect(states()).toEqual(before);
});

test('select all on a filtered grid honours an exclusion', async ({page}) => {
    await openOrders(page);
    const before = states();
    await applyFilters(page, () => lokiGrid(page).locator('#gridfilters-base-grand-total-to').fill('57.5'));
    const [excluded, included] = fixture.orders;
    expect(await lokiRowIds(page)).toEqual(ids([excluded, included]));

    await lokiGrid(page).locator('label[for$="-multicheck"]').click();
    await lokiGrid(page).locator(`input[data-row-id="${excluded.id}"]`).uncheck({force: true});
    await massAction(page, 'Hold');
    await expect(page.getByText('You have put 1 order(s) on hold.')).toBeVisible();
    expect(states()).toEqual({...before, [included.id]: 'holded'});
});

test('CSV and Excel XML exports contain exactly the selected orders', async ({page}) => {
    await openOrders(page);
    const selected = [fixture.orders[1], fixture.orders[3]];
    await selectRows(page, selected);
    const download = async (type: string) => {
        await lokiGrid(page).locator('[data-role="export-toggle"]').click();
        const event = page.waitForEvent('download');
        await lokiGrid(page).locator(`[data-export="${type}"]`).click();
        return readFileSync(await (await event).path(), 'utf8');
    };

    const [header, ...rows] = parseCsv((await download('csv')).replace(/^\uFEFF/, ''));
    const column = header.indexOf('ID');
    expect(column).toBeGreaterThanOrEqual(0);
    expect(rows.map(row => row[column]).sort()).toEqual(selected.map(order => order.increment_id).sort());

    const xml = await download('xml');
    expect(xml).toContain('<?mso-application progid="Excel.Sheet"?>');
    const exported = [...new Set(xml.match(new RegExp(`${marker()}\\d`, 'g')))].sort();
    expect(exported).toEqual(selected.map(order => order.increment_id).sort());
});

test('invoice printing downloads a PDF', async ({page}) => {
    await openOrders(page);
    await selectRows(page, [fixture.orders[1]]);
    const event = page.waitForEvent('download');
    await massAction(page, 'Print Invoices');
    const file = readFileSync(await (await event).path());
    expect(file.subarray(0, 5).toString()).toBe('%PDF-');
});

for (const [route, namespace, key] of [
    ['loki_sales/invoice/index/', 'LokiSalesInvoiceGrid', 'invoices'],
    ['loki_sales/shipment/index/', 'LokiSalesShipmentGrid', 'shipments'],
    ['loki_sales/creditmemo/index/', 'LokiSalesCreditmemoGrid', 'creditmemos'],
] as const) {
    test(`the ${key} grid finds exactly the fixture documents and opens one`, async ({page}) => {
        await gotoMenuLink(page, route);
        await waitForLokiGrid(page);
        await lokiSearch(page, marker());
        const documents = fixture[key];
        expect((await lokiRowIds(page)).sort()).toEqual(ids(documents).sort());
        await expect(lokiGrid(page).locator(`#${namespace}-multicheck`)).toBeVisible();

        const [document] = documents;
        await lokiGrid(page).locator(`tr[data-item-id="${document.id}"]`).getByRole('link', {name: 'View'}).click();
        await expect(page).toHaveURL(new RegExp(`_id/${document.id}/`));
        await expect(page.locator('body')).toContainText(document.order_increment_id);
    });
}

test('an administrator without sales permissions is denied pages, exports and actions', async ({page}) => {
    await openOrders(page);
    const before = states();
    const gridUrl = page.url();
    const exportUrl = await lokiGrid(page).locator('[data-export="csv"]').getAttribute('data-url');
    const actionUrl = await lokiGrid(page).locator('[data-url*="sales/order/massCancel"]').first().getAttribute('data-url');
    const formKey = await page.evaluate(() => (window as unknown as {FORM_KEY: string}).FORM_KEY);
    const query = `namespace=sales_order_grid&filters%5Bplaceholder%5D=true&search=${marker()}`;
    const read = async (url: string) => (await page.request.get(url)).text();
    const csvUrl = `${exportUrl}${exportUrl!.includes('?') ? '&' : '?'}${query}`;

    expect(await read(gridUrl)).toContain('loki-grid');
    expect(await read(csvUrl)).toContain(fixture.orders[0].increment_id);

    fixtureCommand('restrict', fixture.run, 'Magento_Backend::admin,Magento_Backend::dashboard');
    for (const url of [gridUrl, csvUrl]) {
        const body = await read(url);
        expect(body).not.toContain(marker());
        expect(body).not.toContain('loki-grid');
    }
    await page.request.post(actionUrl!, {
        form: {form_key: formKey, namespace: 'sales_order_grid', 'selected[]': String(fixture.orders[0].id)},
    });
    expect(states()).toEqual(before);
});
