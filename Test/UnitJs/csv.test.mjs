import assert from 'node:assert/strict';
import test from 'node:test';
import {parseCsv} from '../Playwright/helpers/csv.mjs';

test('parses exact CSV records including quoted commas, quotes and line breaks', () => {
    assert.deepEqual(parseCsv('"ID","Name"\r\n"100","Buyer, ""One"""\r\n"101","Two\nLines"\r\n'), [
        ['ID', 'Name'], ['100', 'Buyer, "One"'], ['101', 'Two\nLines'],
    ]);
});

test('preserves empty cells and the last record without a line terminator', () => {
    assert.deepEqual(parseCsv('ID,Name,Email\n100,,buyer@example.invalid'), [
        ['ID', 'Name', 'Email'], ['100', '', 'buyer@example.invalid'],
    ]);
    assert.deepEqual(parseCsv('""'), [['']]);
    assert.deepEqual(parseCsv(''), []);
});

test('rejects unterminated quoted records instead of accepting a truncated download', () => {
    assert.throws(() => parseCsv('"ID","broken'), /quoted/);
});
