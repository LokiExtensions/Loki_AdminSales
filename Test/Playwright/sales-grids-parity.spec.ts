import {expect, test} from '@playwright/test';
import {readFileSync} from 'node:fs';
import {adminLogin, gotoMenuLink, sql} from './helpers/admin';
import {
    coreRowIds,
    coreTotal,
    createMarker,
    lokiGrid,
    lokiRowIds,
    lokiSearch,
    lokiSort,
    lokiTotal,
    lokiUpdate,
    resetBookmarks,
    waitForLokiGrid,
} from './helpers/grid';

const ORDERS = 'sales_order_grid';

test.describe.configure({mode: 'serial'});

function seedOrderGridRows(marker: string): string[] {
    const ids: string[] = [];
    const statuses = ['pending', 'processing', 'pending'];
    statuses.forEach((status, index) => {
        const id = String(900000 + Math.floor(Math.random() * 90000) * 10 + index);
        sql(`INSERT INTO sales_order_grid (entity_id, status, store_id, store_name, increment_id, base_grand_total, grand_total, billing_name, shipping_name, customer_email, customer_name, created_at, updated_at, base_currency_code, order_currency_code)
             VALUES (${id}, '${status}', 1, 'Main Website', '${marker}${index}', ${10 + index}, ${10 + index}, '${marker} Buyer${index}', '${marker} Buyer${index}', '${marker}${index}@example.com', '${marker} Buyer${index}', NOW(), NOW(), 'EUR', 'EUR')`);
        ids.push(id);
    });
    return ids;
}

test.describe('Loki sales grids have parity with the core sales grids', () => {
    let marker = '';
    let ids: string[] = [];

    test.beforeEach(async ({page}) => {
        marker = createMarker();
        for (const namespace of [ORDERS, 'sales_order_invoice_grid', 'sales_order_shipment_grid', 'sales_order_creditmemo_grid']) {
            resetBookmarks(namespace);
        }
        ids = seedOrderGridRows(marker);
        await adminLogin(page);
    });

    test.afterEach(() => {
        sql(`DELETE FROM sales_order_grid WHERE increment_id LIKE '${marker}%'`);
        resetBookmarks(ORDERS);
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
        expect(coreTexts).toEqual([`${marker}0`, `${marker}1`, `${marker}2`]);
        expect(await coreTotal(page, ORDERS)).toBe(await lokiTotalFromIds(lokiIds));
    });

    test('an order status filter shows the same rows as the core grid', async ({page}) => {
        await gotoMenuLink(page, 'loki_sales/order/index/');
        await waitForLokiGrid(page);
        await lokiSearch(page, marker);
        await lokiGrid(page).getByRole('button', {name: 'Filters'}).click();
        await lokiGrid(page).locator('select[data-name="status"]').selectOption('processing');
        await lokiUpdate(page, () => lokiGrid(page).locator('[data-action="grid-filter-apply"]').click());
        expect(await lokiRowIds(page)).toEqual([ids[1]]);

        await gotoMenuLink(page, 'sales/order/');
        expect(await coreRowIds(page, ORDERS)).toEqual([`${marker}1`]);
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
        for (let index = 0; index < 3; index++) {
            expect(content).toContain(`${marker}${index}`);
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

async function lokiTotalFromIds(ids: string[]): Promise<number> {
    return ids.length;
}
