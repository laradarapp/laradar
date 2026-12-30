import { expect, it } from 'vitest';
import { comparePeriods } from './comparePeriods.js';

it.each([
    [1_062, 1_000, '24H', '6.2% more than the day before'],
    [977, 1_000, '1H', '2.3% fewer than the hour before'],
    [0, 12, '7D', '100.0% fewer than the 7 days before'],
    [5, 5, '14D', 'The same as the 14 days before'],
    [0, 0, '24H', null],
    [7, 0, '24H', null],
    [7, null, '90D', null],
])('compares %i with %s over %s', (current, previous, period, expected) => {
    expect(comparePeriods(current, previous, period)).toBe(expected);
});
