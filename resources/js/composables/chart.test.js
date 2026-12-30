import { afterEach, expect, it, vi } from 'vitest';
import { barLengths, chartLabels, describeChart, linePoints } from './chart.js';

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

it('describes a line by its highest value, if there is one', () => {
    const series = [{ key: 'success', label: '1/2/3xx' }];
    const line = { key: 'p95', label: 'p95 duration' };

    expect(describeChart('Requests', series, { success: [1, 0, 2], p95: [62_000, 0, 1_400_000] }, line)).toBe(
        'Requests. 1/2/3xx 3. Highest p95 duration 1.4 s.',
    );
    expect(describeChart('Requests', series, { success: [0], p95: [0] }, line)).toBe('Requests. 1/2/3xx 0.');
});

it('has no point for a bar without requests, and shows one that stands alone', () => {
    const joined = (value) => ({ value, symbol: 'none' });
    const alone = (value) => ({ value, symbol: 'circle' });

    expect(linePoints([5, 0, 7, 8, 0, 9, 0])).toEqual([alone(5), null, joined(7), joined(8), null, alone(9), null]);
    expect(linePoints([0, 0, 4])).toEqual([null, null, alone(4)]);
});

it('draws a quiet hour beside a busy one so that a few errors neither vanish nor look like all of it', () => {
    // One pixel for every 10 requests. The hours: a busy one, three successes and an error, only successes, nothing,
    // and only an error.
    const [success, warning, error] = barLengths(
        [
            [999, 3, 4, 0, 0],
            [0, 0, 0, 0, 0],
            [1, 1, 0, 0, 1],
        ],
        100,
    );

    expect(success).toEqual([999, 40, 40, null, null]);
    expect(warning).toEqual([null, null, null, null, null]);
    expect(error).toEqual([20, 20, null, null, 40]);
});

it('keeps the numbers wherever they are long enough', () => {
    expect(barLengths([[50, 30], [20, 40]], 100)).toEqual([[50, 30], [20, 40]]);
    expect(barLengths([[0, 0]], 100)).toEqual([[null, null]]);
    expect(barLengths([], 100)).toEqual([]);
});
