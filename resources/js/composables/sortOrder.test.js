import { expect, it } from 'vitest';
import { sortsDescending } from './sortOrder.js';

it.each([
    ['total', true, { key: 'total', align: 'right' }, false],
    ['total', false, { key: 'total', align: 'right' }, true],
    ['total', false, { key: 'p95', align: 'right' }, true],
    ['total', true, { key: 'route' }, false],
])('from %s, descending %s, orders %o descending: %s', (sort, descending, column, expected) => {
    expect(sortsDescending({ sort, descending }, column)).toBe(expected);
});
