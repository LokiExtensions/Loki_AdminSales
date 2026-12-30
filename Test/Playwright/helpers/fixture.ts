import {randomBytes} from 'node:crypto';
import {magento} from './admin';

export type SalesRecord = {
    id: number;
    increment_id: string;
    order_id: number;
    order_increment_id: string;
    status: string;
    created_at: string;
    grand_total: number;
    store_id: number;
    currency: string;
    fixture_index: number;
};

export type SalesFixture = {
    run: string;
    namespace: string;
    admin: {id: number; username: string; email: string; role_id: number; role_name: string};
    orders: SalesRecord[];
    invoices: SalesRecord[];
    shipments: SalesRecord[];
    creditmemos: SalesRecord[];
};

export function fixtureRun(): string {
    return randomBytes(6).toString('hex');
}

export function fixtureCommand(command: 'seed' | 'cleanup' | 'inspect' | 'restrict', run: string, argument?: string): any {
    const args = ['php', 'vendor/loki/magento2-admin-sales/Test/Fixture/cli.php', command, run];
    if (argument) {
        args.push(argument);
    }
    const output = magento(...args);
    return JSON.parse(output.slice(output.lastIndexOf('\n') + 1));
}

export const optedIn = process.env.LOKI_ADMIN_SALES_DISPOSABLE === '1';
