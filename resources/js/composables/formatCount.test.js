import { expect, it } from 'vitest';
import { formatCount, formatHeadline, formatLength, formatNumberOf } from './formatCount.js';

it('formats a number in full', () => {
    expect(formatCount(0)).toBe('0');
    expect(formatCount(1_804_220)).toBe('1,804,220');
});

it.each([
    [0, '0'],
    [46_084, '46,084'],
    [999_999, '999,999'],
    [1_000_000, '1.00M'],
    [1_283_402, '1.28M'],
    [999_994_999, '999.99M'],
    [999_995_000, '1.00B'],
])('formats %i as the headline %s', (count, expected) => {
    expect(formatHeadline(count)).toBe(expected);
});

it('chooses the noun by the number', () => {
    expect(formatNumberOf(0, ['route', 'routes'])).toBe('0 routes');
    expect(formatNumberOf(1, ['route', 'routes'])).toBe('1 route');
    expect(formatNumberOf(1_318, ['query', 'queries'])).toBe('1,318 queries');
});

it.each([
    [0, 1, '0 requests'],
    [1, 1, '1 request'],
    [100, 2, '100 requests'],
    [1_000_000, 20_000, '1,000,000 requests'],
    [1_000_001, 20_000, 'Showing the first 1,000,000 of 1,000,001'],
])('says of %i lines on %i pages: %s', (total, lastPage, expected) => {
    expect(formatLength({ total, last_page: lastPage, per_page: 50 }, ['request', 'requests'])).toBe(expected);
});
