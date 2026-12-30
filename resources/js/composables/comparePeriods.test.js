import { expect, it } from 'vitest';
import { comparePeriods, formatChange } from './comparePeriods.js';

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

it.each([
    [1_063, 1_000, '+6.3%'],
    [923, 1_000, '-7.7%'],
    [0, 5, '-100.0%'],
    [5, 5, '0%'],
    [5, 0, '–'],
    [0, 0, '–'],
])('formats the change to %i from %i', (current, previous, expected) => {
    expect(formatChange(current, previous)).toBe(expected);
});
