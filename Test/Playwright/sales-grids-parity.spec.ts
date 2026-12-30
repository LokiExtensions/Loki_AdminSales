import {expect, test} from '@playwright/test';
import {readFileSync} from 'node:fs';
import {adminLogin, gotoMenuLink} from './helpers/admin';
import {fixtureCommand, fixtureRun, optedIn, SalesFixture} from './helpers/fixture';
import {assertDisposableEnvironment} from './helpers/safety.mjs';
import {
    coreRowIds,
    coreTotal,
    lokiGrid,
    lokiRowIds,
    lokiSearch,
    lokiSort,
    lokiTotal,
    lokiUpdate,
    waitForLokiGrid,
} from './helpers/grid';

const ORDERS = 'sales_order_grid';

test.skip(!optedIn, 'Requires an explicitly opted-in disposable installation');
test.describe.configure({timeout: 300_000});

test.describe('Loki sales grids have parity with the core sales grids', () => {
    let marker = '';
    let ids: string[] = [];
    let fixture: SalesFixture | undefined;

    test.beforeEach(async ({page, baseURL}) => {
        fixture = undefined;
        assertDisposableEnvironment(process.env, baseURL);
        fixture = fixtureCommand('seed', fixtureRun(), 'all');
        marker = `LAS-${fixture!.run}-`;
        ids = fixture!.orders.map(order => String(order.id));
        await adminLogin(page, fixture!.admin.username);
    });

    test.afterEach(() => {
        if (fixture) {
            fixtureCommand('cleanup', fixture.run);
            fixture = undefined;
        }
    });

    test('an order search shows the same rows as the core grid', async ({page}) => {
        await gotoMenuLink(page, 'loki_sales/order/index/');
        await waitForLokiGrid(page);
        await lokiSearch(page, marker);
        await lokiSort(page, 'increment_id', 'ASC');
        const lokiIds = await lokiRowIds(page);
        expect(lokiIds).toEqual(ids);

        await gotoMenuLink(page, 'sales/order/');
        const coreTexts = await coreRowIds(page, ORDERS);
        expect(coreTexts).toEqual(fixture!.orders.map(order => order.increment_id));
        expect(await coreTotal(page, ORDERS)).toBe(lokiIds.length);
    });

    test('an order status filter shows the same rows as the core grid', async ({page}) => {
        await gotoMenuLink(page, 'loki_sales/order/index/');
        await waitForLokiGrid(page);
        await lokiSearch(page, marker);
        await lokiGrid(page).locator('.data-grid-filters-action-wrap > button').click();
        await lokiGrid(page).locator('#gridfilters-status').selectOption('processing');
        await lokiUpdate(page, () => lokiGrid(page).locator('[data-action="grid-filter-apply"]').click());
        const processing = fixture!.orders.filter(order => order.status === 'processing');
        expect(processing.length).toBeGreaterThan(0);
        expect(await lokiRowIds(page)).toEqual(processing.map(order => String(order.id)));

        await gotoMenuLink(page, 'sales/order/');
        expect(await coreRowIds(page, ORDERS)).toEqual(processing.map(order => order.increment_id));
    });

    test('the order mass actions and export of the core grid are available', async ({page}) => {
        await gotoMenuLink(page, 'loki_sales/order/index/');
        await waitForLokiGrid(page);
        const massActions = await lokiGrid(page).locator('[data-role="mass-actions"] > li').allInnerTexts();
        for (const label of ['Cancel', 'Hold', 'Unhold', 'Print Invoices', 'Print Packing Slips', 'Print Credit Memos', 'Print All']) {
            expect(massActions.map(text => text.trim())).toContain(label);
        }

        await lokiSearch(page, marker);
        await lokiGrid(page).locator('[data-role="export-toggle"]').click();
        const downloadPromise = page.waitForEvent('download');
        await lokiGrid(page).locator('[data-export="csv"]').click();
        const content = readFileSync(await (await downloadPromise).path(), 'utf8');
        for (const order of fixture!.orders) {
            expect(content).toContain(order.increment_id);
        }
    });

    for (const [menu, namespace, core] of [
        ['loki_sales/invoice/index/', 'sales_order_invoice_grid', 'sales/invoice/'],
        ['loki_sales/shipment/index/', 'sales_order_shipment_grid', 'sales/shipment/'],
        ['loki_sales/creditmemo/index/', 'sales_order_creditmemo_grid', 'sales/creditmemo/'],
    ]) {
        test(`the ${namespace} grid shows the same total as the core grid`, async ({page}) => {
            await gotoMenuLink(page, menu);
            await waitForLokiGrid(page);
            const total = await lokiTotal(page);
            await expect(lokiGrid(page).getByRole('button', {name: 'Actions'})).toBeVisible();

            await gotoMenuLink(page, core);
            expect(await coreTotal(page, namespace)).toBe(total);
        });
    }
});
