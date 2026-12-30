import assert from 'node:assert/strict';
import test from 'node:test';
import {assertDisposableEnvironment} from '../Playwright/helpers/safety.mjs';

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
