import { expect, it } from 'vitest';
import { formatPercent, formatShare } from './formatPercent.js';

it.each([
    [0, '0%'],
    [0.00001, '<0.01%'],
    [0.0003, '0.03%'],
    [0.00096, '0.1%'],
    [0.036, '3.6%'],
    [1, '100.0%'],
    [12.5, '1,250.0%'],
])('formats the share %d as %s', (share, expected) => {
    expect(formatPercent(share)).toBe(expected);
});

it('formats a share of nothing as zero', () => {
    expect(formatShare(412, 1_280_000)).toBe('0.03%');
    expect(formatShare(0, 0)).toBe('0%');
});
