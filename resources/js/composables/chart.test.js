import { afterEach, expect, it, vi } from 'vitest';
import { chartLabels, describeChart } from './chart.js';

afterEach(() => vi.unstubAllEnvs());

const starts = (count, width) => Array.from({ length: count }, (_, index) => Date.UTC(2026, 11, 1) / 1_000 + index * width);

it.each([
    [60, 60, ['00:00', '00:10', '00:20', '00:30', '00:40', '00:50']],
    [24, 3_600, ['00:00', '03:00', '06:00', '09:00', '12:00', '15:00', '18:00', '21:00']],
    [28, 21_600, ['1 Dec', '2 Dec', '3 Dec', '4 Dec', '5 Dec', '6 Dec', '7 Dec']],
    [90, 86_400, ['1 Dec', '16 Dec', '31 Dec', '15 Jan', '30 Jan', '14 Feb']],
])('labels %i bars of %i seconds', (count, width, expected) => {
    vi.stubEnv('TZ', 'UTC');

    expect(chartLabels(starts(count, width), width).map((label) => label.text)).toEqual(expected);
});

it('puts a label at the left edge of its bar', () => {
    expect(chartLabels(starts(24, 3_600), 3_600)[2].left).toBe(25);
});

it('describes a chart by its totals', () => {
    const series = [
        { key: 'hits', label: 'Hits' },
        { key: 'misses', label: 'Misses' },
    ];

    expect(describeChart('Cache reads per hour', series, { hits: [1_000, 0, 204], misses: [0, 0, 0] })).toBe(
        'Cache reads per hour. Hits 1,204, Misses 0.',
    );
});
