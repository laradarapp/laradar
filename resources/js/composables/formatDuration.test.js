import { expect, it } from 'vitest';
import { formatDuration } from './formatDuration.js';

it.each([
    [0, '0 µs'],
    [999, '999 µs'],
    [1_000, '1 ms'],
    [48_213, '48 ms'],
    [999_499, '999 ms'],
    [999_500, '1.0 s'],
    [1_940_000, '1.9 s'],
    [75_200_000, '75.2 s'],
])('formats %i microseconds as %s', (microseconds, expected) => {
    expect(formatDuration(microseconds)).toBe(expected);
});
