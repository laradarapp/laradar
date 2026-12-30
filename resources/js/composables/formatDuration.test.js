import { expect, it } from 'vitest';
import { formatDuration } from './formatDuration.js';

it.each([
    [0, '0 µs'],
    [999, '999 µs'],
    [1_000, '1 ms'],
    [3_140, '3.1 ms'],
    [9_949, '9.9 ms'],
    [9_950, '10 ms'],
    [48_213, '48 ms'],
    [999_499, '999 ms'],
    [999_500, '1 s'],
    [1_940_000, '1.9 s'],
    [30_000_000, '30 s'],
    [59_499_999, '59 s'],
    [59_500_000, '1 min'],
    [2_460_000_000, '41 min'],
    [3_600_000_000, '1 h'],
    [29_160_000_000, '8 h 6 min'],
    [4_320_000_000_000, '1,200 h'],
])('formats %i microseconds as %s', (microseconds, expected) => {
    expect(formatDuration(microseconds)).toBe(expected);
});
