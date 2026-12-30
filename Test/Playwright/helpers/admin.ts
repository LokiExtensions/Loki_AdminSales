import {expect, Page} from '@playwright/test';
import {execFileSync} from 'node:child_process';
import {assertDisposableEnvironment} from './safety.mjs';

export const adminPath = process.env.MAGENTO_BACKEND_FRONTNAME || process.env.ADMIN_PATH || 'admin';

export async function adminLogin(
    page: Page,
    username = process.env.MAGENTO_ADMIN_USER || process.env.ADMIN_USER || '',
    password = process.env.LOKI_ADMIN_SALES_ADMIN_PASSWORD || ''
): Promise<void> {
    if (!username || !password) {
        throw new Error('Dedicated fixture administrator credentials are required');
    }
    await page.goto(`/${adminPath}/`);
    await page.locator('input[name="login[username]"]').fill(username);
    await page.locator('input[name="login[password]"]').fill(password);
    await page.getByRole('button', {name: /sign in/i}).click();
    await expect(page.getByRole('heading', {name: 'Dashboard', exact: true})).toBeVisible({timeout: 60_000});
}

export function magento(...args: string[]): string {
    assertDisposableEnvironment(process.env, process.env.TEST_URL);
    const root = process.env.MAGENTO_ROOT!;
    const phpContainer = process.env.PHP_CONTAINER;
    const environment = [
        'MAGENTO_ROOT', 'LOKI_ADMIN_SALES_DISPOSABLE',
        'LOKI_ADMIN_SALES_DB_HOSTNAME', 'LOKI_ADMIN_SALES_DB_NAME', 'LOKI_ADMIN_SALES_ADMIN_PASSWORD',
    ].flatMap(name => ['-e', name]);
    return (phpContainer
        ? execFileSync('docker', ['exec', ...environment, '-w', root, phpContainer, ...args], {encoding: 'utf8'})
        : execFileSync(args[0], args.slice(1), {cwd: root, encoding: 'utf8'})
    ).trimEnd();
}

export async function gotoMenuLink(page: Page, routePart: string): Promise<void> {
    const href = await page.locator(`a[href*="/${routePart}"]`).first().getAttribute('href');
    expect(href).toBeTruthy();
    await page.goto(href!);
}
