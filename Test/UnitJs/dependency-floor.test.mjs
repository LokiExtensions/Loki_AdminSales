import {readFileSync} from 'node:fs';
import assert from 'node:assert/strict';
import test from 'node:test';

test('requires the UI bridge with POST bookmark persistence and filtered export fixes', () => {
    const composer = JSON.parse(readFileSync(new URL('../../composer.json', import.meta.url), 'utf8'));
    assert.equal(composer.require['loki/magento2-admin-components'], '^1.4');
});
