import assert from 'node:assert/strict';
import test from 'node:test';
import {assertDisposableEnvironment, bookmarkDeleteQuery} from '../Playwright/helpers/safety.mjs';

const disposable = {
    LOKI_ADMIN_SALES_DISPOSABLE: '1',
    MAGENTO_ROOT: '/tmp/magento',
    LOKI_ADMIN_SALES_BASE_URL: 'https://sales-fixture.invalid/',
};

test('requires explicit disposable installation opt-in', () => {
    assert.throws(() => assertDisposableEnvironment({}, 'https://sales-fixture.invalid/'), /opt-in/);
});

test('rejects shared Magento roots even with opt-in', () => {
    for (const root of ['/var/www/html', '/data/html/shop/src', '/tmp/magento/../shared', undefined]) {
        assert.throws(() => assertDisposableEnvironment({...disposable, MAGENTO_ROOT: root}, disposable.LOKI_ADMIN_SALES_BASE_URL), /root/);
    }
});

test('rejects browser targets different from the opted-in environment', () => {
    assert.throws(() => assertDisposableEnvironment(disposable, 'https://shared.invalid/'), /URL/);
    assert.throws(() => assertDisposableEnvironment({...disposable, LOKI_ADMIN_SALES_BASE_URL: ''}, ''), /URL/);
});

test('accepts only the explicitly opted-in root and browser origin', () => {
    assert.doesNotThrow(() => assertDisposableEnvironment(disposable, disposable.LOKI_ADMIN_SALES_BASE_URL));
});

test('bookmark cleanup always includes an exact administrator predicate', () => {
    assert.equal(
        bookmarkDeleteQuery('sales_order_grid', 42),
        "DELETE FROM ui_bookmark WHERE namespace = 'sales_order_grid' AND user_id = 42"
    );
});

test('bookmark cleanup rejects invalid owners and non-sales namespaces', () => {
    for (const id of [0, -1, NaN, 1.5, '42', undefined]) {
        assert.throws(() => bookmarkDeleteQuery('sales_order_grid', id));
    }
    for (const namespace of ['', "sales_order_grid' OR 1=1 --", 'customer_listing']) {
        assert.throws(() => bookmarkDeleteQuery(namespace, 42));
    }
});
